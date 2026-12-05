import { useCallback, useEffect, useRef, useState } from "react";
import { api } from "./api";

// El servidor conserva la selección; React solo muestra sus cantidades e importes.
export default function useShoppingCart(tenant, user, ready) {
  const [state, setState] = useState({ owner: "", data: null });
  const [loading, setLoading] = useState(false),
    [busy, setBusy] = useState(false),
    [error, setError] = useState(""),
    [open, setOpen] = useState(false);
  const owner = tenant ? `${tenant.slug}:${user?.id || "guest"}` : "";
  const ownerRef = useRef(owner),
    busyRef = useRef(false);
  ownerRef.current = owner;
  const allowed = !!tenant && (!user || user.role === "customer");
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
      return;
    }
    const controller = new AbortController();
    setLoading(true);
    setError("");
    api("/cart", { signal: controller.signal })
      .then((data) => receive(data, owner))
      .catch((err) => {
        if (err.name !== "AbortError")
          setError("No pudimos cargar tu carrito. Intenta nuevamente.");
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [allowed, ready, owner, receive]);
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
      const result = await mutate("/cart/items", "POST", {
        product_id: productId,
        quantity: 1,
        revision: data.revision,
      });
      setOpen(true);
      return result;
    },
    quantity: (productId, quantity) =>
      mutate(`/cart/items/${productId}`, "PATCH", {
        quantity,
        revision: data.revision,
      }),
    remove: (productId) =>
      mutate(`/cart/items/${productId}`, "DELETE", { revision: data.revision }),
    resolve: (choice) =>
      mutate("/cart/resolve", "POST", {
        choice,
        account_revision: data.conflict.account.revision,
        guest_revision: data.conflict.guest.revision,
      }),
    reopen: () => mutate("/cart/reopen", "POST", {}),
  };
}
