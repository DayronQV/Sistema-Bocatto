import { useEffect, useRef } from "react";
import Icon from "./Icon";
import CartContents, { CartTotals } from "./CartContents";

export default function CartDrawer({ cart, user, navigate }) {
  const dialog = useRef(null);
  useEffect(() => {
    const element = dialog.current;
    if (cart.open && !element.open) element.showModal();
    if (!cart.open && element.open) element.close();
  }, [cart.open]);
  function go(to) {
    cart.closeDrawer();
    navigate(to);
  }
  return (
    <dialog
      ref={dialog}
      className="shopping-drawer"
      onCancel={cart.closeDrawer}
      aria-labelledby="cart-drawer-title"
      onClick={(event) => {
        if (event.target === dialog.current) cart.closeDrawer();
      }}
    >
      <div className="drawer-inner">
        <button
          className="drawer-close icon-button"
          onClick={cart.closeDrawer}
          aria-label="Cerrar carrito"
        >
          <Icon name="close" />
        </button>
        <h2 id="cart-drawer-title">
          <Icon name="cart" size={31} />
          Tu carrito de compras <span>{cart.data?.item_count || 0}</span>
        </h2>
        {cart.error && (
          <div className="alert alert-error" role="alert">
            {cart.error}
          </div>
        )}
        <CartContents cart={cart} compact />
        {!!cart.data?.items.length && (
          <>
            <CartTotals data={cart.data} />
            <button
              className="button button-primary cart-checkout"
              disabled={
                cart.busy || !!cart.data.conflict || !!cart.data.issues.length
              }
              onClick={() =>
                go(user ? "/checkout" : "/login?continuar=/checkout")
              }
            >
              Continuar con mi pedido <Icon name="arrow" />
            </button>
            <button className="drawer-view-cart" onClick={() => go("/carrito")}>
              Ver mi carrito completo
            </button>
          </>
        )}
        <button className="continue-shopping" onClick={cart.closeDrawer}>
          Seguir explorando el menú
        </button>
      </div>
    </dialog>
  );
}
