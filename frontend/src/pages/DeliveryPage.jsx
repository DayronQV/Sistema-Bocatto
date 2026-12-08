import { useEffect, useState } from "react";
import Icon from "../components/Icon";
import Pagination from "../components/Pagination";
import LocationPicker from "../components/LocationPicker";
import { money } from "../components/catalog";
import { api } from "../services/api";

const labels = { on_way: "En camino", delivered: "Entregado" };
const statusFilters = [
  ["", "Todos"],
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

function StatusBadge({ status }) {
  return (
    <span className={`estado-badge estado-${status}`}>
      <Icon name={status === "delivered" ? "check" : "truck"} size={15} />
      {labels[status] || status}
    </span>
  );
}

/** Recorrido de la entrega: recogido en el local, en camino y entregado, con la hora de cada paso. */
function DeliveryProgress({ order }) {
  const history = order.status_history || [];
  const timeOf = (status) =>
    shortDate(history.find((entry) => entry.status === status)?.created_at);
  const delivered = order.fulfillment_status === "delivered";
  const steps = [
    { label: "Pedido recogido", state: "done", note: timeOf("on_way") },
    {
      label: "En camino",
      state: delivered ? "done" : "current",
      note: delivered ? "Completado" : "En curso",
    },
    {
      label: "Entregado",
      state: delivered ? "done" : "pending",
      note: delivered ? timeOf("delivered") : "Pendiente",
    },
  ];
  return (
    <ol className="delivery-progress">
      {steps.map((step) => (
        <li key={step.label} className={`delivery-step is-${step.state}`}>
          <span className="delivery-step-dot">
            {step.state === "done" && <Icon name="check" size={15} />}
          </span>
          <strong>{step.label}</strong>
          <small>{step.note}</small>
        </li>
      ))}
    </ol>
  );
}

export default function DeliveryPage({ navigate, orderId, basePath = "/entregas" }) {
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
    api(`/delivery/orders?${params.toString()}`, {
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
          setError("No pudimos cargar tus entregas. Intenta nuevamente.");
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [orderId, page, status, term]);

  useEffect(() => {
    if (!orderId) return;
    const controller = new AbortController();
    setLoading(true);
    setError("");
    api(`/delivery/orders/${orderId}`, { signal: controller.signal })
      .then(setOrder)
      .catch((err) => {
        if (err.name !== "AbortError")
          setError(
            err.status === 404 || err.status === 403
              ? "Este pedido no está entre tus entregas asignadas."
              : "No pudimos cargar el pedido. Intenta nuevamente.",
          );
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [orderId]);

  async function markDelivered() {
    if (!order || order.fulfillment_status !== "on_way") return;
    setBusy(true);
    setError("");
    try {
      setOrder(
        await api(`/delivery/orders/${order.id}/delivered`, { method: "POST" }),
      );
    } catch (err) {
      setError(err.message);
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
    return (
      <>
        <div className="detail-crumbs">
          <button className="detail-crumb" onClick={() => navigate(basePath)}>
            <Icon name="arrow" size={16} /> Mis entregas
          </button>
          <Icon name="chevron" size={14} />
          <span>Detalle de la entrega</span>
        </div>
        <div className="page-heading detail-heading">
          <span className="detail-heading-icon">
            <Icon name="truck" size={26} />
          </span>
          <div className="detail-heading-text">
            <h1>Entrega {orderNumber(order.id)}</h1>
            <p>Realizado el {formatDate(order.created_at)}</p>
          </div>
          <div className="detail-heading-actions">
            <StatusBadge status={order.fulfillment_status} />
            {order.fulfillment_status === "on_way" && (
              <button
                className="button button-primary"
                onClick={markDelivered}
                disabled={busy}
              >
                <Icon name="check" size={18} />
                {busy ? "Actualizando…" : "Marcar como entregado"}
              </button>
            )}
          </div>
        </div>

        {error && (
          <div className="alert alert-error" role="alert">
            {error}
          </div>
        )}

        <div className="detail-layout delivery-layout">
          <div className="detail-main">
            <section className="surface detail-card">
              <h2 className="detail-card-title">
                <Icon name="receipt" size={20} /> Productos del pedido
              </h2>
              <div className="delivery-products-scroll">
                <table className="detail-products">
                  <thead>
                    <tr>
                      <th>Producto</th>
                      <th>Categoría</th>
                      <th>Cantidad</th>
                      <th>Precio unitario</th>
                      <th>Subtotal</th>
                    </tr>
                  </thead>
                  <tbody>
                    {order.items.map((item) => (
                      <tr key={item.product_id}>
                        <td>{item.name}</td>
                        <td>{item.category}</td>
                        <td>{item.quantity}</td>
                        <td>{money(item.unit_price)}</td>
                        <td>{money(item.subtotal)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <dl className="detail-totals">
                <div className="detail-totals-grand">
                  <dt>Total del pedido:</dt>
                  <dd>{money(order.total)}</dd>
                </div>
              </dl>
            </section>

            <section className="surface detail-card">
              <h2 className="detail-card-title">
                <Icon name="truck" size={20} /> Progreso de entrega
              </h2>
              <DeliveryProgress order={order} />
            </section>
          </div>

          <aside className="detail-aside">
            <section className="surface detail-card">
              <h2 className="detail-card-title">
                <Icon name="user" size={20} /> Datos de entrega
              </h2>
              <dl className="delivery-fields">
                <div>
                  <dt>
                    <Icon name="user" size={16} /> Cliente
                  </dt>
                  <dd>{order.customer_name}</dd>
                </div>
                <div>
                  <dt>
                    <Icon name="phone" size={16} /> Celular
                  </dt>
                  <dd>{order.delivery_phone}</dd>
                </div>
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
            </section>

            {order.delivery_lat != null && order.delivery_lng != null && (
              <section className="surface detail-card">
                <h2 className="detail-card-title">
                  <Icon name="pin" size={20} /> Ubicación marcada
                </h2>
                <LocationPicker
                  readOnly
                  value={{ lat: order.delivery_lat, lng: order.delivery_lng }}
                />
              </section>
            )}
          </aside>
        </div>
      </>
    );
  }

  const cards = [
    { label: "En camino", value: stats?.on_way, icon: "truck", tone: "tone-preparing" },
    { label: "Entregados", value: stats?.delivered, icon: "check", tone: "tone-delivered" },
    { label: "Total asignados", value: stats?.total, icon: "receipt", tone: "tone-total" },
  ];

  return (
    <>
      <header className="shopping-page-heading">
        <span className="eyebrow">TUS ENTREGAS ASIGNADAS</span>
        <h1>
          <Icon name="truck" size={33} />
          Mis entregas
        </h1>
        <p>Consulta los pedidos que te asignaron y confirma cada entrega.</p>
      </header>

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
        <div className="orders-search">
          <Icon name="search" size={18} />
          <input
            type="search"
            placeholder="Buscar por N° de pedido o cliente"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
          />
        </div>
        <div className="field-control orders-filter">
          <select
            value={status}
            onChange={(event) => {
              setPage(1);
              setStatus(event.target.value);
            }}
            aria-label="Filtrar por estado"
          >
            {statusFilters.map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
        </div>
      </div>

      {error && (
        <div className="alert alert-error" role="alert">
          {error}
        </div>
      )}

      {loading ? (
        <p role="status" className="empty-state">
          Cargando tus entregas…
        </p>
      ) : !orders.length ? (
        <div className="surface empty-state">
          <Icon name="truck" size={40} />
          <h2>Aún no tienes entregas</h2>
          <p>Cuando el despachador te asigne un pedido, aparecerá aquí.</p>
        </div>
      ) : (
        <>
          <div className="surface orders-table-wrap">
            <table className="orders-table">
              <thead>
                <tr>
                  <th>N° de Pedido</th>
                  <th>Cliente</th>
                  <th>Dirección</th>
                  <th>Estado</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                {orders.map((item) => (
                  <tr key={item.id}>
                    <td>{orderNumber(item.id)}</td>
                    <td>{item.customer_name}</td>
                    <td>{item.delivery_address}</td>
                    <td>
                      <StatusBadge status={item.fulfillment_status} />
                    </td>
                    <td>
                      <button
                        className="button button-primary order-detail-button"
                        onClick={() => navigate(`${basePath}/${item.id}`)}
                      >
                        Ver detalle
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {meta && meta.last_page > 1 && (
            <Pagination meta={meta} onPage={setPage} />
          )}
        </>
      )}
    </>
  );
}
