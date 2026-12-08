import { useCallback, useEffect, useRef, useState } from "react";
import { api } from "./api";
import { clearGuestItems, readGuestItems, writeGuestItems } from "./guestCart";

// Al iniciar sesión, lo que el visitante eligió sin cuenta pasa al carrito real. El servidor valida cada
// producto (disponibilidad, límites); los que no se puedan agregar se avisan y el resto se conserva.
async function mergeGuestCart(slug, data) {
  const pending = readGuestItems(slug);
  if (!pending.length) return { data, failed: [] };
  // Se vacía antes de enviar para que dos ejecuciones seguidas (StrictMode) no dupliquen unidades.
  clearGuestItems(slug);
  let current = data;
  const failed = [];
  for (const [index, item] of pending.entries()) {
    try {
      current = await api("/cart/items", {
        method: "POST",
        data: { product_id: item.product_id, quantity: item.quantity, revision: current.revision },
      });
    } catch (err) {
      if (err.status === 422 || err.status === 404) {
        failed.push(item.name);
        continue;
      }
      // Fallo inesperado (red, servidor): lo que falta por pasar se conserva para el próximo intento.
      writeGuestItems(slug, pending.slice(index));
      throw err;
    }
  }
  return { data: current, failed };
}

// El servidor conserva la selección; React solo muestra sus cantidades e importes.
export default function useShoppingCart(tenant, user, ready) {
  const [state, setState] = useState({ owner: "", data: null });
  const [loading, setLoading] = useState(false),
    [busy, setBusy] = useState(false),
    [error, setError] = useState(""),
    [open, setOpen] = useState(false);
  const owner = tenant && user ? `${tenant.slug}:${user.id}` : "";
  const ownerRef = useRef(owner),
    busyRef = useRef(false);
  ownerRef.current = owner;
  const allowed = !!tenant && user?.role === "customer";
  const receive = useCallback((data, key) => {
    if (ownerRef.current === key) setState({ owner: key, data });
  }, []);
  const refresh = useCallback(async () => {
    if (!allowed || !ready) return null;
    const data = await api("/cart");
    receive(data, owner);
    return data;
  }, [allowed, ready, owner, receive]);
  useEffect(() => {
    if (!allowed || !ready) {
      setLoading(false);
      setError("");
      setOpen(false);
      return;
    }
    const controller = new AbortController();
    setLoading(true);
    setError("");
    api("/cart", { signal: controller.signal })
      .then(async (data) => {
        const merged = await mergeGuestCart(tenant.slug, data);
        receive(merged.data, owner);
        if (merged.failed.length)
          setError(
            `Estos productos ya no estaban disponibles y no se agregaron: ${merged.failed.join(", ")}.`,
          );
      })
      .catch((err) => {
        if (err.name !== "AbortError")
          setError("No pudimos cargar tu carrito. Intenta nuevamente.");
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [allowed, ready, owner, receive, tenant?.slug]);
  const data = state.owner === owner ? state.data : null;
  async function mutate(path, method, payload) {
    if (busyRef.current)
      throw new Error("Espera a que termine el cambio anterior.");
    busyRef.current = true;
    setBusy(true);
    setError("");
    const key = owner;
    try {
      const result = await api(path, { method, data: payload });
      receive(result, key);
      return result;
    } catch (err) {
      if (ownerRef.current === key) {
        setError(
          err.status === 422
            ? Object.values(err.errors || {}).flat()[0] || err.message
            : err.message,
        );
        if (err.status === 409) await refresh().catch(() => {});
      }
      throw err;
    } finally {
      busyRef.current = false;
      setBusy(false);
    }
  }
  return {
    data,
    loading: loading || (allowed && ready && !data),
    busy,
    error,
    open,
    allowed,
    clearError: () => setError(""),
    openDrawer: () => setOpen(true),
    closeDrawer: () => setOpen(false),
    refresh,
    add: async (productId) => {
      if (!data) throw new Error("El carrito todavía se está preparando.");
      return mutate("/cart/items", "POST", {
        product_id: productId,
        quantity: 1,
        revision: data.revision,
      });
    },
    quantity: (productId, quantity) =>
      mutate(`/cart/items/${productId}`, "PATCH", {
        quantity,
        revision: data.revision,
      }),
    remove: (productId) =>
      mutate(`/cart/items/${productId}`, "DELETE", { revision: data.revision }),
    reopen: () => mutate("/cart/reopen", "POST", {}),
  };
}
