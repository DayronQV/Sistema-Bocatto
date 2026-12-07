// Define la pantalla inicial por rol y conserva solo destinos de compra conocidos.
export function requiresAccount(route) {
  return !["/login", "/registro"].includes(route);
}

export function loginDestination(role, continuation) {
  if (role === "admin") return "/admin";
  if (role === "dispatcher") return "/pedidos";
  if (role !== "customer") return "/cuenta";

  const allowed =
    ["/catalogo", "/checkout", "/carrito", "/pedidos"].includes(continuation) ||
    /^\/pedidos\/\d+(?:\/pagar)?$/.test(continuation || "");

  return allowed ? continuation : "/catalogo";
}
