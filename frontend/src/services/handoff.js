import { api } from "./api.js";
import { loginDestination } from "./navigation.js";

// El personal entra por el dominio central, pero trabaja en la dirección de su negocio
// (negocio.dominio): el token no se comparte entre direcciones, así que viaja un código de un solo uso.
const PARAM = "acceso";
const CODE = /^[A-Za-z0-9]{48}$/;

export const baseDomain = () => import.meta.env?.VITE_TENANCY_BASE_DOMAIN || "localhost";

export function businessUrl(location, domain, slug, path = "/") {
  const port = location.port ? `:${location.port}` : "";
  return `${location.protocol}//${slug}.${domain}${port}${path}`;
}

// Dirección del acceso central de la plataforma, donde inicia sesión el personal de todos los negocios.
export function centralUrl(location, domain, path = "/") {
  const port = location.port ? `:${location.port}` : "";
  return `${location.protocol}//${domain}${port}${path}`;
}

// Indica si la página está en el dominio central de la plataforma y no en la dirección de un negocio.
export function isCentralHost(location = window.location, domain = baseDomain()) {
  return [domain, "127.0.0.1"].includes(location.hostname);
}

// El personal inicia sesión en el acceso central, no en la tienda de clientes de su negocio: al cerrar sesión
// (o al vencer) vuelve allí. Devuelve false si no corresponde (clientes, o ya está en el dominio central).
export function leaveToCentralLogin(role, { location = window.location, domain = baseDomain() } = {}) {
  if (role === "customer" || isCentralHost(location, domain)) return false;
  location.replace(centralUrl(location, domain, "/login"));
  return true;
}

// Lee el código de la dirección y lo quita de ella de inmediato para que no quede en el historial.
export function takeHandoffCode(location = window.location, history = window.history) {
  const url = new URL(location.href);
  const code = url.searchParams.get(PARAM);
  if (code === null) return null;
  url.searchParams.delete(PARAM);
  history.replaceState(history.state, "", url.pathname + url.search + url.hash);
  return CODE.test(code) ? code : null;
}

// Un código se cambia una sola vez aunque React ejecute el efecto dos veces (StrictMode).
const exchanges = new Map();
export function exchangeHandoff(code) {
  if (!exchanges.has(code))
    exchanges.set(
      code,
      api("/auth/exchange", { method: "POST", data: { code }, notifyUnauthorized: false })
        .then(() => true)
        .catch(() => false),
    );
  return exchanges.get(code);
}

// Pide el código en el dominio central y abre el negocio; devuelve false si no se pudo (se queda en el central).
export async function goToBusiness(role, { location = window.location, signal } = {}) {
  try {
    const { code, business_slug: slug } = await api("/auth/handoff", { method: "POST", signal });
    const path = `${loginDestination(role)}?${PARAM}=${code}`;
    location.replace(businessUrl(location, baseDomain(), slug, path));
    return true;
  } catch {
    return false;
  }
}
