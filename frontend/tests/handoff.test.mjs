import test from "node:test";
import assert from "node:assert/strict";
import { businessUrl, centralUrl, isCentralHost, leaveToCentralLogin, takeHandoffCode } from "../src/services/handoff.js";

const CODE = "a".repeat(48);

test("la dirección del negocio conserva protocolo y puerto", () => {
  const url = (href, domain = "localhost") =>
    businessUrl(new URL(href), domain, "fast-food", "/admin");
  assert.equal(url("http://localhost:5173/login"), "http://fast-food.localhost:5173/admin");
  assert.equal(
    url("https://techorders.example.com/login", "techorders.example.com"),
    "https://fast-food.techorders.example.com/admin",
  );
});

test("el código se lee una vez y se quita de la dirección", () => {
  let replaced;
  const history = { state: null, replaceState: (state, title, url) => (replaced = url) };
  const location = { href: `http://fast-food.localhost:5173/admin?acceso=${CODE}&x=1#a` };

  assert.equal(takeHandoffCode(location, history), CODE);
  assert.equal(replaced, "/admin?x=1#a");
});

test("sin código, o con uno malformado, no se hace nada", () => {
  let calls = 0;
  const history = { state: null, replaceState: () => calls++ };

  assert.equal(takeHandoffCode({ href: "http://x.localhost/admin" }, history), null);
  assert.equal(calls, 0);
  assert.equal(takeHandoffCode({ href: "http://x.localhost/admin?acceso=corto" }, history), null);
  assert.equal(calls, 1, "igualmente se limpia la dirección");
});

test("centralUrl lleva al acceso de negocios del dominio central, conservando protocolo y puerto", () => {
  assert.equal(centralUrl({ protocol: "http:", port: "5173" }, "localhost"), "http://localhost:5173/");
  assert.equal(centralUrl({ protocol: "https:", port: "" }, "bocatto.app"), "https://bocatto.app/");
});

test("el personal que cierra sesión en el negocio vuelve al login central", () => {
  let target = null;
  const location = { protocol: "http:", port: "5173", hostname: "fast-food.localhost", replace: (url) => (target = url) };

  for (const role of ["admin", "dispatcher", "delivery"]) {
    target = null;
    assert.equal(leaveToCentralLogin(role, { location, domain: "localhost" }), true);
    assert.equal(target, "http://localhost:5173/login");
  }
});

test("el cliente se queda en el login de la tienda y en el dominio central no hay redirección", () => {
  let calls = 0;
  const store = { protocol: "http:", port: "5173", hostname: "fast-food.localhost", replace: () => calls++ };
  const central = { protocol: "http:", port: "5173", hostname: "localhost", replace: () => calls++ };

  assert.equal(leaveToCentralLogin("customer", { location: store, domain: "localhost" }), false);
  assert.equal(leaveToCentralLogin("admin", { location: central, domain: "localhost" }), false);
  assert.equal(calls, 0);
  assert.equal(isCentralHost(central, "localhost"), true);
  assert.equal(isCentralHost(store, "localhost"), false);
});
