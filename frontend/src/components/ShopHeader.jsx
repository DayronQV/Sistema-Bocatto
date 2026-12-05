import Brand from "./Brand";
import Icon from "./Icon";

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
        </nav>
        <div className="shop-header-actions">
          <a
            href="/cuenta"
            onClick={(event) => link(event, "/cuenta")}
          >
            <Icon name="user" size={23} />
            <span>Mi cuenta</span>
          </a>
        </div>
      </header>
    </>
  );
}
