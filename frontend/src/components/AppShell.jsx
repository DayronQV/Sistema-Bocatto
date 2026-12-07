import { useEffect, useRef, useState } from "react";
import Brand from "./Brand";
import Icon from "./Icon";
import { api } from "../services/api";
import CartDrawer from "./CartDrawer";

export default function AppShell({
  tenant,
  user,
  navigate,
  onLogout,
  path,
  children,
  cart,
  empty = false,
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
    admin: "Administrador",
    dispatcher: "Despachador",
    customer: "Cliente",
  };
  const admin = user.role === "admin";
  const customer = user.role === "customer";
  const links = [
    ...(admin
      ? [
          { path: "/admin/productos", label: "Productos", icon: "burger" },
          { path: "/admin/categorias", label: "Categorías", icon: "grid" },
          { path: "/admin/pedidos", label: "Pedidos", icon: "receipt" },
          { path: "/admin/usuarios", label: "Usuarios", icon: "users" },
        ]
      : []),
    ...(user.role === "customer"
      ? [
          { path: "/catalogo", label: "Catálogo", icon: "home" },
          { path: "/carrito", label: "Mi carrito", icon: "cart" },
          { path: "/pedidos", label: "Mis pedidos", icon: "receipt" },
        ]
      : []),
    ...(!admin && !customer
      ? [{ path: "/pedidos", label: "Pedidos", icon: "receipt" }]
      : []),
  ];
  function activeLink(to) {
    if (to === "/catalogo") return ["/", "/catalogo"].includes(path);
    if (to === "/carrito")
      return (
        ["/carrito", "/checkout"].includes(path) ||
        /^\/pedidos\/\d+\/pagar$/.test(path)
      );
    if (to === "/pedidos") return path === to || /^\/pedidos\/\d+$/.test(path);
    return (
      path === to ||
      (to === "/admin/productos" && path.startsWith("/admin/productos/")) ||
      (to === "/admin/pedidos" && path.startsWith("/admin/pedidos/"))
    );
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
      await api("/auth/logout", { method: "POST" });
      onLogout();
      navigate("/login", true);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  }
  return (
    <div
      className={`admin-layout ${customer ? "customer-layout" : ""} ${empty ? "empty-panel" : ""} ${collapsed ? "sidebar-collapsed" : ""} ${mobileOpen ? "mobile-menu-open" : ""}`}
      data-brand={tenant.slug === "bocatto" ? "bocatto" : "generic"}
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
          href={admin ? "/admin" : "/"}
          onClick={(event) => go(event, admin ? "/admin" : "/")}
        >
          <Brand tenant={tenant} large />
        </a>
        <p className="sidebar-role">{roles[user.role]}</p>
        <nav aria-label="Menú de cuenta">
          {links.map((link) => (
            <a
              key={link.path}
              href={link.path}
              className={activeLink(link.path) ? "active" : ""}
              aria-current={activeLink(link.path) ? "page" : undefined}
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
        <span className="topbar-caption">El buen sabor empieza aquí</span>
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
                <a href="/cuenta" onClick={(event) => go(event, "/cuenta")}>
                  <Icon name="user" size={18} />
                  Mi cuenta
                </a>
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
        {children}
      </main>
    </div>
  );
}
