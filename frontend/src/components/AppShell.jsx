import { useState } from "react";
import Brand from "./Brand";
import Icon from "./Icon";
import { api } from "../services/api";
import CartConflict from "./CartConflict";

export default function AppShell({
  tenant,
  user,
  navigate,
  onLogout,
  path,
  children,
  cart,
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const roles = {
    admin: "Administrador",
    worker: "Trabajador",
    customer: "Cliente",
  };
  const admin = user.role === "admin";
  const links = [
    { path: "/cuenta", label: "Mi cuenta", icon: "user" },
    ...(admin
      ? [
          { path: "/admin/productos", label: "Productos", icon: "burger" },
          { path: "/admin/categorias", label: "Categorías", icon: "grid" },
          { path: "/admin/trabajadores", label: "Trabajadores", icon: "users" },
          {
            path: "/admin/restablecer",
            label: "Restablecer acceso",
            icon: "lock",
          },
        ]
      : []),
    ...(user.role === "customer"
      ? [
          { path: "/carrito", label: "Mi carrito", icon: "cart" },
          { path: "/pedidos", label: "Mis pedidos", icon: "receipt" },
        ]
      : []),
    { path: "/", label: "Ver catálogo", icon: "home" },
  ];
  function go(event, to) {
    event.preventDefault();
    setMobileOpen(false);
    navigate(to);
  }
  async function logout() {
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
      className={`admin-layout ${collapsed ? "sidebar-collapsed" : ""} ${mobileOpen ? "mobile-menu-open" : ""}`}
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
          href="/"
          onClick={(event) => go(event, "/")}
        >
          <Brand tenant={tenant} large />
        </a>
        <p className="sidebar-role">{roles[user.role]}</p>
        <nav aria-label="Menú de cuenta">
          {links.map((link) => (
            <div key={link.path}>
              <a
                href={link.path}
                className={
                  path === link.path ||
                  (link.path === "/admin/productos" &&
                    path.startsWith("/admin/productos/"))
                    ? "active"
                    : ""
                }
                onClick={(event) => go(event, link.path)}
              >
                <Icon name={link.icon} />
                <span>{link.label}</span>
                {link.path === "/admin/productos" && (
                  <Icon name="chevron" size={15} />
                )}
              </a>
              {link.path === "/admin/productos" &&
                path.startsWith("/admin/productos") && (
                  <div className="sidebar-submenu">
                    <a
                      href="/admin/productos"
                      className={path === "/admin/productos" ? "current" : ""}
                      onClick={(event) => go(event, "/admin/productos")}
                    >
                      Listado de productos
                    </a>
                    <a
                      href="/admin/productos/nuevo"
                      className={
                        path === "/admin/productos/nuevo" ? "current" : ""
                      }
                      onClick={(event) => go(event, "/admin/productos/nuevo")}
                    >
                      Registrar producto
                    </a>
                  </div>
                )}
            </div>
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
          <span className="profile-icon">
            <Icon name="user" size={26} />
          </span>
          <div>
            <strong>{user.name}</strong>
            <small>{roles[user.role]}</small>
          </div>
          <button
            className="icon-button"
            onClick={logout}
            disabled={busy}
            aria-label={busy ? "Cerrando sesión" : "Salir"}
            title="Cerrar sesión"
          >
            <Icon name="logout" />
          </button>
        </div>
      </header>
      {user.role === "customer" && cart && <CartConflict cart={cart} />}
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
