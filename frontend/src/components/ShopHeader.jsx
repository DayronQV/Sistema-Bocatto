import Brand from "./Brand";
import CartDrawer from "./CartDrawer";
import Icon from "./Icon";
import { loginDestination } from "../services/navigation";

// Encabezado de la tienda para quien no es cliente con sesión: el visitante ve cómo entrar o registrarse
// y su carrito; el personal ve el menú como lo ve el cliente, con un acceso para volver a su panel.
export default function ShopHeader({
  tenant,
  user,
  navigate,
  cart,
  search = null,
}) {
  if (user?.role === "customer") return null;
  const guest = !user;
  function link(event, to) {
    event.preventDefault();
    cart?.closeDrawer();
    navigate(to);
  }
  const count = cart?.data?.item_count || 0;
  return (
    <>
      <header className="shop-header">
        <a
          className="shop-header-brand"
          href="/catalogo"
          onClick={(event) => link(event, "/catalogo")}
        >
          <Brand tenant={tenant} large />
        </a>
        <div className="shop-header-search">{search}</div>
        <div className="shop-header-actions">
          {guest ? (
            <>
              {cart && (
                <button
                  className="shop-cart-button"
                  onClick={cart.openDrawer}
                  aria-label={`Abrir carrito, ${count} productos`}
                  title="Abrir carrito"
                >
                  <Icon name="cart" size={25} />
                  {count > 0 && <span>{count}</span>}
                </button>
              )}
              <a
                className="shop-login"
                href="/login"
                onClick={(event) => link(event, "/login")}
              >
                <Icon name="user" size={22} />
                <span>Iniciar sesión</span>
              </a>
              <a
                className="shop-signup"
                href="/registro"
                onClick={(event) => link(event, "/registro")}
              >
                Crear cuenta
              </a>
            </>
          ) : (
            <a
              className="shop-signup"
              href={loginDestination(user.role)}
              onClick={(event) => link(event, loginDestination(user.role))}
            >
              <Icon name="dashboard" size={20} />
              <span>Volver al panel</span>
            </a>
          )}
        </div>
      </header>
      {guest && cart && <CartDrawer cart={cart} navigate={navigate} />}
    </>
  );
}
