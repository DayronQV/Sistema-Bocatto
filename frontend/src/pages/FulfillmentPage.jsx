import { useEffect, useState } from "react";
import Icon from "../components/Icon";
import InvoiceButton from "../components/InvoiceButton";
import Pagination from "../components/Pagination";
import LocationPicker from "../components/LocationPicker";
import { money } from "../components/catalog";
import { api } from "../services/api";

// Etiquetas del flujo de atención compartido con el servidor (tres estados).
export const fulfillmentLabels = {
  preparing: "En preparación",
  on_way: "En camino",
  delivered: "Entregado",
};
const statusFilters = [
  ["", "Todos los estados"],
  ["preparing", "En preparación"],
  ["on_way", "En camino"],
  ["delivered", "Entregado"],
];
const orderNumber = (id) => `#${String(id).padStart(4, "0")}`;
const formatDate = (value) =>
  new Intl.DateTimeFormat("es-EC", {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: "America/Guayaquil",
  }).format(new Date(value));

const shortDate = (value) =>
  value
    ? new Intl.DateTimeFormat("es-EC", {
        day: "numeric",
        month: "short",
        hour: "numeric",
        minute: "2-digit",
        timeZone: "America/Guayaquil",
      }).format(new Date(value))
    : "";

// Etiqueta visible del estado de atención; un pedido existe solo cuando está pagado.
function orderStatus(order) {
  return {
    key: order.fulfillment_status,
    label: fulfillmentLabels[order.fulfillment_status] || order.fulfillment_status,
    icon: { preparing: "chef", on_way: "truck", delivered: "check" }[
      order.fulfillment_status
    ],
  };
}

function StatusBadge({ order }) {
  const status = orderStatus(order);
  return (
    <span className={`estado-badge estado-${status.key}`}>
      <Icon name={status.icon} size={15} />
      {status.label}
    </span>
  );
}

