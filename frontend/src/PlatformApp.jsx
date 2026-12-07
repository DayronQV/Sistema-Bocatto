import { useCallback, useEffect, useState } from "react";
import AppShell from "./components/AppShell";
import AccountPage from "./pages/AccountPage";
import AuthPage from "./pages/AuthPage";
import Home from "./pages/Home";
import UsersPage from "./pages/UsersPage";
import CatalogPage from "./pages/CatalogPage";
import CategoriesPage from "./pages/CategoriesPage";
import ProductsPage from "./pages/ProductsPage";
import ProductEditorPage from "./pages/ProductEditorPage";
import { api } from "./services/api";
import { loginDestination, requiresAccount } from "./services/navigation";
import useShoppingCart from "./services/useShoppingCart";
import CartPage from "./pages/CartPage";
import CheckoutPage from "./pages/CheckoutPage";
import OrdersPage from "./pages/OrdersPage";
import PaymentPage from "./pages/PaymentPage";
import FulfillmentPage from "./pages/FulfillmentPage";

export default function PlatformApp() {
  const [path, setPath] = useState(
    window.location.pathname + window.location.search,
  );
  const [tenant, setTenant] = useState(null);
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const route = path.split("?")[0];
  const continuation = new URLSearchParams(path.split("?")[1] || "").get(
    "continuar",
  );
  const returnTo = loginDestination("customer", continuation);
  const central = [
    import.meta.env.VITE_TENANCY_BASE_DOMAIN || "localhost",
    "127.0.0.1",
  ].includes(window.location.hostname);
  const cart = useShoppingCart(tenant, user, !loading && !central);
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
    if (
      !user &&
      requiresAccount(route)
    )
      navigate("/login?continuar=" + encodeURIComponent(route), true);
    if (user && ["/login", "/registro"].includes(route))
      navigate(loginDestination(user.role, returnTo), true);
    if (
      user &&
      user.role !== "customer" &&
      (route === "/checkout" || /^\/pedidos\/\d+\/pagar$/.test(route))
    )
      navigate(loginDestination(user.role), true);
    // El historial de pedidos del cliente y la atención del despachador comparten /pedidos.
    if (
      user &&
      !["customer", "dispatcher"].includes(user.role) &&
      (route === "/pedidos" || /^\/pedidos\/\d+$/.test(route))
    )
      navigate(loginDestination(user.role), true);
    if (user && user.role === "dispatcher" && ["/", "/catalogo"].includes(route))
      navigate("/pedidos", true);
    if (user && user.role !== "admin" && route.startsWith("/admin/"))
      navigate(loginDestination(user.role), true);
  }, [loading, tenant, user, route, navigate, returnTo]);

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
  if (!user)
    return (
      <AuthPage
        key={route}
        tenant={tenant}
        register={route === "/registro"}
        navigate={navigate}
        onAuthenticated={setUser}
        returnTo={returnTo}
      />
    );
  // El cliente conserva su menú mientras cambia el contenido de cada opción.
  if (user?.role === "customer") {
    const shared = { tenant, user, navigate, cart };
    let content;
    if (["/", "/catalogo"].includes(route))
      content = <CatalogPage {...shared} />;
    else if (route === "/carrito") content = <CartPage {...shared} />;
    else if (route === "/checkout") content = <CheckoutPage {...shared} />;
    else if (/^\/pedidos\/\d+\/pagar$/.test(route))
      content = (
        <PaymentPage
          key={route}
          {...shared}
          orderId={route.match(/^\/pedidos\/(\d+)\/pagar$/)[1]}
        />
      );
    else if (route === "/pedidos" || /^\/pedidos\/\d+$/.test(route))
      content = (
        <OrdersPage
          key={route}
          {...shared}
          orderId={route.match(/^\/pedidos\/(\d+)$/)?.[1]}
        />
      );
    else if (route === "/cuenta")
      content = <AccountPage user={user} tenant={tenant} onUpdated={setUser} />;
    return (
      <AppShell {...shared} path={route} onLogout={() => setUser(null)}>
        {content}
      </AppShell>
    );
  }
  if (user?.role !== "admin" && ["/", "/catalogo"].includes(route))
    return <CatalogPage {...{ tenant, user, navigate, cart }} />;
  if (route === "/carrito")
    return <CartPage {...{ tenant, user, navigate, cart }} />;
  return (
    <AppShell
      tenant={tenant}
      user={user}
      path={route}
      navigate={navigate}
      onLogout={() => setUser(null)}
      cart={cart}
      empty={user.role === "admin" && ["/", "/admin", "/catalogo"].includes(route)}
    >
      {(route === "/admin/pedidos" ||
        /^\/admin\/pedidos\/\d+$/.test(route)) &&
      user.role === "admin" ? (
        <FulfillmentPage
          key={route}
          tenant={tenant}
          user={user}
          navigate={navigate}
          orderId={route.match(/^\/admin\/pedidos\/(\d+)$/)?.[1]}
          basePath="/admin/pedidos"
        />
      ) : (route === "/pedidos" || /^\/pedidos\/\d+$/.test(route)) &&
        user.role === "dispatcher" ? (
        <FulfillmentPage
          key={route}
          tenant={tenant}
          user={user}
          navigate={navigate}
          orderId={route.match(/^\/pedidos\/(\d+)$/)?.[1]}
          basePath="/pedidos"
        />
      ) : route === "/admin/usuarios" && user.role === "admin" ? (
        <UsersPage currentUser={user} />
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
      ) : route === "/cuenta" ? (
        <AccountPage user={user} tenant={tenant} onUpdated={setUser} />
      ) : null}
    </AppShell>
  );
}
