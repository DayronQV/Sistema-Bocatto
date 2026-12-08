import { useEffect, useState } from "react";
import ShopHeader from "../components/ShopHeader";
import Icon from "../components/Icon";
import InvoiceButton from "../components/InvoiceButton";
import Pagination from "../components/Pagination";
import LocationPicker from "../components/LocationPicker";
import { money } from "../components/catalog";
import { api } from "../services/api";

const states = {
  received: "Recibido",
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
const dateFilters = [
  ["", "Todas las fechas"],
  ["today", "Hoy"],
  ["7d", "Últimos 7 días"],
  ["30d", "Últimos 30 días"],
];
const statusIcon = { preparing: "chef", on_way: "truck", delivered: "check" };
// Nodos de la línea de progreso: el pedido pagado parte de «recibido».
const timelineSteps = [
  { key: "received", label: "Pedido recibido", icon: "check", hint: "Confirmamos tu pago." },
  { key: "preparing", label: "En preparación", icon: "chef", hint: "Tu pedido se está preparando." },
  { key: "on_way", label: "En camino", icon: "truck", hint: "Tu pedido va en camino." },
  { key: "delivered", label: "Entregado", icon: "check", hint: "Tu pedido fue entregado." },
];
const flow = ["received", "preparing", "on_way", "delivered"];
const paymentLabel = (order) =>
  order.superseded_at
    ? "Reemplazado"
    : order.payment_status === "paid"
      ? "Pagado"
      : order.payment_expired
        ? "Vencido"
        : order.payment_status === "failed"
          ? "Pago rechazado"
          : "Pendiente de pago";
const orderNumber = (id) => `#${String(id).padStart(4, "0")}`;
const formatDate = (value) =>
  new Intl.DateTimeFormat("es-EC", {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: "America/Guayaquil",
  }).format(new Date(value));

function productsSummary(items = []) {
  const units = items.reduce((count, item) => count + item.quantity, 0);
  return {
    units,
    line: items.map((item) => `${item.name} (${item.quantity})`).join(", "),
  };
}

function StatusBadge({ status }) {
  return (
    <span className={`estado-badge estado-${status}`}>
      <Icon name={statusIcon[status] || "receipt"} size={15} />
      {states[status] || status}
    </span>
  );
}

function ProductsCard({ items }) {
  return (
    <section className="surface detail-card">
      <h2 className="detail-card-title">
        <Icon name="receipt" size={20} /> Productos del pedido
      </h2>
      <div className="table-scroll">
        <table className="detail-products">
          <thead>
            <tr>
              <th>Producto</th>
              <th>Categoría</th>
              <th className="num">Cantidad</th>
              <th className="num">Precio unitario</th>
              <th className="num">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            {items.map((item, index) => (
              <tr key={item.product_id ?? index}>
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
      <dl className="detail-totals">
        <div className="detail-totals-grand">
          <dt>Total del pedido</dt>
          <dd>
            {money(
              items.reduce(
                (sum, item) =>
                  sum + Math.round(Number(item.subtotal) * 100),
                0,
              ) / 100,
            )}
          </dd>
        </div>
      </dl>
    </section>
  );
}

function DeliveryCard({ order }) {
  return (
    <section className="surface detail-card">
      <h2 className="detail-card-title">
        <Icon name="pin" size={20} /> Datos de entrega
      </h2>
      <dl className="detail-fields">
        <div>
          <dt>
            <Icon name="user" size={16} /> Cliente
          </dt>
          <dd>{order.billing_name}</dd>
        </div>
        <div>
          <dt>
            <Icon name="phone" size={16} /> Celular
          </dt>
          <dd>{order.delivery_phone}</dd>
        </div>
        <div>
          <dt>
            <Icon name="home" size={16} /> Dirección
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
        <div className="detail-location">
          <h3 className="detail-location-title">
            <Icon name="pin" size={16} /> Ubicación marcada
          </h3>
          <LocationPicker
            readOnly
            value={{ lat: order.delivery_lat, lng: order.delivery_lng }}
          />
        </div>
      )}
    </section>
  );
}

function OrderTimeline({ order }) {
  const currentIndex = flow.indexOf(order.fulfillment_status);
  return (
    <section className="surface detail-card client-status">
      <div className="client-banner">
        <span className="client-banner-icon">
          <Icon name="check" size={26} />
        </span>
        <div>
          <h2>¡Compra exitosa!</h2>
          <p>
            Tu pedido ha sido confirmado y está{" "}
            {states[order.fulfillment_status]?.toLowerCase() || "en preparación"}.
          </p>
        </div>
      </div>
      <ol className="client-steps">
        {timelineSteps.map((step, index) => {
          const state =
            index < currentIndex
              ? "done"
              : index === currentIndex
                ? "current"
                : "pending";
          return (
            <li className={`client-step is-${state}`} key={step.key}>
              <span className="client-step-dot">
                <Icon name={state === "done" ? "check" : step.icon} size={16} />
              </span>
              <strong>{step.label}</strong>
              {step.key === "received" ? (
                <small>{formatDate(order.created_at)}</small>
              ) : state === "current" ? (
                <small>{step.hint}</small>
              ) : null}
            </li>
          );
        })}
      </ol>
    </section>
  );
}

export default function OrdersPage({ tenant, user, navigate, cart, orderId }) {
  const [order, setOrder] = useState(null);
  const [orders, setOrders] = useState([]);
  const [meta, setMeta] = useState(null);
  const [stats, setStats] = useState(null);
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState("");
  const [range, setRange] = useState("");
  const [search, setSearch] = useState("");
  const [term, setTerm] = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  // Espera a que el cliente deje de escribir antes de buscar.
  useEffect(() => {
    const id = setTimeout(() => {
      setPage(1);
      setTerm(search.trim());
    }, 350);
    return () => clearTimeout(id);
  }, [search]);

  useEffect(() => {
    if (!orderId) return;
    const controller = new AbortController();
    setLoading(true);
    setError("");
    api(`/pedidos/${orderId}`, { signal: controller.signal })
      .then((result) => {
        // El detalle del cliente es solo para pedidos pagados; si aún no se paga,
        // lo llevamos directo al pago en lugar de cargar la pantalla de detalle.
        if (result.payment_status !== "paid") {
          navigate(`/pedidos/${result.id}/pagar`);
          return;
        }
        setOrder(result);
      })
      .catch((err) => {
        if (err.name !== "AbortError")
          setError(
            err.status === 404
              ? "No encontramos ese pedido en tu cuenta."
              : "No pudimos cargar tu pedido. Intenta nuevamente.",
          );
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [orderId]);

  useEffect(() => {
    if (orderId) return;
    const controller = new AbortController();
    setLoading(true);
    setError("");
    const params = new URLSearchParams({ page: String(page) });
    if (status) params.set("status", status);
    if (range) params.set("range", range);
    if (term) params.set("search", term);
    api(`/pedidos?${params.toString()}`, { signal: controller.signal, raw: true })
      .then((result) => {
        setOrders(result.data);
        setMeta(result.meta);
        setStats(result.stats);
      })
      .catch((err) => {
        if (err.name !== "AbortError")
          setError("No pudimos cargar tus pedidos. Intenta nuevamente.");
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [orderId, page, status, range, term]);

  async function edit() {
    try {
      await cart.reopen();
      navigate("/carrito");
    } catch (err) {
      setError(err.message);
    }
  }

  const cards = [
    { label: "Total de pedidos", value: stats?.total, icon: "receipt", tone: "tone-total" },
    { label: "En camino", value: stats?.on_way, icon: "truck", tone: "tone-preparing" },
    { label: "En preparación", value: stats?.preparing, icon: "chef", tone: "tone-pending" },
    { label: "Entregados", value: stats?.delivered, icon: "check", tone: "tone-delivered" },
  ];

  const paid = order?.payment_status === "paid";
  const canResume =
    order &&
    !order.superseded_at &&
    ["pending", "failed"].includes(order.payment_status);

  return (
    <div
      className="shopping-page"
      data-brand="generic"
    >
      <ShopHeader {...{ tenant, user, navigate, cart }} active="orders" />
      <section className="shopping-container">
        {orderId ? (
          <>
            <div className="detail-crumbs">
              <button
                className="detail-crumb"
                onClick={() => navigate("/pedidos")}
              >
                <Icon name="arrow" size={16} /> Mis pedidos
              </button>
              <Icon name="chevron" size={14} />
              <span>Detalle del pedido</span>
            </div>
            <div className="page-heading detail-heading">
              <span className="detail-heading-icon">
                <Icon name="receipt" size={26} />
              </span>
              <div className="detail-heading-text">
                <h1>Detalle del Pedido {orderNumber(orderId)}</h1>
                {order && <p>Realizado el {formatDate(order.created_at)}</p>}
              </div>
              <div className="detail-heading-actions">
                {order && paid && (
                  <InvoiceButton path={`/pedidos/${order.id}/comprobante`} orderId={order.id} />
                )}
                <button
                  className="button button-quiet"
                  onClick={() => navigate("/pedidos")}
                >
                  <Icon name="arrow" size={18} /> Volver a mis pedidos
                </button>
              </div>
            </div>
          </>
        ) : (
          <header className="shopping-page-heading">
            <span className="eyebrow">TU HISTORIAL EN {tenant.name}</span>
            <h1>
              <Icon name="receipt" size={33} />
              Mis pedidos
            </h1>
            <p>Consulta y da seguimiento a todos tus pedidos.</p>
          </header>
        )}

        {error && (
          <div className="alert alert-error" role="alert">
            {error}
          </div>
        )}

        {loading ? (
          <div className="catalog-loading" role="status">
            Cargando tus pedidos…
          </div>
        ) : !error && orderId && order ? (
          <div className="detail-layout">
            <div className="detail-main">
              {paid ? (
                <OrderTimeline order={order} />
              ) : (
                <section
                  className={`surface detail-card client-status ${order.superseded_at ? "is-replaced" : "is-pending"}`}
                >
                  <div className="client-banner">
                    <span className="client-banner-icon">
                      <Icon
                        name={order.superseded_at ? "receipt" : "clock"}
                        size={26}
                      />
                    </span>
                    <div>
                      <h2>
                        {order.superseded_at
                          ? "Este pedido fue reemplazado"
                          : order.payment_expired
                            ? "Este pedido venció"
                            : "Tu pedido está registrado"}
                      </h2>
                      <p>
                        {order.superseded_at
                          ? "Se conserva como historial. Revisa tu pedido más reciente."
                          : order.payment_expired
                            ? "El pendiente venció después de 24 horas. Vuelve al carrito para registrar uno nuevo."
                            : "Está pendiente de pago. Aún no se ha realizado ningún cobro ni iniciado su preparación."}
                      </p>
                    </div>
                    <span className="estado-badge estado-pending">
                      {paymentLabel(order)}
                    </span>
                  </div>
                  {canResume && (
                    <div className="client-actions">
                      {!order.payment_expired &&
                        order.remaining_attempts > 0 && (
                          <button
                            className="button button-primary"
                            onClick={() =>
                              navigate(`/pedidos/${order.id}/pagar`)
                            }
                          >
                            Pagar pedido <Icon name="card" size={18} />
                          </button>
                        )}
                      <button
                        className="button button-outline"
                        disabled={cart.busy}
                        onClick={edit}
                      >
                        Modificar pedido <Icon name="edit" size={18} />
                      </button>
                    </div>
                  )}
                </section>
              )}
              <ProductsCard items={order.items} />
            </div>
            <aside className="detail-aside">
              <DeliveryCard order={order} />
            </aside>
          </div>
        ) : !error && !orderId ? (
          <>
            <div className="orders-stats">
              {cards.map((card) => (
                <div className={`orders-stat ${card.tone}`} key={card.label}>
                  <div>
                    <span className="orders-stat-label">{card.label}</span>
                    <strong className="orders-stat-value">
                      {card.value ?? "—"}
                    </strong>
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
                  placeholder="Buscar por N° de pedido o producto..."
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
              <select
                className="orders-select"
                value={range}
                onChange={(event) => {
                  setPage(1);
                  setRange(event.target.value);
                }}
                aria-label="Filtrar por fecha"
              >
                {dateFilters.map(([value, label]) => (
                  <option key={value || "all"} value={value}>
                    {label}
                  </option>
                ))}
              </select>
            </div>

            <section className="shopping-surface orders-table-surface">
              {orders.length === 0 ? (
                <div className="empty-shopping">
                  <Icon name="receipt" size={42} />
                  <h2>Aquí aparecerán tus pedidos</h2>
                  <p>
                    Cuando completes un pago, tu pedido quedará registrado aquí.
                  </p>
                  <button
                    className="button button-primary"
                    onClick={() => navigate("/catalogo")}
                  >
                    Ver el menú
                  </button>
                </div>
              ) : (
                <>
                  <div className="table-scroll">
                    <table className="orders-table">
                      <thead>
                        <tr>
                          <th>N° de Pedido</th>
                          <th>Productos (Resumen)</th>
                          <th>Fecha</th>
                          <th>Total</th>
                          <th>Estado</th>
                          <th>Acciones</th>
                        </tr>
                      </thead>
                      <tbody>
                        {orders.map((item) => {
                          const summary = productsSummary(item.items);
                          return (
                            <tr key={item.id}>
                              <td>
                                <span className="order-number">
                                  {orderNumber(item.id)}
                                </span>
                              </td>
                              <td>
                                <div className="order-products-cell">
                                  <strong>
                                    {summary.units}{" "}
                                    {summary.units === 1
                                      ? "producto"
                                      : "productos"}
                                  </strong>
                                  <small>{summary.line}</small>
                                </div>
                              </td>
                              <td className="order-date">
                                {formatDate(item.created_at)}
                              </td>
                              <td>
                                <strong className="order-total">
                                  {money(item.total)}
                                </strong>
                              </td>
                              <td>
                                <StatusBadge status={item.fulfillment_status} />
                              </td>
                              <td>
                                <button
                                  className="button button-primary order-detail-button"
                                  onClick={() =>
                                    navigate(`/pedidos/${item.id}`)
                                  }
                                >
                                  <Icon name="eye" size={16} /> Ver detalle
                                </button>
                              </td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                  <div className="orders-table-foot">
                    <span className="orders-count">
                      Mostrando {orders.length} de{" "}
                      {meta?.total ?? orders.length} pedidos
                    </span>
                    <Pagination meta={meta} busy={loading} onChange={setPage} />
                  </div>
                </>
              )}
            </section>
          </>
        ) : null}
      </section>
    </div>
  );
}
