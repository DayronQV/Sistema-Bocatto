import { useCallback, useEffect, useMemo, useState } from "react";
import {
  addItem,
  guestCartData,
  guestStorageKey,
  readGuestItems,
  removeItem,
  setQuantity,
  writeGuestItems,
} from "./guestCart";

// Carrito del visitante: misma forma que useShoppingCart, pero guardado en el navegador (ver guestCart.js).
export default function useGuestCart(tenant, enabled) {
  const slug = enabled ? tenant?.slug : null;
  const [items, setItems] = useState(() => (slug ? readGuestItems(slug) : []));
  const [open, setOpen] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    setItems(slug ? readGuestItems(slug) : []);
    setError("");
    setOpen(false);
  }, [slug]);

  // Otra pestaña del mismo negocio cambió el carrito.
  useEffect(() => {
    if (!slug) return undefined;
    const sync = (event) => {
      if (event.key === guestStorageKey(slug)) setItems(readGuestItems(slug));
    };
    window.addEventListener("storage", sync);
    return () => window.removeEventListener("storage", sync);
  }, [slug]);

  const commit = useCallback(
    (next) => {
      writeGuestItems(slug, next);
      setItems(next);
    },
    [slug],
  );
  const data = useMemo(() => guestCartData(items), [items]);

  return {
    guest: true,
    data,
    loading: false,
    busy: false,
    error,
    open,
    allowed: !!slug,
    clearError: () => setError(""),
    openDrawer: () => setOpen(true),
    closeDrawer: () => setOpen(false),
    refresh: async () => data,
    reopen: async () => data,
    add: async (productId, product) => {
      const result = addItem(readGuestItems(slug), product ?? { id: productId, can_order: false });
      setError(result.error || "");
      if (!result.error) commit(result.items);
      return guestCartData(result.items);
    },
    quantity: async (productId, quantity) => {
      setError("");
      commit(setQuantity(readGuestItems(slug), productId, quantity));
    },
    remove: async (productId) => {
      setError("");
      commit(removeItem(readGuestItems(slug), productId));
    },
  };
}
