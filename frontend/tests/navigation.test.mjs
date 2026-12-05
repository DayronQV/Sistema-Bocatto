import test from "node:test";
import assert from "node:assert/strict";
import { loginDestination, requiresAccount } from "../src/services/navigation.js";

test("solo login y registro se pueden abrir sin una cuenta", () => {
  for (const path of ["/", "/catalogo", "/carrito", "/checkout", "/pedidos", "/cuenta", "/admin"]) {
    assert.equal(requiresAccount(path), true);
  }
  assert.equal(requiresAccount("/login"), false);
  assert.equal(requiresAccount("/registro"), false);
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
  assert.equal(loginDestination("dispatcher"), "/cuenta");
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
