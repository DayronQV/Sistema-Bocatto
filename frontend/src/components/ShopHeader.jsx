import Brand from "./Brand";
import Icon from "./Icon";
import CartDrawer from "./CartDrawer";
import CartConflict from "./CartConflict";

export default function ShopHeader({
  tenant,
  user,
  navigate,
  cart,
  active = "menu",
}) {
  if (user?.role === "customer") return null;
  function link(event, to) {
    event.preventDefault();
    cart.closeDrawer();
    navigate(to);
  }
  const canShop = !user || user.role === "customer";
  return (
    <>
      <header className="shop-header">
        <a
          className="shop-header-brand"
          href="/"
          onClick={(event) => link(event, "/")}
        >
          <Brand tenant={tenant} large />
        </a>
        <nav aria-label="Navegación de la tienda">
          <a href="/" onClick={(event) => link(event, "/")}>
            <Icon name="home" size={21} />
            Inicio
          </a>
          <a
            className={active === "menu" ? "active" : ""}
            href="/catalogo"
            onClick={(event) => link(event, "/catalogo")}
          >
            <Icon name="menu" size={21} />
            Menú
          </a>
          {canShop && (
            <a
              className={active === "orders" ? "active" : ""}
              href={user ? "/pedidos" : "/login?continuar=/pedidos"}
              onClick={(event) =>
                link(event, user ? "/pedidos" : "/login?continuar=/pedidos")
              }
            >
              <Icon name="receipt" size={21} />
              Mis pedidos
            </a>
          )}
        </nav>
        <div className="shop-header-actions">
          {canShop && (
            <button
              className="shop-cart-button"
              onClick={cart.openDrawer}
              aria-label={`Abrir carrito, ${cart.data?.item_count || 0} productos`}
            >
              <Icon name="cart" size={28} />
              <span>{cart.data?.item_count || 0}</span>
            </button>
          )}
          <a
            href={user ? "/cuenta" : "/login"}
            onClick={(event) => link(event, user ? "/cuenta" : "/login")}
          >
            <Icon name="user" size={23} />
            <span>{user ? "Mi cuenta" : "Ingresar"}</span>
          </a>
        </div>
      </header>
      {canShop && (
        <>
          <CartDrawer cart={cart} user={user} navigate={navigate} />
          <CartConflict cart={cart} />
        </>
      )}
    </>
  );
}
