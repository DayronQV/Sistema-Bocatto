import { useEffect, useState } from "react";
import ShopHeader from "../components/ShopHeader";
import Icon from "../components/Icon";
import Pagination from "../components/Pagination";
import { CartTotals } from "../components/CartContents";
import { money } from "../components/catalog";
import { api } from "../services/api";

export default function OrdersPage({ tenant, user, navigate, cart, orderId }) {
  const [order, setOrder] = useState(null),
    [orders, setOrders] = useState([]),
    [meta, setMeta] = useState(null),
    [page, setPage] = useState(1),
    [loading, setLoading] = useState(true),
    [error, setError] = useState("");
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError("");
    api(orderId ? `/orders/${orderId}` : `/orders?page=${page}`, {
      signal: controller.signal,
      raw: !orderId,
    })
      .then((result) => {
        if (orderId) setOrder(result);
        else {
          setOrders(result.data);
          setMeta(result.meta);
        }
      })
      .catch((err) => {
        if (err.name !== "AbortError")
          setError(
            err.status === 404
              ? "No encontramos ese pedido en tu cuenta."
              : "No pudimos cargar tus pedidos. Intenta nuevamente.",
          );
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [orderId, page]);
  async function edit() {
    try {
      await cart.reopen();
      navigate("/carrito");
    } catch (err) {
      setError(err.message);
    }
  }
  return (
    <div
      className="shopping-page"
      data-brand={tenant.slug === "bocatto" ? "bocatto" : "generic"}
    >
      <ShopHeader {...{ tenant, user, navigate, cart }} active="orders" />
      <main className="shopping-container">
        <header className="shopping-page-heading">
          <span className="eyebrow">TU HISTORIAL EN {tenant.name}</span>
          <h1>
            <Icon name="receipt" size={33} />
            {orderId ? `Pedido #${orderId}` : "Mis pedidos"}
          </h1>
          <p>Consulta los pedidos registrados con tu cuenta.</p>
        </header>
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
          <section className="shopping-surface order-details">
            <div
              className={`order-state-banner ${order.superseded_at ? "superseded" : ""}`}
            >
              <span className="order-state-icon">
                <Icon
                  name={order.superseded_at ? "receipt" : "check"}
                  size={30}
                />
              </span>
              <div>
                <h2>
                  {order.superseded_at
                    ? "Este pedido fue reemplazado"
                    : "Tu pedido está registrado"}
                </h2>
                <p>
                  {order.superseded_at
                    ? "Se conserva como historial. Revisa tu pedido más reciente."
                    : "Está pendiente de pago. Aún no se ha realizado ningún cobro ni iniciado su preparación."}
                </p>
              </div>
              <span>
                {order.superseded_at ? "Reemplazado" : "Pendiente de pago"}
              </span>
            </div>
            <div className="order-details-columns">
              <section>
                <h2>
                  <Icon name="receipt" />
                  Productos del pedido
                </h2>
                {order.items.map((item) => (
                  <article className="order-history-item" key={item.product_id}>
                    <span className="order-quantity">{item.quantity} ×</span>
                    <div>
                      <strong>{item.name}</strong>
                      <small>{money(item.unit_price)} por unidad</small>
                    </div>
                    <b>{money(item.subtotal)}</b>
                  </article>
                ))}
                <CartTotals
                  data={{
                    total_quantity: order.items.reduce(
                      (count, item) => count + item.quantity,
                      0,
                    ),
                    subtotal: order.total,
                    total: order.total,
                  }}
                />
              </section>
              <section className="order-contact">
                <h2>
                  <Icon name="pin" />
                  Datos de entrega
                </h2>
                <dl>
                  <div>
                    <dt>Cliente</dt>
                    <dd>{order.billing_name}</dd>
                  </div>
                  <div>
                    <dt>Correo</dt>
                    <dd>{order.billing_email}</dd>
                  </div>
                  <div>
                    <dt>Cédula</dt>
                    <dd>{order.document_number}</dd>
                  </div>
                  <div>
                    <dt>Celular</dt>
                    <dd>{order.delivery_phone}</dd>
                  </div>
                  <div>
                    <dt>Dirección</dt>
                    <dd>{order.delivery_address}</dd>
                  </div>
                  <div>
                    <dt>Referencia</dt>
                    <dd>{order.delivery_reference}</dd>
                  </div>
                </dl>
              </section>
            </div>
            <footer className="order-actions">
              <button
                className="button button-outline"
                onClick={() => navigate("/pedidos")}
              >
                Ver mis pedidos
              </button>
              {!order.superseded_at && order.payment_status === "pending" && (
                <button
                  className="button button-primary"
                  disabled={cart.busy}
                  onClick={edit}
                >
                  Modificar pedido <Icon name="edit" size={18} />
                </button>
              )}
              <button
                className="continue-shopping"
                onClick={() => navigate("/catalogo")}
              >
                Volver al menú
              </button>
            </footer>
          </section>
        ) : !error && !orderId ? (
          <section className="shopping-surface orders-list">
            {orders.length === 0 ? (
              <div className="empty-shopping">
                <Icon name="receipt" size={42} />
                <h2>Aquí aparecerán tus pedidos</h2>
                <p>Explora el menú y prepara tu primera selección.</p>
                <button
                  className="button button-primary"
                  onClick={() => navigate("/catalogo")}
                >
                  Ver el menú
                </button>
              </div>
            ) : (
              orders.map((item) => (
                <button
                  key={item.id}
                  className="order-list-item"
                  onClick={() => navigate(`/pedidos/${item.id}`)}
                >
                  <span className="order-list-icon">
                    <Icon name="receipt" size={25} />
                  </span>
                  <div>
                    <strong>Pedido #{item.id}</strong>
                    <small>
                      {new Intl.DateTimeFormat("es-EC", {
                        dateStyle: "medium",
                        timeStyle: "short",
                        timeZone: "America/Guayaquil",
                      }).format(new Date(item.created_at))}
                    </small>
                    <span
                      className={
                        item.superseded_at ? "order-replaced" : "order-pending"
                      }
                    >
                      {item.superseded_at ? "Reemplazado" : "Pendiente de pago"}
                    </span>
                  </div>
                  <b>{money(item.total)}</b>
                  <Icon name="chevron" size={18} />
                </button>
              ))
            )}
            <Pagination meta={meta} busy={loading} onChange={setPage} />
          </section>
        ) : null}
      </main>
    </div>
  );
}
