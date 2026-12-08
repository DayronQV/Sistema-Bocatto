import test from "node:test";
import assert from "node:assert/strict";

let moduleId = 0;
async function fresh(t, handler) {
  t.mock.method(globalThis, "fetch", handler);
  const originalWindow = globalThis.window;
  globalThis.window = new EventTarget();
  t.after(() => {
    globalThis.window = originalWindow;
  });
  const session = await import("../src/services/session.js");
  session.clearToken();
  t.after(() => session.clearToken());
  const { api, prefetch } = await import(
    "../src/services/api.js?test=" + moduleId++
  );
  return { api, prefetch, session };
}
function json(data, status = 200) {
  return new Response(JSON.stringify(data), {
    status,
    headers: { "Content-Type": "application/json" },
  });
}

test("sin token no se envía Authorization y no hay cookies ni CSRF", async (t) => {
  const calls = [];
  const { api } = await fresh(t, async (url, options) => {
    calls.push({ url, options });
    return json({ data: { ok: true } });
  });
  await api("/catalog/products");
  await api("/cart/items", { method: "POST", data: { quantity: 1 } });
  assert.equal(calls.length, 2, "las escrituras ya no consultan /auth/csrf");
  for (const call of calls) {
    assert.equal(call.options.headers.Authorization, undefined);
    assert.equal(call.options.headers["X-CSRF-TOKEN"], undefined);
    assert.equal(call.options.credentials, "omit");
  }
});

test("el inicio de sesión guarda el token y las siguientes solicitudes lo envían", async (t) => {
  const sent = [];
  const { api, session } = await fresh(t, async (url, options) => {
    sent.push(options.headers.Authorization);
    return url.endsWith("/auth/login")
      ? json({ data: { id: 1 }, meta: { token: "1|abc", token_type: "Bearer" } })
      : json({ data: { ok: true } });
  });
  assert.deepEqual(await api("/auth/login", { method: "POST", data: {} }), { id: 1 });
  assert.equal(session.getToken(), "1|abc");
  await api("/auth/me");
  await api("/cart/items", { method: "POST", data: {} });
  assert.deepEqual(sent, [undefined, "Bearer 1|abc", "Bearer 1|abc"]);
});

test("un inicio de sesión fallido no guarda ningún token", async (t) => {
  const { api, session } = await fresh(t, async () =>
    json({ message: "Credenciales inválidas" }, 422),
  );
  await assert.rejects(
    api("/auth/login", { method: "POST", data: {} }),
    (error) => error.status === 422,
  );
  assert.equal(session.getToken(), null);
});

test("cerrar sesión descarta el token", async (t) => {
  const { api, session } = await fresh(t, async () => json({ data: {} }));
  session.setToken("1|abc");
  await api("/auth/logout", { method: "POST" });
  assert.equal(session.getToken(), null);

  session.setToken("2|def");
  await api("/platform/logout", { method: "POST" });
  assert.equal(session.getToken(), null);
});

test("un 401 descarta el token y avisa del acceso vencido una sola vez por solicitud", async (t) => {
  let expired = 0;
  const { api, session } = await fresh(t, async () => json({}, 401));
  session.setToken("1|abc");
  window.addEventListener("auth:expired", () => expired++);
  await assert.rejects(api("/private"), (error) => error.status === 401);
  assert.equal(session.getToken(), null);
  assert.equal(expired, 1);
});

test("un 401 de una consulta silenciosa no avisa pero limpia el token", async (t) => {
  let expired = 0;
  const { api, session } = await fresh(t, async () => json({}, 401));
  session.setToken("1|abc");
  window.addEventListener("auth:expired", () => expired++);
  await assert.rejects(api("/auth/me", { notifyUnauthorized: false }));
  assert.equal(session.getToken(), null);
  assert.equal(expired, 0);
});

test("los archivos se envían como FormData sin forzar el tipo de contenido", async (t) => {
  let headers;
  const { api } = await fresh(t, async (url, options) => {
    headers = options.headers;
    return json({ data: {} });
  });
  await api("/platform/businesses", { method: "POST", data: new FormData() });
  assert.equal(headers["Content-Type"], undefined);
});

test("una respuesta pedida por adelantado se usa una vez y las escrituras la descartan", async (t) => {
  let calls = 0;
  const { api, prefetch, session } = await fresh(t, async () => {
    calls++;
    return json({ data: { n: calls } });
  });
  session.setToken("1|abc");
  prefetch("/admin/categories");
  assert.deepEqual(await api("/admin/categories"), { n: 1 });
  assert.equal(calls, 1, "el clic reutiliza la solicitud ya hecha");
  assert.deepEqual(await api("/admin/categories"), { n: 2 }, "solo se usa una vez");

  prefetch("/admin/categories");
  await api("/admin/categories", { method: "POST", data: { name: "x" } });
  assert.deepEqual(await api("/admin/categories"), { n: 5 }, "una escritura la invalida");
});

test("sin sesión no se pide nada por adelantado", async (t) => {
  let calls = 0;
  const { prefetch } = await fresh(t, async () => {
    calls++;
    return json({});
  });
  prefetch("/admin/categories");
  assert.equal(calls, 0);
});
