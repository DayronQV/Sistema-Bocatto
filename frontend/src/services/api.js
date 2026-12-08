import { authorizationHeaders, clearToken, setToken } from "./session.js";

const apiBaseUrl = (import.meta.env?.VITE_API_BASE_URL || "/api").replace(
  /\/$/,
  "",
);

export class ApiError extends Error {
  constructor(message, status, errors = {}) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.errors = errors;
  }
}

// Respuestas pedidas por adelantado (al pasar el cursor o enfocar un enlace del menú). Viven pocos
// segundos, se consumen una sola vez y cualquier escritura las descarta para no mostrar datos viejos.
const PREFETCH_TTL = 8000;
const prefetched = new Map();

export function prefetch(path) {
  const token = authorizationHeaders().Authorization;
  const current = prefetched.get(path);
  if (!token || (current && Date.now() - current.at < PREFETCH_TTL)) return;
  const request = fetch(`${apiBaseUrl}${path}`, {
    credentials: "omit",
    headers: { Accept: "application/json", Authorization: token },
  }).then(async (response) => ({
    ok: response.ok,
    status: response.status,
    body: await response.json().catch(() => ({})),
  }));
  request.catch(() => prefetched.delete(path));
  prefetched.set(path, { at: Date.now(), request });
}

// Se mira sin quitarla: si la pantalla cancela la lectura (p. ej. React StrictMode en desarrollo),
// la siguiente intención todavía la encuentra. Se descarta al usarse.
function peekPrefetched(path) {
  const entry = prefetched.get(path);
  return entry && Date.now() - entry.at < PREFETCH_TTL ? entry : null;
}

// La API es sin estado: cada solicitud envía el token Bearer (Sanctum); no hay cookies ni token CSRF.
export async function api(
  path,
  { method = "GET", data, signal, notifyUnauthorized = true, raw = false } = {},
) {
  if (method !== "GET") prefetched.clear();
  const early = method === "GET" ? peekPrefetched(path) : null;
  if (early) {
    const result = await early.request.catch(() => null);
    if (signal?.aborted) throw new DOMException("Aborted", "AbortError");
    if (prefetched.get(path) === early) prefetched.delete(path);
    // Solo se aprovecha una respuesta correcta; si falló, se repite la solicitud normal.
    if (result?.ok) return raw ? result.body : (result.body.data ?? result.body);
  }

  const headers = { Accept: "application/json", ...authorizationHeaders() };

  if (data !== undefined && !(data instanceof FormData))
    headers["Content-Type"] = "application/json";

  const response = await fetch(`${apiBaseUrl}${path}`, {
    method,
    credentials: "omit",
    headers,
    body:
      data === undefined
        ? undefined
        : data instanceof FormData
          ? data
          : JSON.stringify(data),
    signal,
  });
  const body =
    response.status === 204 ? {} : await response.json().catch(() => ({}));

  // El inicio de sesión y el registro entregan el token; el cierre de sesión lo descarta.
  if (response.ok && typeof body.meta?.token === "string") setToken(body.meta.token);
  if (response.ok && method === "POST" && /^\/(auth|platform)\/logout$/.test(path))
    clearToken();
  if (response.status === 401) {
    clearToken();
    prefetched.clear();
  }

  if (!response.ok) {
    const message =
      body.message || "No pudimos completar la solicitud. Intenta nuevamente.";

    if (
      response.status === 401 &&
      path !== "/auth/login" &&
      notifyUnauthorized
    ) {
      window.dispatchEvent(new Event("auth:expired"));
    }

    throw new ApiError(message, response.status, body.errors);
  }

  return raw ? body : (body.data ?? body);
}

export async function getUsers(page = 1, signal) {
  const response = await fetch(`${apiBaseUrl}/users?page=${page}`, {
    headers: { Accept: "application/json", ...authorizationHeaders() },
    credentials: "omit",
    signal,
  });
  const body = await response.json();

  if (!response.ok) {
    if (response.status === 401) {
      clearToken();
      window.dispatchEvent(new Event("auth:expired"));
    }
    throw new ApiError(
      body.message || "No pudimos cargar los usuarios.",
      response.status,
    );
  }

  return body;
}

// Descarga un archivo protegido (p. ej. el comprobante en PDF): la petición lleva el token y el navegador
// guarda el resultado con el nombre que indica el servidor.
export async function downloadFile(path, fallbackName = "archivo") {
  const response = await fetch(`${apiBaseUrl}${path}`, {
    credentials: "omit",
    headers: { Accept: "application/pdf", ...authorizationHeaders() },
  });

  if (!response.ok) {
    if (response.status === 401) {
      clearToken();
      window.dispatchEvent(new Event("auth:expired"));
    }
    const body = await response.json().catch(() => ({}));
    throw new ApiError(
      body.message || "No pudimos descargar el comprobante. Intenta nuevamente.",
      response.status,
    );
  }

  const named = /filename="?([^";]+)"?/i.exec(response.headers.get("Content-Disposition") || "");
  const url = URL.createObjectURL(await response.blob());
  const link = document.createElement("a");
  link.href = url;
  link.download = named?.[1] || fallbackName;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 10000);
}
