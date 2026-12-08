import { authorizationHeaders, onTokenCleared } from "./session.js";

// Una etiqueta <img> no puede enviar la cabecera Authorization: las imágenes protegidas de la API se
// descargan con el token y se muestran mediante una URL local (blob), guardada para no repetir la descarga.
const cache = new Map();

export function isProtectedImage(src) {
  return typeof src === "string" && src.startsWith("/api/");
}

export function loadProtectedImage(src) {
  if (!cache.has(src)) {
    const pending = fetch(src, { headers: authorizationHeaders() })
      .then(async (response) => {
        if (!response.ok) throw new Error(`Imagen no disponible (${response.status})`);
        return URL.createObjectURL(await response.blob());
      })
      .catch((error) => {
        cache.delete(src);
        throw error;
      });
    cache.set(src, pending);
  }
  return cache.get(src);
}

onTokenCleared(() => {
  cache.forEach((pending) => pending.then((url) => URL.revokeObjectURL(url)).catch(() => {}));
  cache.clear();
});
