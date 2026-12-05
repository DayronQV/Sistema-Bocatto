import { useEffect, useRef } from "react";
import Icon from "./Icon";
import { money } from "./catalog";

// Ningún carrito se descarta hasta que el cliente confirme su elección.
export default function CartConflict({ cart }) {
  const dialog = useRef(null),
    conflict = cart.data?.conflict;
  useEffect(() => {
    const element = dialog.current;
    if (conflict && !element.open) element.showModal();
    if (!conflict && element.open) element.close();
  }, [conflict]);
  return (
    <dialog
      ref={dialog}
      className="cart-choice-dialog"
      aria-labelledby="cart-choice-title"
      onCancel={(event) => event.preventDefault()}
    >
      <header>
        <Icon name="cart" size={32} />
        <h2 id="cart-choice-title">Encontramos dos carritos</h2>
        <p>
          Tienes una selección guardada en tu cuenta y otra que preparaste antes
          de iniciar sesión. Elige cuál conservar.
        </p>
      </header>
      {cart.error && (
        <div className="alert alert-error" role="alert">
          {cart.error}
        </div>
      )}
      <div className="cart-choice-options">
        {conflict &&
          [
            ["account", "El de mi cuenta"],
            ["guest", "El que acabo de preparar"],
          ].map(([key, title]) => (
            <section key={key}>
              <h3>{title}</h3>
              <ul>
                {conflict[key].items.map((item) => (
                  <li key={item.product_id}>
                    <span>
                      {item.quantity} × {item.name}
                    </span>
                    <strong>{money(item.subtotal)}</strong>
                  </li>
                ))}
              </ul>
              <p className="choice-total">
                Total <strong>{money(conflict[key].total)}</strong>
              </p>
              <button
                className="button button-primary"
                disabled={cart.busy}
                onClick={() => cart.resolve(key).catch(() => {})}
              >
                {cart.busy
                  ? "Guardando…"
                  : `Conservar ${key === "account" ? "el de mi cuenta" : "esta selección"}`}
              </button>
            </section>
          ))}
      </div>
      <p className="form-hint">
        La selección que no elijas se descartará. Tus pedidos anteriores se
        conservan.
      </p>
    </dialog>
  );
}
