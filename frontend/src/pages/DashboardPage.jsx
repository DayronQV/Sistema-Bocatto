import { useEffect, useState } from "react";
import Icon from "../components/Icon";
import { api } from "../services/api";

const STATUSES = [
  ["preparing", "En preparación", "chef"],
  ["on_way", "En camino", "truck"],
  ["delivered", "Entregado", "check"],
];
const STATUS_LABEL = Object.fromEntries(STATUSES.map(([key, label]) => [key, label]));
const dayName = new Intl.DateTimeFormat("es-EC", { weekday: "short" });
const dayLong = new Intl.DateTimeFormat("es-EC", { weekday: "long", day: "numeric", month: "long" });
const dateTime = new Intl.DateTimeFormat("es-EC", { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit" });
const money = (value) => `$${Number(value || 0).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

function Stat({ icon, label, value, hint }) {
  return (
    <article className="dash-stat">
      <span className="dash-stat-icon">
        <Icon name={icon} size={22} />
      </span>
      <div>
        <span className="dash-stat-label">{label}</span>
        <strong>{value}</strong>
        <small>{hint}</small>
      </div>
    </article>
  );
}

function SalesChart({ days }) {
  const max = Math.max(...days.map((day) => Number(day.total)), 0);
  if (max === 0)
    return <p className="dash-empty">Todavía no hay ventas en los últimos 7 días.</p>;
  return (
    <ol className="dash-bars">
      {days.map((day) => {
        // El mediodía evita que la zona horaria del navegador cambie de día.
        const date = new Date(`${day.date}T12:00:00`);
        const height = Math.max((Number(day.total) / max) * 100, day.orders ? 4 : 0);
        return (
          <li
            key={day.date}
            aria-label={`${dayLong.format(date)}: ${money(day.total)} en ${day.orders} ${day.orders === 1 ? "pedido" : "pedidos"}`}
            title={`${money(day.total)} · ${day.orders} ${day.orders === 1 ? "pedido" : "pedidos"}`}
          >
            <span className="dash-bar-value">{day.orders ? money(day.total) : ""}</span>
            <span className="dash-bar-track">
              <span className="dash-bar" style={{ height: `${height}%` }} />
            </span>
            <span className="dash-bar-day">{dayName.format(date).replace(".", "")}</span>
          </li>
        );
      })}
    </ol>
  );
}

export default function DashboardPage({ tenant, navigate }) {
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setError("");
    api("/admin/dashboard", { signal: controller.signal })
      .then(setData)
      .catch((err) => {
        if (err.name !== "AbortError") setError(err.message);
      });
    return () => controller.abort();
  }, [attempt]);

  const go = (event, to) => {
    event.preventDefault();
    navigate(to);
  };

  return (
    <>
      <div className="page-heading page-heading-actions">
        <div>
          <span className="eyebrow">ADMINISTRACIÓN</span>
          <h1>Dashboard</h1>
          <p>Resumen de ventas, pedidos y actividad de {tenant.name}.</p>
        </div>
      </div>
      {error && (
        <div role="alert" className="alert alert-error">
          {error}{" "}
          <button className="link-button" onClick={() => setAttempt(attempt + 1)}>
            Reintentar
          </button>
        </div>
      )}
      {!data && !error && (
        <p role="status" className="dash-empty">
          Cargando el resumen…
        </p>
      )}
      {data && (
        <>
          <section className="dash-stats" aria-label="Resumen">
            <Stat icon="receipt" label="Ventas totales" value={money(data.revenue.total)} hint={`${money(data.revenue.today)} hoy`} />
            <Stat icon="cart" label="Ventas del mes" value={money(data.revenue.month)} hint={`${data.orders.today} ${data.orders.today === 1 ? "pedido" : "pedidos"} hoy`} />
            <Stat icon="check" label="Pedidos pagados" value={data.orders.total} hint={`${data.orders.by_status.delivered} entregados`} />
            <Stat
              icon="burger"
              label="Productos activos"
              value={data.catalog.active_products}
              hint={data.catalog.unavailable_products ? `${data.catalog.unavailable_products} no disponibles` : `${data.catalog.products} registrados`}
            />
          </section>
          <div className="dash-grid">
            <section className="surface dash-card dash-wide">
              <header>
                <h2>Ventas de los últimos 7 días</h2>
                <span>{money(data.sales_last_7_days.reduce((sum, day) => sum + Number(day.total), 0))}</span>
              </header>
              <SalesChart days={data.sales_last_7_days} />
            </section>
            <section className="surface dash-card">
              <header>
                <h2>Estado de pedidos</h2>
                <span>{data.orders.total} en total</span>
              </header>
              <ul className="dash-status">
                {STATUSES.map(([key, label, icon]) => {
                  const count = data.orders.by_status[key];
                  const share = data.orders.total ? Math.round((count / data.orders.total) * 100) : 0;
                  return (
                    <li key={key}>
                      <div>
                        <span>
                          <Icon name={icon} size={16} /> {label}
                        </span>
                        <strong>
                          {count} <small>({share}%)</small>
                        </strong>
                      </div>
                      <span className="dash-meter" role="presentation">
                        <span className={`dash-meter-fill dash-${key}`} style={{ width: `${share}%` }} />
                      </span>
                    </li>
                  );
                })}
              </ul>
            </section>
            <section className="surface dash-card">
              <header>
                <h2>Productos más vendidos</h2>
                <span>por unidades</span>
              </header>
              {data.top_products.length ? (
                <ol className="dash-top">
                  {data.top_products.map((product, index) => (
                    <li key={product.product_id}>
                      <span className="dash-rank">{index + 1}</span>
                      <strong>{product.name}</strong>
                      <span>
                        {product.units} {product.units === 1 ? "unidad" : "unidades"}
                        <small>{money(product.revenue)}</small>
                      </span>
                    </li>
                  ))}
                </ol>
              ) : (
                <p className="dash-empty">Aún no hay productos vendidos.</p>
              )}
            </section>
            <section className="surface dash-card dash-wide">
              <header>
                <h2>Últimos pedidos</h2>
                <a href="/admin/pedidos" onClick={(event) => go(event, "/admin/pedidos")}>
                  Ver todos →
                </a>
              </header>
              {data.recent_orders.length ? (
                <div className="table-scroll">
                  <table>
                    <thead>
                      <tr>
                        <th>Pedido</th>
                        <th>Cliente</th>
                        <th>Fecha</th>
                        <th>Total</th>
                        <th>Estado</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.recent_orders.map((order) => (
                        <tr key={order.id}>
                          <td>
                            <a href={`/admin/pedidos/${order.id}`} onClick={(event) => go(event, `/admin/pedidos/${order.id}`)}>
                              <strong>#{order.id}</strong>
                            </a>
                          </td>
                          <td>{order.customer_name}</td>
                          <td>{dateTime.format(new Date(order.created_at))}</td>
                          <td>{money(order.total)}</td>
                          <td>
                            <span className={`badge dash-badge-${order.fulfillment_status}`}>{STATUS_LABEL[order.fulfillment_status] || order.fulfillment_status}</span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ) : (
                <p className="dash-empty">Cuando tus clientes paguen un pedido, aparecerá aquí.</p>
              )}
            </section>
            <section className="surface dash-card dash-wide">
              <header>
                <h2>Tu equipo</h2>
                <a href="/admin/usuarios" onClick={(event) => go(event, "/admin/usuarios")}>
                  Administrar →
                </a>
              </header>
              <ul className="dash-team">
                {[
                  ["Administradores", data.team.admin],
                  ["Despachadores", data.team.dispatcher],
                  ["Repartidores", data.team.delivery],
                  ["Clientes registrados", data.team.customers],
                ].map(([label, value]) => (
                  <li key={label}>
                    <strong>{value}</strong>
                    <span>{label}</span>
                  </li>
                ))}
              </ul>
            </section>
          </div>
        </>
      )}
    </>
  );
}
