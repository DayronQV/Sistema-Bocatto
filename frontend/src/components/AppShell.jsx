import { Suspense, useEffect, useRef, useState } from "react";
import Brand from "./Brand";
import Icon from "./Icon";
import { api, prefetch } from "../services/api";
import CartDrawer from "./CartDrawer";
import { loginDestination } from "../services/navigation";
import { leaveToCentralLogin } from "../services/handoff";

// Datos que abre cada pantalla del menú; se piden al apuntar el enlace para que el clic ya los tenga.
const PREFETCH = {
  "/admin": ["/admin/dashboard"],
  "/admin/productos": [
    "/admin/categories",
    "/admin/products?sort=recent&page=1",
  ],
  "/admin/categorias": ["/admin/categories"],
  "/admin/pedidos": ["/despacho/pedidos?page=1"],
  "/catalogo": ["/catalog/categories", "/catalog/products?sort=name&page=1"],
};

export default function AppShell({
  tenant,
  user,
  navigate,
  onLogout,
  path,
  children,
  cart,
  storefront = false,
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [profileOpen, setProfileOpen] = useState(false);
  const profileRef = useRef(null);
  const profileButtonRef = useRef(null);

  useEffect(() => {
    setProfileOpen(false);
  }, [path]);

  // Cierra las opciones al salir del perfil o presionar Escape.
  useEffect(() => {
    if (!profileOpen) return;
    function closeOutside(event) {
      if (!profileRef.current?.contains(event.target)) setProfileOpen(false);
    }
    function closeOnEscape(event) {
      if (event.key === "Escape") {
        setProfileOpen(false);
        profileButtonRef.current?.focus();
      }
    }
    document.addEventListener("pointerdown", closeOutside);
    document.addEventListener("keydown", closeOnEscape);
    return () => {
      document.removeEventListener("pointerdown", closeOutside);
      document.removeEventListener("keydown", closeOnEscape);
    };
  }, [profileOpen]);
  const roles = {
    superadmin: "Superadministrador",
    admin: "Administrador",
    dispatcher: "Despachador",
    delivery: "Repartidor",
    customer: "Cliente",
  };
  const superadmin = user.role === "superadmin";
  const admin = user.role === "admin";
  const customer = user.role === "customer";
  const links = [
    ...(superadmin
      ? [{ path: "/plataforma/negocios", label: "Negocios", icon: "home" }]
      : []),
    ...(admin
      ? [
          { path: "/admin", label: "Dashboard", icon: "dashboard" },
          { path: "/admin/productos", label: "Productos", icon: "burger" },
          { path: "/admin/categorias", label: "Categorías", icon: "grid" },
          { path: "/admin/pedidos", label: "Pedidos", icon: "receipt" },
          { path: "/admin/usuarios", label: "Usuarios", icon: "users" },
        ]
      : []),
    ...(user.role === "customer"
      ? [
          { path: "/catalogo", label: "Catálogo", icon: "home" },
          { path: "/pedidos", label: "Mis pedidos", icon: "receipt" },
        ]
      : []),
    ...(user.role === "dispatcher"
      ? [{ path: "/pedidos", label: "Pedidos", icon: "receipt" }]
      : []),
    ...(user.role === "delivery"
      ? [{ path: "/entregas", label: "Mis entregas", icon: "truck" }]
      : []),
  ];
  const home = customer ? "/" : loginDestination(user.role);
  function activeLink(to) {
    if (to === "/catalogo") return customer && ["/", "/catalogo"].includes(path);
    if (to === "/carrito")
      return (
        ["/carrito", "/checkout"].includes(path) ||
        /^\/pedidos\/\d+\/pagar$/.test(path)
      );
    if (to === "/pedidos") return path === to || /^\/pedidos\/\d+$/.test(path);
    if (to === "/entregas") return path === to || /^\/entregas\/\d+$/.test(path);
    return (
      path === to ||
      (to === "/admin/productos" && path.startsWith("/admin/productos/")) ||
      (to === "/admin/pedidos" && path.startsWith("/admin/pedidos/"))
    );
  }
  function warm(to) {
    const paths =
      to === "/pedidos"
        ? [user.role === "customer" ? "/pedidos?page=1" : "/despacho/pedidos?page=1"]
        : PREFETCH[to];
    paths?.forEach(prefetch);
  }
  function go(event, to) {
    event.preventDefault();
    setMobileOpen(false);
    setProfileOpen(false);
    cart?.closeDrawer();
    navigate(to);
  }
  async function logout() {
    setProfileOpen(false);
    setBusy(true);
    try {
      await api(superadmin ? "/platform/logout" : "/auth/logout", { method: "POST" });
      onLogout();
      // El personal vuelve al login central de la plataforma; el cliente, al de la tienda.
      if (!leaveToCentralLogin(user.role)) navigate("/login", true);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  }
  return (
    <div
      className={`admin-layout ${customer ? "customer-layout" : ""} ${collapsed ? "sidebar-collapsed" : ""} ${mobileOpen ? "mobile-menu-open" : ""}`}
      data-brand="generic"
    >
      {mobileOpen && (
        <button
          className="sidebar-backdrop"
          onClick={() => setMobileOpen(false)}
          aria-label="Cerrar menú"
        />
      )}
      <aside className="admin-sidebar" id="account-sidebar">
        <a
          className="sidebar-brand"
          href={home}
          onClick={(event) => go(event, home)}
        >
          <Brand tenant={tenant} large />
        </a>
        {admin && storefront && (
          <a
            className="sidebar-store-button"
            href="/catalogo"
            onClick={(event) => go(event, "/catalogo")}
          >
            <Icon name="home" size={18} />
            Abrir tienda
          </a>
        )}
        <nav aria-label="Menú de cuenta">
          {links.map((link) => (
            <a
              key={link.path}
              href={link.path}
              className={activeLink(link.path) ? "active" : ""}
              aria-current={activeLink(link.path) ? "page" : undefined}
              onPointerEnter={() => warm(link.path)}
              onFocus={() => warm(link.path)}
              onPointerDown={() => warm(link.path)}
              onClick={(event) => go(event, link.path)}
            >
              <Icon name={link.icon} />
              <span>{link.label}</span>
            </a>
          ))}
        </nav>
        <div className="sidebar-bottom" aria-hidden="true">
          <Icon name="burger" size={118} />
          <span />
        </div>
      </aside>
      <header className="admin-topbar">
        <button
          className="menu-button desktop-menu-toggle"
          onClick={() => setCollapsed(!collapsed)}
          aria-label={collapsed ? "Mostrar menú" : "Ocultar menú"}
          aria-expanded={!collapsed}
          aria-controls="account-sidebar"
        >
          <Icon name="menu" />
        </button>
        <button
          className="menu-button mobile-menu-toggle"
          onClick={() => setMobileOpen(!mobileOpen)}
          aria-label="Mostrar menú"
          aria-expanded={mobileOpen}
          aria-controls="account-sidebar"
        >
          <Icon name="menu" />
        </button>
        <span className="topbar-caption">
          {superadmin ? "Panel de la plataforma" : "El buen sabor empieza aquí"}
        </span>
        <div className="admin-profile">
          {customer && cart && (
            <button
              className="icon-button customer-cart-button"
              onClick={cart.openDrawer}
              aria-label={`Abrir carrito, ${cart.data?.item_count || 0} productos`}
              title="Abrir carrito"
            >
              <Icon name="cart" size={23} />
              <span>{cart.data?.item_count || 0}</span>
            </button>
          )}
          <div
            className="profile-dropdown"
            ref={profileRef}
            onBlur={(event) => {
              if (!event.currentTarget.contains(event.relatedTarget))
                setProfileOpen(false);
            }}
          >
            <button
              className="profile-trigger"
              ref={profileButtonRef}
              onClick={() => setProfileOpen(!profileOpen)}
              disabled={busy}
              aria-label={busy ? "Cerrando sesión" : `Perfil de ${user.name}`}
              aria-expanded={profileOpen}
              aria-controls="profile-options"
            >
              <span className="profile-icon">
                <Icon name="user" size={26} />
              </span>
              <span className="profile-trigger-details">
                <strong>{user.name}</strong>
                <small>{roles[user.role]}</small>
              </span>
              <Icon name="chevron" size={16} />
            </button>
            {profileOpen && (
              <nav
                className="profile-options"
                id="profile-options"
                aria-label="Opciones del perfil"
              >
                {!superadmin && (
                  <a href="/cuenta" onClick={(event) => go(event, "/cuenta")}>
                    <Icon name="user" size={18} />
                    Mi cuenta
                  </a>
                )}
                <button onClick={logout} disabled={busy}>
                  <Icon name="logout" size={18} />
                  Cerrar sesión
                </button>
              </nav>
            )}
          </div>
        </div>
      </header>
      {customer && cart && (
        <CartDrawer cart={cart} navigate={navigate} />
      )}
      <main className="admin-content">
        {error && (
          <div role="alert" className="alert alert-error">
            {error}
          </div>
        )}
        <Suspense fallback={<div className="loader" role="status" aria-label="Cargando" />}>
          {children}
        </Suspense>
      </main>
    </div>
  );
}
