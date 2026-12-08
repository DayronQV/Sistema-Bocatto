import { lazy, useCallback, useEffect, useRef, useState } from "react";
import AppShell from "./components/AppShell";
import AuthPage, { PLATFORM } from "./pages/AuthPage";
import CartPage from "./pages/CartPage";
import CatalogPage from "./pages/CatalogPage";
import { api } from "./services/api";
import {
  exchangeHandoff,
  goToBusiness,
  leaveToCentralLogin,
  takeHandoffCode,
} from "./services/handoff";
import {
  isStorefrontRoute,
  loginDestination,
  requiresAccount,
} from "./services/navigation";
import { getToken } from "./services/session";
import useGuestCart from "./services/useGuestCart";
import useShoppingCart from "./services/useShoppingCart";

// Las pantallas que no son del menú inicial se descargan al abrirlas (Leaflet solo llega con checkout/despacho/entregas).
const AccountPage = lazy(() => import("./pages/AccountPage"));
const BusinessesPage = lazy(() => import("./pages/BusinessesPage"));
const DashboardPage = lazy(() => import("./pages/DashboardPage"));
const UsersPage = lazy(() => import("./pages/UsersPage"));
const CategoriesPage = lazy(() => import("./pages/CategoriesPage"));
const ProductsPage = lazy(() => import("./pages/ProductsPage"));
const ProductEditorPage = lazy(() => import("./pages/ProductEditorPage"));
const CheckoutPage = lazy(() => import("./pages/CheckoutPage"));
const OrdersPage = lazy(() => import("./pages/OrdersPage"));
const PaymentPage = lazy(() => import("./pages/PaymentPage"));
const FulfillmentPage = lazy(() => import("./pages/FulfillmentPage"));
const DeliveryPage = lazy(() => import("./pages/DeliveryPage"));

// El código de un solo uso que trae el personal desde el acceso central se lee (y se quita de la dirección)
// una sola vez, antes de que la aplicación decida qué pantalla mostrar.
const handoffCode = typeof window === "undefined" ? null : takeHandoffCode();

