import { useCallback, useEffect, useState } from "react";
import AppShell from "./components/AppShell";
import AccountPage from "./pages/AccountPage";
import AuthPage from "./pages/AuthPage";
import Home from "./pages/Home";
import ResetAccessPage from "./pages/ResetAccessPage";
import WorkersPage from "./pages/WorkersPage";
import CatalogPage from "./pages/CatalogPage";
import CategoriesPage from "./pages/CategoriesPage";
import ProductsPage from "./pages/ProductsPage";
import ProductEditorPage from "./pages/ProductEditorPage";
import { api } from "./services/api";

export default function PlatformApp() {
  const [path, setPath] = useState(
    window.location.pathname + window.location.search,
  );
  const [tenant, setTenant] = useState(null);
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const route = path.split("?")[0];
  const central = [
    import.meta.env.VITE_TENANCY_BASE_DOMAIN || "localhost",
    "127.0.0.1",
  ].includes(window.location.hostname);
  const navigate = useCallback((to, replace = false) => {
    window.history[replace ? "replaceState" : "pushState"]({}, "", to);
    setPath(to);
    window.scrollTo(0, 0);
  }, []);

  useEffect(() => {
    const pop = () =>
      setPath(window.location.pathname + window.location.search);
    const expired = () => {
      setUser(null);
      navigate("/login", true);
    };
    window.addEventListener("popstate", pop);
    window.addEventListener("auth:expired", expired);
    return () => {
      window.removeEventListener("popstate", pop);
      window.removeEventListener("auth:expired", expired);
    };
  }, [navigate]);

  useEffect(() => {
    if (central) {
      setLoading(false);
      return;
    }
    const controller = new AbortController();
    async function load() {
      try {
        const business = await api("/tenant", { signal: controller.signal });
        setTenant(business);
        document.title = `${business.name} · Mi cuenta`;
        try {
          // Una visita sin sesión debe poder abrir también el registro directamente.
          setUser(
            await api("/auth/me", {
              signal: controller.signal,
              notifyUnauthorized: false,
            }),
          );
        } catch (err) {
          if (err.status !== 401) throw err;
        }
      } catch (err) {
        if (err.name !== "AbortError")
          setError(
            err.status === 404
              ? "No encontramos este negocio. Revisa la dirección e intenta nuevamente."
              : "No pudimos conectar con el negocio. Recarga la página para intentarlo de nuevo.",
          );
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    }
    load();
    return () => controller.abort();
  }, [central]);

  useEffect(() => {
    if (loading || !tenant) return;
    if (!user && !["/", "/catalogo", "/login", "/registro"].includes(route))
      navigate("/login", true);
    if (user && ["/login", "/registro"].includes(route))
      navigate("/cuenta", true);
    if (user && user.role !== "admin" && route.startsWith("/admin/"))
      navigate("/cuenta", true);
  }, [loading, tenant, user, route, navigate]);

  if (central) return <Home />;
  if (loading)
    return (
      <main className="status-screen">
        <span className="loader" />
        <p>Preparando tu acceso…</p>
      </main>
    );
  if (error)
    return (
      <main className="status-screen">
        <h1>No pudimos abrir este negocio</h1>
        <p role="alert">{error}</p>
        <button
          className="button button-primary"
          onClick={() => window.location.reload()}
        >
          Intentar nuevamente
        </button>
      </main>
    );
  if (["/", "/catalogo"].includes(route))
    return <CatalogPage tenant={tenant} user={user} navigate={navigate} />;
  if (!user)
    return (
      <AuthPage
        key={route}
        tenant={tenant}
        register={route === "/registro"}
        navigate={navigate}
        onAuthenticated={setUser}
      />
    );

  return (
    <AppShell
      tenant={tenant}
      user={user}
      path={route}
      navigate={navigate}
      onLogout={() => setUser(null)}
    >
      {route === "/admin/trabajadores" && user.role === "admin" ? (
        <WorkersPage navigate={navigate} />
      ) : route === "/admin/restablecer" && user.role === "admin" ? (
        <ResetAccessPage key={path} />
      ) : route === "/admin/productos" && user.role === "admin" ? (
        <ProductsPage navigate={navigate} />
      ) : route === "/admin/categorias" && user.role === "admin" ? (
        <CategoriesPage />
      ) : (route === "/admin/productos/nuevo" ||
          /^\/admin\/productos\/\d+\/editar$/.test(route)) &&
        user.role === "admin" ? (
        <ProductEditorPage
          key={route}
          tenant={tenant}
          productId={route.match(/^\/admin\/productos\/(\d+)\/editar$/)?.[1]}
          navigate={navigate}
        />
      ) : (
        <AccountPage user={user} tenant={tenant} />
      )}
    </AppShell>
  );
}
