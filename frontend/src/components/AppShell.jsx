import { useState } from "react";
import Icon from "./Icon";
import { api } from "../services/api";

export default function AppShell({
  tenant,
  user,
  navigate,
  onLogout,
  path,
  children,
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const roles = {
    admin: "Administrador",
    worker: "Trabajador",
    customer: "Cliente",
  };
  const links = [{ path: "/cuenta", label: "Mi cuenta", icon: "user" }];
  if (user.role === "admin")
    links.push(
      { path: "/admin/trabajadores", label: "Trabajadores", icon: "users" },
      { path: "/admin/restablecer", label: "Restablecer acceso", icon: "lock" },
    );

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
      className="workspace"
      data-brand={tenant.slug === "bocatto" ? "bocatto" : "generic"}
    >
      <header className="workspace-header">
        <a
          className="wordmark"
          href="/cuenta"
          onClick={(event) => {
            event.preventDefault();
            navigate("/cuenta");
          }}
        >
          {tenant.name}
          <span>Mi espacio</span>
        </a>
        <div className="header-account">
          <div>
            <strong>{user.name}</strong>
            <span>{roles[user.role]}</span>
          </div>
          <button
            className="button button-quiet"
            onClick={logout}
            disabled={busy}
          >
            <Icon name="logout" size={18} />
            {busy ? "Saliendo…" : "Salir"}
          </button>
        </div>
      </header>
      <div className="workspace-layout">
        <nav className="workspace-nav" aria-label="Menú de cuenta">
          {links.map((link) => (
            <a
              key={link.path}
              className={path === link.path ? "active" : ""}
              href={link.path}
              onClick={(event) => {
                event.preventDefault();
                navigate(link.path);
              }}
            >
              <Icon name={link.icon} size={20} />
              {link.label}
            </a>
          ))}
        </nav>
        <main className="workspace-main">
          {error && (
            <div role="alert" className="alert alert-error">
              {error}
            </div>
          )}
          {children}
        </main>
      </div>
    </div>
  );
}
