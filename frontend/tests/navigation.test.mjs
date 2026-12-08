import test from "node:test";
import assert from "node:assert/strict";
import { isStorefrontRoute, loginDestination, requiresAccount } from "../src/services/navigation.js";

test("el menú y el carrito se abren sin cuenta; comprar y el resto exigen iniciar sesión", () => {
  for (const path of ["/", "/catalogo", "/carrito", "/login", "/registro"]) {
    assert.equal(requiresAccount(path), false);
  }
  for (const path of ["/checkout", "/pedidos", "/pedidos/3/pagar", "/cuenta", "/admin", "/admin/productos"]) {
    assert.equal(requiresAccount(path), true);
  }
});

test("el visitante solo ve en la tienda el menú y el carrito", () => {
  assert.deepEqual(["/", "/catalogo", "/carrito"].map(isStorefrontRoute), [true, true, true]);
  assert.equal(isStorefrontRoute("/login"), false);
  assert.equal(isStorefrontRoute("/checkout"), false);
});

test("el cliente entra al catálogo al iniciar sesión normalmente", () => {
  assert.equal(loginDestination("customer"), "/catalogo");
  assert.equal(loginDestination("customer", "/cuenta"), "/catalogo");
});

test("el administrador entra al panel vacío aunque exista un destino de compra", () => {
  for (const destination of [undefined, "/checkout", "/cuenta", "/catalogo"]) {
    assert.equal(loginDestination("admin", destination), "/admin");
  }
});

test("el despachador conserva el acceso inicial a su cuenta", () => {
  assert.equal(loginDestination("dispatcher"), "/pedidos");
});

test("el cliente conserva la compra o el pedido al que intentaba acceder", () => {
  for (const destination of ["/catalogo", "/carrito", "/checkout", "/pedidos", "/pedidos/12", "/pedidos/12/pagar"]) {
    assert.equal(loginDestination("customer", destination), destination);
  }
});

test("un destino externo o administrativo no altera el inicio del cliente", () => {
  for (const destination of ["https://otro.example", "//otro.example", "/admin", "/admin/usuarios", "/login", "/pedidos/12/borrar"]) {
    assert.equal(loginDestination("customer", destination), "/catalogo");
  }
});
