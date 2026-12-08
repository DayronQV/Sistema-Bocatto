// Define la pantalla inicial por rol y conserva solo destinos de compra conocidos.
// El menú y el carrito se pueden ver sin cuenta; comprar y todo lo demás exige iniciar sesión.
export const PUBLIC_ROUTES = ["/", "/catalogo", "/carrito", "/login", "/registro"];

export function requiresAccount(route) {
  return !PUBLIC_ROUTES.includes(route);
}

// Pantallas de la tienda que un visitante sin cuenta puede abrir.
export function isStorefrontRoute(route) {
  return ["/", "/catalogo", "/carrito"].includes(route);
}

export function loginDestination(role, continuation) {
  if (role === "superadmin") return "/plataforma/negocios";
  if (role === "admin") return "/admin";
  if (role === "dispatcher") return "/pedidos";
  if (role === "delivery") return "/entregas";
  if (role !== "customer") return "/cuenta";

  const allowed =
    ["/catalogo", "/checkout", "/carrito", "/pedidos"].includes(continuation) ||
    /^\/pedidos\/\d+(?:\/pagar)?$/.test(continuation || "");

  return allowed ? continuation : "/catalogo";
}