export default function FulfillmentPage({ tenant, user, navigate, orderId, basePath }) {
  const [order, setOrder] = useState(null);
  const [orders, setOrders] = useState([]);
  const [meta, setMeta] = useState(null);
  const [stats, setStats] = useState(null);
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState("");
  const [search, setSearch] = useState("");
  const [term, setTerm] = useState("");
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [refresh, setRefresh] = useState(0);
  const [couriers, setCouriers] = useState([]);
  const [courierId, setCourierId] = useState("");
  const [courierError, setCourierError] = useState("");

  // Espera a que el usuario deje de escribir antes de buscar.
  useEffect(() => {
    const id = setTimeout(() => {
      setPage(1);
      setTerm(search.trim());
    }, 350);
    return () => clearTimeout(id);
  }, [search]);

  useEffect(() => {
    if (orderId) return;
    const controller = new AbortController();
    setLoading(true);
    setError("");
    const params = new URLSearchParams({ page: String(page) });
    if (status) params.set("status", status);
    if (term) params.set("search", term);
    api(`/fulfillment/orders?${params.toString()}`, {
      signal: controller.signal,
      raw: true,
    })
      .then((result) => {
        setOrders(result.data);
        setMeta(result.meta);
        setStats(result.stats);
      })
      .catch((err) => {
        if (err.name !== "AbortError")
          setError("No pudimos cargar los pedidos. Intenta nuevamente.");
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [orderId, page, status, term, refresh]);

  useEffect(() => {
    if (!orderId) return;
    const controller = new AbortController();
    setLoading(true);
    setError("");
    api(`/fulfillment/orders/${orderId}`, { signal: controller.signal })
      .then(setOrder)
      .catch((err) => {
        if (err.name !== "AbortError")
          setError(
            err.status === 404
              ? "No encontramos ese pedido en tu negocio."
              : "No pudimos cargar el pedido. Intenta nuevamente.",
          );
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [orderId]);

  // Al enviar un pedido, el despachador necesita la lista de repartidores activos.
  useEffect(() => {
    if (!order || order.next_status !== "on_way") return;
    const controller = new AbortController();
    api("/fulfillment/couriers", { signal: controller.signal, raw: true })
      .then((result) => setCouriers(result.data))
      .catch(() => {});
    return () => controller.abort();
  }, [order?.id, order?.next_status]); // eslint-disable-line react-hooks/exhaustive-deps

  async function advanceDetail() {
    if (!order?.next_status) return;
    const sendingToWay = order.next_status === "on_way";
    if (sendingToWay && !courierId) {
      setCourierError("Selecciona un repartidor para enviar el pedido.");
      return;
    }
    setBusy(true);
    setError("");
    setCourierError("");
    try {
      setOrder(
        await api(`/fulfillment/orders/${order.id}/status`, {
          method: "POST",
          data: {
            to_status: order.next_status,
            ...(sendingToWay ? { delivery_id: Number(courierId) } : {}),
          },
        }),
      );
      setCourierId("");
    } catch (err) {
      if (err.errors?.delivery_id) setCourierError(err.errors.delivery_id[0]);
      else setError(err.message);
    } finally {
      setBusy(false);
    }
  }

  if (orderId) {
    if (loading) {
      return (
        <p role="status" className="empty-state">
          Cargando el pedido…
        </p>
      );
    }
    if (!order) {
      return (
        <div className="alert alert-error" role="alert">
          {error || "No encontramos ese pedido."}
        </div>
      );
    }
    const current = orderStatus(order);
    const flow = ["preparing", "on_way", "delivered"];
    const currentIndex = flow.indexOf(current.key);
    const timeOf = (key) =>
      shortDate(order.status_history.find((entry) => entry.status === key)?.created_at);
    // Recorrido del pedido: cada paso ya cumplido muestra su hora; el actual, dónde está.
    const steps = flow.map((key, index) => {
      const state =
        index < currentIndex || current.key === "delivered"
          ? "done"
          : index === currentIndex
            ? "current"
            : "pending";
      const note =
        state === "done"
          ? timeOf(key)
          : state === "pending"
            ? "Pendiente"
            : key === "preparing"
              ? "En cocina"
              : order.courier
                ? `Con ${order.courier.name}`
                : "En ruta de entrega";
      return { key, state, note };
    });
    const hint = {
      preparing: "El pedido está en cocina. Asigna un repartidor para enviarlo.",
      on_way: order.courier
        ? `Va en camino con ${order.courier.name}. La entrega la confirma el repartidor.`
        : "Va en camino. La entrega la confirma el repartidor.",
      delivered: "Este pedido ya fue entregado.",
    }[current.key];

    return (
      <>
        <div className="detail-crumbs">
          <button className="detail-crumb" onClick={() => navigate(basePath)}>
            <Icon name="arrow" size={16} /> Pedidos
          </button>
          <Icon name="chevron" size={14} />
          <span>Detalle del pedido</span>
        </div>

        <div className="page-heading detail-heading">
          <span className="detail-heading-icon">
            <Icon name="cart" size={26} />
          </span>
          <div className="detail-heading-text">
            <h1>Pedido {orderNumber(order.id)}</h1>
            <p>Registrado el {formatDate(order.created_at)}</p>
          </div>
          <div className="detail-heading-actions">
            <InvoiceButton path={`/fulfillment/orders/${order.id}/invoice`} orderId={order.id} />
            <button className="button button-quiet" onClick={() => navigate(basePath)}>
              <Icon name="arrow" size={18} /> Volver a pedidos
            </button>
          </div>
        </div>

        {error && (
          <div role="alert" className="alert alert-error">
            {error}
          </div>
        )}

        <div className="detail-layout fulfil-layout">
          <div className="detail-main">
            <section className="surface detail-card">
              <ol className="delivery-progress">
                {steps.map((step) => (
                  <li key={step.key} className={`delivery-step is-${step.state}`}>
                    <span className="delivery-step-dot">
                      {step.state === "done" && <Icon name="check" size={15} />}
                    </span>
                    <strong>{fulfillmentLabels[step.key]}</strong>
                    <small>{step.note}</small>
                  </li>
                ))}
              </ol>
            </section>

            <div className="fulfil-parties">
              <section className="surface detail-card">
                <h2 className="detail-card-title">
                  <Icon name="user" size={20} /> Datos del cliente
                </h2>
                <dl className="fulfil-people">
                  <div>
                    <span className="fulfil-chip">
                      <Icon name="user" size={18} />
                    </span>
                    <div>
                      <dt>Nombre</dt>
                      <dd>{order.customer_name}</dd>
                    </div>
                  </div>
                  <div>
                    <span className="fulfil-chip">
                      <Icon name="phone" size={18} />
                    </span>
                    <div>
                      <dt>Celular</dt>
                      <dd>{order.delivery_phone}</dd>
                    </div>
                  </div>
                  {order.billing_email && (
                    <div>
                      <span className="fulfil-chip">
                        <Icon name="mail" size={18} />
                      </span>
                      <div>
                        <dt>Correo</dt>
                        <dd>{order.billing_email}</dd>
                      </div>
                    </div>
                  )}
                  {order.document_number && (
                    <div>
                      <span className="fulfil-chip">
                        <Icon name="card" size={18} />
                      </span>
                      <div>
                        <dt>Cédula</dt>
                        <dd>{order.document_number}</dd>
                      </div>
                    </div>
                  )}
                </dl>
              </section>

              <section className="surface detail-card">
                <h2 className="detail-card-title">
                  <Icon name="pin" size={20} /> Datos de entrega
                </h2>
                <dl className="delivery-fields">
                  <div>
                    <dt>
                      <Icon name="pin" size={16} /> Dirección
                    </dt>
                    <dd>{order.delivery_address}</dd>
                  </div>
                  <div>
                    <dt>
                      <Icon name="info" size={16} /> Referencia
                    </dt>
                    <dd>{order.delivery_reference}</dd>
                  </div>
                </dl>
                {order.delivery_lat != null && order.delivery_lng != null && (
                  <div className="fulfil-map">
                    <LocationPicker
                      readOnly
                      value={{ lat: order.delivery_lat, lng: order.delivery_lng }}
                    />
                  </div>
                )}
              </section>
            </div>

            <section className="surface detail-card">
              <h2 className="detail-card-title">
                <Icon name="receipt" size={20} /> Productos del pedido
              </h2>
              <div className="table-scroll">
                <table className="detail-products">
                  <thead>
                    <tr>
                      <th>#</th>
                      <th>Producto</th>
                      <th>Categoría</th>
                      <th className="num">Cantidad</th>
                      <th className="num">Precio unitario</th>
                      <th className="num">Subtotal</th>
                    </tr>
                  </thead>
                  <tbody>
                    {order.items.map((item, index) => (
                      <tr key={item.product_id ?? index}>
                        <td className="detail-row-index">{index + 1}</td>
                        <td>
                          <strong>{item.name}</strong>
                        </td>
                        <td>
                          {item.category ? (
                            <span className="category-chip">{item.category}</span>
                          ) : (
                            <span className="muted">—</span>
                          )}
                        </td>
                        <td className="num">{item.quantity}</td>
                        <td className="num">{money(item.unit_price)}</td>
                        <td className="num">
                          <strong>{money(item.subtotal)}</strong>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          </div>

          <aside className="detail-aside">
            <section className="surface detail-card">
              <h2 className="detail-card-title">
                <Icon name="truck" size={20} /> Estado del pedido
              </h2>
              <div className={`detail-status-box estado-${current.key}`}>
                <Icon name={current.icon} size={18} />
                {current.label}
              </div>
              <p className="fulfil-hint">
                <Icon name="info" size={16} /> {hint}
              </p>

              {order.courier && (
                <dl className="delivery-fields fulfil-courier">
                  <div>
                    <dt>
                      <Icon name="truck" size={16} /> Repartidor
                    </dt>
                    <dd>{order.courier.name}</dd>
                  </div>
                </dl>
              )}

              {order.next_status === "on_way" && (
                <div className="detail-assign">
                  <label className="detail-field-label" htmlFor="courier-select">
                    Asignar repartidor
                  </label>
                  <div className={`field-control ${courierError ? "field-invalid" : ""}`}>
                    <select
                      id="courier-select"
                      value={courierId}
                      onChange={(event) => {
                        setCourierId(event.target.value);
                        setCourierError("");
                      }}
                      disabled={busy || !couriers.length}
                    >
                      <option value="">
                        {couriers.length
                          ? "Selecciona un repartidor…"
                          : "No hay repartidores disponibles"}
                      </option>
                      {couriers.map((courier) => (
                        <option key={courier.id} value={courier.id}>
                          {courier.name}
                        </option>
                      ))}
                    </select>
                  </div>
                  {courierError && <p className="field-error">{courierError}</p>}
                  <button
                    className="button button-primary detail-advance"
                    onClick={advanceDetail}
                    disabled={busy || !couriers.length}
                  >
                    <Icon name="truck" size={16} />
                    {busy ? "Enviando…" : "Asignar y enviar"}
                  </button>
                </div>
              )}
            </section>

            <section className="surface detail-card">
              <h2 className="detail-card-title">
                <Icon name="cart" size={20} /> Resumen del pedido
              </h2>
              <ul className="fulfil-summary">
                {order.items.map((item, index) => (
                  <li key={item.product_id ?? index}>
                    <span>
                      {item.quantity} × <strong>{item.name}</strong>
                    </span>
                    <strong>{money(item.subtotal)}</strong>
                  </li>
                ))}
              </ul>
              <dl className="detail-totals">
                <div className="detail-totals-grand">
                  <dt>Total pagado</dt>
                  <dd>{money(order.total)}</dd>
                </div>
              </dl>
            </section>

            {order.status_history.length > 0 && (
              <section className="surface detail-card">
                <h2 className="detail-card-title">
                  <Icon name="clock" size={20} /> Historial del pedido
                </h2>
                <ol className="detail-timeline">
                  {order.status_history.map((entry, index) => (
                    <li
                      className={index === 0 ? "is-latest" : ""}
                      key={`${entry.status}-${entry.created_at}`}
                    >
                      <span className="detail-timeline-dot" aria-hidden="true" />
                      <div>
                        <strong>{fulfillmentLabels[entry.status] || entry.status}</strong>
                        <small>
                          {formatDate(entry.created_at)}
                          {entry.actor ? ` · ${entry.actor}` : ""}
                        </small>
                      </div>
                    </li>
                  ))}
                </ol>
              </section>
            )}
          </aside>
        </div>
      </>
    );
  }

  const cards = [
    { label: "Total de pedidos", value: stats?.total, icon: "receipt", tone: "tone-total" },
    { label: "En preparación", value: stats?.preparing, icon: "chef", tone: "tone-preparing" },
    { label: "En camino", value: stats?.on_way, icon: "truck", tone: "tone-onway" },
    { label: "Entregados", value: stats?.delivered, icon: "check", tone: "tone-delivered" },
  ];

  return (
    <>
      <div className="page-heading orders-heading">
        <span className="orders-heading-icon">
          <Icon name="cart" size={26} />
        </span>
        <div>
          <h1>Pedidos</h1>
          <p>Gestiona y da seguimiento a los pedidos de tu negocio.</p>
        </div>
      </div>

      <div className="orders-stats">
        {cards.map((card) => (
          <div className={`orders-stat ${card.tone}`} key={card.label}>
            <div>
              <span className="orders-stat-label">{card.label}</span>
              <strong className="orders-stat-value">{card.value ?? "—"}</strong>
            </div>
            <span className="orders-stat-icon">
              <Icon name={card.icon} size={26} />
            </span>
          </div>
        ))}
      </div>

      <div className="orders-toolbar">
        <label className="orders-search">
          <Icon name="search" size={18} />
          <input
            type="search"
            placeholder="Buscar por N° de pedido o cliente..."
            value={search}
            onChange={(event) => setSearch(event.target.value)}
          />
        </label>
        <select
          className="orders-select"
          value={status}
          onChange={(event) => {
            setPage(1);
            setStatus(event.target.value);
          }}
          aria-label="Filtrar por estado"
        >
          {statusFilters.map(([value, label]) => (
            <option key={value || "all"} value={value}>
              {label}
            </option>
          ))}
        </select>
        <button
          className="button button-quiet"
          onClick={() => setRefresh((value) => value + 1)}
        >
          <Icon name="arrow" size={18} /> Actualizar
        </button>
      </div>

      {error && (
        <div role="alert" className="alert alert-error">
          {error}
        </div>
      )}

      <section className="surface orders-table-surface">
        {loading ? (
          <p role="status" className="empty-state">
            Cargando pedidos…
          </p>
        ) : orders.length === 0 ? (
          <div className="empty-state">
            <div className="empty-icon">
              <Icon name="receipt" size={36} />
            </div>
            <h3>Sin pedidos para mostrar</h3>
            <p>Ajusta la búsqueda o el filtro de estado.</p>
          </div>
        ) : (
          <>
            <div className="table-scroll">
              <table className="orders-table">
                <thead>
                  <tr>
                    <th>N° de Pedido</th>
                    <th>Cliente</th>
                    <th>Fecha</th>
                    <th>Total</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {orders.map((item) => (
                    <tr key={item.id}>
                      <td>
                        <span className="order-number">{orderNumber(item.id)}</span>
                      </td>
                      <td>
                        <div className="order-customer">
                          <span className="order-customer-icon">
                            <Icon name="user" size={16} />
                          </span>
                          <div>
                            <strong>{item.customer_name}</strong>
                            <small>{item.delivery_phone}</small>
                          </div>
                        </div>
                      </td>
                      <td className="order-date">{formatDate(item.created_at)}</td>
                      <td>
                        <strong className="order-total">{money(item.total)}</strong>
                      </td>
                      <td>
                        <StatusBadge order={item} />
                      </td>
                      <td>
                        <button
                          className="button button-primary order-detail-button"
                          onClick={() => navigate(`${basePath}/${item.id}`)}
                        >
                          <Icon name="eye" size={16} /> Ver detalle
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="orders-table-foot">
              <span className="orders-count">
                Mostrando {orders.length} de {meta?.total ?? orders.length} pedidos
              </span>
              <Pagination meta={meta} busy={loading} onChange={setPage} />
            </div>
          </>
        )}
      </section>
    </>
  );
}
