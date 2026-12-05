import test from "node:test";
import assert from "node:assert/strict";

let moduleId = 0;
async function freshApi(t, handler) {
  t.mock.method(globalThis, "fetch", handler);
  const originalWindow = globalThis.window;
  globalThis.window = new EventTarget();
  t.after(() => {
    globalThis.window = originalWindow;
  });
  return import("../src/services/api.js?test=" + moduleId++);
}
function json(data, status = 200) {
  return new Response(JSON.stringify(data), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

test("varias escrituras reutilizan el token y los GET no lo solicitan", async (t) => {
  const calls = [];
  const { api } = await freshApi(t, async (url, options) => {
    calls.push({ url, options });
    return json({
      data: url.endsWith("/auth/csrf")
        ? { csrf_token: "session-one" }
        : { ok: true },
    });
  });
  await api("/catalog/products");
  await api("/cart/items", { method: "POST", data: { quantity: 1 } });
  await api("/cart/items/1", { method: "PATCH", data: { quantity: 2 } });
  assert.equal(calls.filter((c) => c.url.endsWith("/auth/csrf")).length, 1);
  for (const call of calls.filter((c) => c.options.method !== "GET")) {
    assert.equal(call.options.headers["X-CSRF-TOKEN"], "session-one");
    assert.equal(call.options.credentials, "same-origin");
  }
});

test("escrituras simultáneas comparten una consulta CSRF", async (t) => {
  let csrfCalls = 0;
  let release;
  const gate = new Promise((resolve) => {
    release = resolve;
  });
  const { api } = await freshApi(t, async (url) => {
    if (url.endsWith("/auth/csrf")) {
      csrfCalls++;
      await gate;
      return json({ data: { csrf_token: "shared" } });
    }
    return json({ data: { ok: true } });
  });
  const first = api("/one", { method: "POST", data: {} });
  const second = api("/two", { method: "POST", data: {} });
  release();
  await Promise.all([first, second]);
  assert.equal(csrfCalls, 1);
});

test("login y logout invalidan el token aunque una autenticación falle", async (t) => {
  let tokenNumber = 0;
  const sent = [];
  const { api } = await freshApi(t, async (url, options) => {
    if (url.endsWith("/auth/csrf"))
      return json({ data: { csrf_token: "token-" + ++tokenNumber } });
    sent.push(options.headers["X-CSRF-TOKEN"]);
    return url.endsWith("/auth/login")
      ? json({ message: "Credenciales inválidas" }, 422)
      : json({ data: {} });
  });
  await api("/auth/login", { method: "POST", data: {} }).catch((err) =>
    assert.equal(err.status, 422),
  );
  await api("/cart/items", { method: "POST", data: {} });
  await api("/auth/logout", { method: "POST", data: {} });
  await api("/cart/items", { method: "POST", data: {} });
  assert.deepEqual(sent, ["token-1", "token-2", "token-2", "token-3"]);
});

test("guardar el perfil renueva el token antes de la siguiente escritura", async (t) => {
  let tokenNumber = 0;
  const sent = [];
  const { api } = await freshApi(t, async (url, options) => {
    if (url.endsWith("/auth/csrf"))
      return json({ data: { csrf_token: "profile-token-" + ++tokenNumber } });
    sent.push(options.headers["X-CSRF-TOKEN"]);
    return json({ data: { name: "Ana" } });
  });
  await api("/auth/profile", { method: "PATCH", data: { name: "Ana" } });
  await api("/cart/items", { method: "POST", data: {} });
  assert.deepEqual(sent, ["profile-token-1", "profile-token-2"]);
});

test("un 419 renueva el token y repite solo la solicitud rechazada antes del controlador", async (t) => {
  let csrfCalls = 0,
    writes = 0;
  const tokens = [];
  const { api } = await freshApi(t, async (url, options) => {
    if (url.endsWith("/auth/csrf"))
      return json({ data: { csrf_token: "csrf-" + ++csrfCalls } });
    writes++;
    tokens.push(options.headers["X-CSRF-TOKEN"]);
    return writes === 1
      ? json({ message: "CSRF vencido" }, 419)
      : json({ data: { id: 7 } });
  });
  assert.deepEqual(
    await api("/orders/7/payments", {
      method: "POST",
      data: { request_key: "same-key" },
    }),
    { id: 7 },
  );
  assert.deepEqual(tokens, ["csrf-1", "csrf-2"]);
  assert.equal(writes, 2);
});

test("un 419 persistente no provoca un bucle", async (t) => {
  let writes = 0;
  const { api } = await freshApi(t, async (url) => {
    if (url.endsWith("/auth/csrf"))
      return json({ data: { csrf_token: "token" } });
    writes++;
    return json({ message: "CSRF vencido" }, 419);
  });
  await assert.rejects(
    api("/cart/items", { method: "POST", data: {} }),
    (error) => error.status === 419,
  );
  assert.equal(writes, 2);
});

test("un fallo al consultar CSRF se puede reintentar y no envía la escritura", async (t) => {
  let csrfCalls = 0,
    writes = 0;
  const { api } = await freshApi(t, async (url) => {
    if (url.endsWith("/auth/csrf")) {
      csrfCalls++;
      if (csrfCalls === 1) throw new TypeError("Sin conexión");
      return json({ data: { csrf_token: "valid" } });
    }
    writes++;
    return json({ data: {} });
  });
  await assert.rejects(api("/cart/items", { method: "POST", data: {} }));
  assert.equal(writes, 0);
  await api("/cart/items", { method: "POST", data: {} });
  assert.equal(writes, 1);
});

test("una sesión revocada limpia el token y avisa del acceso vencido", async (t) => {
  let csrfCalls = 0,
    writes = 0,
    expired = 0;
  const { api } = await freshApi(t, async (url) => {
    if (url.endsWith("/auth/csrf"))
      return json({ data: { csrf_token: "token-" + ++csrfCalls } });
    return ++writes === 1 ? json({}, 401) : json({ data: {} });
  });
  window.addEventListener("auth:expired", () => expired++);
  await assert.rejects(
    api("/private", { method: "POST", data: {} }),
    (error) => error.status === 401,
  );
  await api("/next", { method: "POST", data: {} });
  assert.equal(csrfCalls, 2);
  assert.equal(expired, 1);
});
