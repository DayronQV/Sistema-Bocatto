const apiBaseUrl = (import.meta.env.VITE_API_BASE_URL || "/api").replace(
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

// La sesión viaja en una cookie HttpOnly; las escrituras incluyen el token CSRF.
export async function api(
  path,
  { method = "GET", data, signal, notifyUnauthorized = true, raw = false } = {},
) {
  const headers = { Accept: "application/json" };

  if (!["GET", "HEAD"].includes(method)) {
    const csrf = await api("/auth/csrf", { signal });
    headers["X-CSRF-TOKEN"] = csrf.csrf_token;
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
