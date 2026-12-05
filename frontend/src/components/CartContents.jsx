import Icon from "./Icon";
import ProductImage from "./ProductImage";
import { money } from "./catalog";

export function CartTotals({ data }) {
  return (
    <div className="shopping-totals">
      <div>
        <span>
          Subtotal ({data.total_quantity}{" "}
          {data.total_quantity === 1 ? "unidad" : "unidades"})
        </span>
        <strong>{money(data.subtotal)}</strong>
      </div>
      <div>
        <span>Envío</span>
        <span className="free-delivery">Gratis</span>
      </div>
      <div className="shopping-total">
        <strong>Total a pagar</strong>
        <b>{money(data.total)}</b>
      </div>
    </div>
  );
}
export default function CartContents({ cart, compact = false }) {
  if (cart.loading)
    return (
      <div className="catalog-loading" role="status">
        Preparando tu carrito…
      </div>
    );
  if (!cart.data?.items.length)
    return (
      <div className="empty-shopping">
        <Icon name="cart" size={46} />
        <h2>Tu carrito está esperando</h2>
        <p>Agrega algo delicioso del menú para comenzar.</p>
      </div>
    );
  return (
    <div className={`shopping-items ${compact ? "compact-items" : ""}`}>
      {cart.data.items.map((item) => (
        <article key={item.product_id} className="shopping-item">
          <ProductImage product={item} />
          <div className="shopping-item-copy">
            <h3>{item.name}</h3>
            <p>{item.category}</p>
            {!item.available && (
              <span className="unavailable-message">Ya no está disponible</span>
            )}
            <div className="quantity-picker">
              <button
                aria-label={`Disminuir cantidad de ${item.name}`}
                disabled={cart.busy || item.quantity <= 1}
                onClick={() =>
                  cart
                    .quantity(item.product_id, item.quantity - 1)
                    .catch(() => {})
                }
              >
                −
              </button>
              <output aria-label={`Cantidad de ${item.name}`}>
                {item.quantity}
              </output>
              <button
                aria-label={`Aumentar cantidad de ${item.name}`}
                disabled={cart.busy || item.quantity >= 99 || !item.available}
                onClick={() =>
                  cart
                    .quantity(item.product_id, item.quantity + 1)
                    .catch(() => {})
                }
              >
                +
              </button>
            </div>
          </div>
          <div className="shopping-item-end">
            <strong>{money(item.subtotal)}</strong>
            <small>{money(item.unit_price)} c/u</small>
            <button
              className="remove-cart-item"
              aria-label={`Quitar ${item.name}`}
              disabled={cart.busy}
              onClick={() => cart.remove(item.product_id).catch(() => {})}
            >
              <Icon name="trash" size={19} />
            </button>
          </div>
        </article>
      ))}
    </div>
  );
}