export default function PlatformApp() {
  const [path, setPath] = useState(
    window.location.pathname + window.location.search,
  );
  const [tenant, setTenant] = useState(null);
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const route = path.split("?")[0];
  // El manejador de sesión vencida vive en un efecto que no se rehace: lee el rol actual desde aquí.
  const roleRef = useRef(null);
  roleRef.current = user?.role ?? null;
  const continuation = new URLSearchParams(path.split("?")[1] || "").get(
    "continuar",
  );
  const returnTo = loginDestination("customer", continuation);
  const central = [
    import.meta.env.VITE_TENANCY_BASE_DOMAIN || "localhost",
    "127.0.0.1",
  ].includes(window.location.hostname);
  const serverCart = useShoppingCart(tenant, user, !loading && !central);
  // Sin cuenta, el visitante arma su carrito en este navegador; al iniciar sesión pasa al del servidor.
  const guestCart = useGuestCart(tenant, !loading && !central && !user);
  const cart = user ? serverCart : guestCart;
  const navigate = useCallback((to, replace = false) => {
    window.history[replace ? "replaceState" : "pushState"]({}, "", to);
    setPath(to);
    window.scrollTo(0, 0);
  }, []);

  useEffect(() => {
    const pop = () =>
      setPath(window.location.pathname + window.location.search);
    const expired = () => {
      const role = roleRef.current;
      setUser(null);
      // Si vence la sesión del personal, vuelve al login central; el cliente, al de la tienda.
      if (role === null || !leaveToCentralLogin(role)) navigate("/login", true);
    };
    window.addEventListener("popstate", pop);
    window.addEventListener("auth:expired", expired);
    return () => {
      window.removeEventListener("popstate", pop);
      window.removeEventListener("auth:expired", expired);
    };
  }, [navigate]);

  useEffect(() => {
    const controller = new AbortController();
    async function loadStaff() {
      let leaving = false;
      // En la plataforma entra el personal; su negocio se deduce de la cuenta, no de la dirección.
      document.title = "BOCATTO · Acceso para negocios";
      try {
        // Primero se averigua si hay sesión y de qué tipo, para no provocar errores 401 al visitante.
        const { scope } = await api("/auth/scope", { signal: controller.signal });
        if (scope === "platform") {
          setUser(await api("/platform/me", { signal: controller.signal }));
          setTenant(PLATFORM);
          document.title = "BOCATTO · Plataforma";
          return;
        }
        if (scope !== "business") return;
        const staff = await api("/auth/me", {
          signal: controller.signal,
          notifyUnauthorized: false,
        });
        // El personal trabaja en la dirección de su negocio; si no se puede ir, sigue aquí.
        if (await goToBusiness(staff.role, { signal: controller.signal })) {
          leaving = true;
          return;
        }
        const business = await api("/auth/business", { signal: controller.signal });
        setUser(staff);
        setTenant(business);
        document.title = `${business.name} · Panel`;
      } catch (err) {
        if (err.name !== "AbortError" && err.status !== 401)
          setError(
            "No pudimos conectar con la plataforma. Recarga la página para intentarlo de nuevo.",
          );
      } finally {
        if (!leaving && !controller.signal.aborted) setLoading(false);
      }
    }
    if (central) {
      loadStaff();
      return () => controller.abort();
    }
    async function load() {
      try {
        // El personal llega desde el acceso central con un código de un solo uso: se cambia por su sesión.
        if (handoffCode) await exchangeHandoff(handoffCode);
        if (controller.signal.aborted) return;
        const business = await api("/tenant", { signal: controller.signal });
        setTenant(business);
        document.title = `${business.name} · Menú y pedidos`;
        try {
          // Una visita sin sesión debe poder abrir también el registro directamente; sin token no hay
          // nada que preguntar (se evita una llamada que solo respondería 401).
          if (getToken())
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
    // El superadministrador solo tiene la gestión de negocios.
    if (user?.role === "superadmin") {
      if (route !== "/plataforma/negocios")
        navigate("/plataforma/negocios", true);
      return;
    }
    if (user && route.startsWith("/plataforma"))
      navigate(loginDestination(user.role), true);
    if (
      !user &&
      (central
        ? !["/login", "/registro"].includes(route)
        : requiresAccount(route))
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
    // Las entregas son exclusivas del repartidor.
    if (
      user &&
      user.role !== "delivery" &&
      (route === "/entregas" || /^\/entregas\/\d+$/.test(route))
    )
      navigate(loginDestination(user.role), true);
    // En el dominio central no hay menú de clientes: la raíz lleva al panel de cada cuenta.
    if (user && central && route === "/")
      navigate(loginDestination(user.role), true);
    if (user && user.role !== "admin" && (route === "/admin" || route.startsWith("/admin/")))
      navigate(loginDestination(user.role), true);
  }, [loading, tenant, user, route, navigate, returnTo, central]);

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
  // Sin cuenta se puede ver el menú y armar el carrito; comprar exige iniciar sesión (formulario aparte).
  if (!user && !central && isStorefrontRoute(route)) {
    const shared = { tenant, user, navigate, cart };
    return route === "/carrito" ? <CartPage {...shared} /> : <CatalogPage {...shared} />;
  }
  if (!user)
    return (
      <AuthPage
        key={route}
        tenant={tenant}
        central={central}
        register={!central && route === "/registro"}
        navigate={navigate}
        onAuthenticated={(account, business) => {
          setUser(account);
          if (business) setTenant(business);
        }}
        returnTo={returnTo}
      />
    );
  if (user.role === "superadmin")
    return (
      <AppShell
        tenant={tenant}
        user={user}
        path={route}
        navigate={navigate}
        onLogout={() => setUser(null)}
      >
        {route === "/plataforma/negocios" && <BusinessesPage />}
      </AppShell>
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
  // La dirección del negocio (/) es la del cliente: muestra el menú aunque haya una sesión del personal abierta,
  // con un acceso para volver a su panel.
  if (!central && ["/", "/catalogo"].includes(route))
    return <CatalogPage {...{ tenant, user, navigate, cart }} />;
  if (!central && route === "/carrito")
    return <CartPage {...{ tenant, user, navigate, cart }} />;
  return (
    <AppShell
      tenant={tenant}
      user={user}
      path={route}
      navigate={navigate}
      onLogout={() => setUser(null)}
      cart={cart}
      storefront={!central}
    >
      {(route === "/entregas" || /^\/entregas\/\d+$/.test(route)) &&
      user.role === "delivery" ? (
        <DeliveryPage
          key={route}
          navigate={navigate}
          orderId={route.match(/^\/entregas\/(\d+)$/)?.[1]}
          basePath="/entregas"
        />
      ) : (route === "/admin/pedidos" ||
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
      ) : route === "/admin" && user.role === "admin" ? (
        <DashboardPage tenant={tenant} navigate={navigate} />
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
