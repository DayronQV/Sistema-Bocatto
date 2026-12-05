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

let csrfToken = null,
  csrfRequest = null,
  csrfGeneration = 0;

function clearCsrf() {
  csrfToken = null;
  csrfRequest = null;
  csrfGeneration++;
}

// Reutiliza el token de la sesión y comparte su carga entre escrituras simultáneas.
async function getCsrf() {
  if (csrfToken) return csrfToken;
  if (!csrfRequest) {
    const generation = csrfGeneration;
    const pending = api("/auth/csrf", { notifyUnauthorized: false })
      .then((data) => {
        if (generation === csrfGeneration) csrfToken = data.csrf_token;
        return data.csrf_token;
      })
      .finally(() => {
        if (csrfRequest === pending) csrfRequest = null;
      });
    csrfRequest = pending;
  }
  return csrfRequest;
}

// La sesión viaja en una cookie HttpOnly; las escrituras incluyen el token CSRF.
export async function api(
  path,
  {
    method = "GET",
    data,
    signal,
    notifyUnauthorized = true,
    raw = false,
    csrfRetried = false,
  } = {},
) {
  const headers = { Accept: "application/json" };

  if (!["GET", "HEAD"].includes(method)) {
    headers["X-CSRF-TOKEN"] = await getCsrf();
    if (signal?.aborted)
      throw new DOMException("Solicitud cancelada", "AbortError");
    if (!(data instanceof FormData))
      headers["Content-Type"] = "application/json";
  }

  const response = await fetch(`${apiBaseUrl}${path}`, {
    method,
    credentials: "same-origin",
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

  if (
    method !== "GET" &&
    /^\/auth\/(login|register|logout|password|profile)$/.test(path)
  )
    clearCsrf();
  if (response.status === 401 || response.status === 419) clearCsrf();
  // Un 419 se rechaza antes del controlador: se puede renovar el token y reintentar una vez.
  if (
    response.status === 419 &&
    !["GET", "HEAD"].includes(method) &&
    !csrfRetried
  )
    return api(path, {
      method,
      data,
      signal,
      notifyUnauthorized,
      raw,
      csrfRetried: true,
    });

  if (!response.ok) {
    const message =
      response.status === 419
        ? "La sesión de seguridad venció. Intenta nuevamente."
        : body.message ||
          "No pudimos completar la solicitud. Intenta nuevamente.";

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

export async function getWorkers(page = 1, signal) {
  const response = await fetch(`${apiBaseUrl}/workers?page=${page}`, {
    headers: { Accept: "application/json" },
    credentials: "same-origin",
    signal,
  });
  const body = await response.json();

  if (!response.ok) {
    if (response.status === 401)
      window.dispatchEvent(new Event("auth:expired"));
    throw new ApiError(
      body.message || "No pudimos cargar los trabajadores.",
      response.status,
    );
  }

  return body;
}

export async function getPlatformStatus(signal) {
  const response = await fetch(`${apiBaseUrl}/status`, {
    headers: { Accept: "application/json" },
    signal,
  });

  if (!response.ok) {
    throw new Error("No se pudo consultar el estado de la plataforma.");
  }

  const { data } = await response.json();

  if (data?.status !== "ok" || typeof data.message !== "string") {
    throw new Error("La respuesta de la plataforma no es válida.");
  }

  return data;
}
