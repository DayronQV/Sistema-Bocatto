// Token de acceso (Laravel Sanctum). La API no tiene sesiones ni cookies: el frontend guarda el token que
// entrega el inicio de sesión y lo envía en la cabecera Authorization. Cada dirección (dominio central o
// subdominio de un negocio) tiene su propio almacenamiento, así que un token nunca viaja a otro negocio.
const KEY = "bocatto.token";
const listeners = new Set();
let memoryToken = null;

function storage() {
  try {
    return globalThis.localStorage ?? null;
  } catch {
    return null;
  }
}

export function getToken() {
  return storage()?.getItem(KEY) ?? memoryToken;
}

export function setToken(token) {
  const store = storage();
  if (store) store.setItem(KEY, token);
  else memoryToken = token;
}

export function clearToken() {
  storage()?.removeItem(KEY);
  memoryToken = null;
  listeners.forEach((listener) => listener());
}

// Permite limpiar datos derivados del token (por ejemplo, imágenes protegidas) al cerrar la sesión.
export function onTokenCleared(listener) {
  listeners.add(listener);
}

export function authorizationHeaders() {
  const token = getToken();
  return token ? { Authorization: `Bearer ${token}` } : {};
}
