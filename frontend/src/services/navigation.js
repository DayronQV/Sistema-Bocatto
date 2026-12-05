// Define la pantalla inicial por rol y conserva solo destinos de compra conocidos.
export function loginDestination(role, continuation) {
  if (role === "admin") return "/admin";
  if (role !== "customer") return "/cuenta";

  const allowed =
    ["/catalogo", "/checkout", "/carrito", "/pedidos"].includes(continuation) ||
    /^\/pedidos\/\d+(?:\/pagar)?$/.test(continuation || "");

  return allowed ? continuation : "/catalogo";
}
