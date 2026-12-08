// Carrito del visitante sin cuenta: vive en este navegador (por negocio) hasta que inicia sesión, momento en
// que el servidor valida precios y disponibilidad al pasarlo a su carrito real. Aquí solo se muestra.
export const MAX_PRODUCTS = 50;
export const MAX_UNITS = 99;

const storageKey = (slug) => `bocatto.guest-cart.${slug}`;
const memory = new Map();

function storage() {
  try {
    return globalThis.localStorage ?? null;
  } catch {
    return null;
  }
}

const cents = (value) => {
  const [whole, decimal = ""] = String(value).split(".");
  return Number(whole) * 100 + Number(decimal.padEnd(2, "0").slice(0, 2));
};
const money = (value) =>
  `${Math.trunc(value / 100)}.${String(value % 100).padStart(2, "0")}`;

function valid(item) {
  return (
    item &&
    Number.isInteger(item.product_id) &&
    Number.isInteger(item.quantity) &&
    item.quantity >= 1 &&
    item.quantity <= MAX_UNITS &&
    typeof item.name === "string" &&
    /^\d+(\.\d+)?$/.test(String(item.unit_price))
  );
}

export function readGuestItems(slug) {
  let raw = memory.get(slug) ?? null;
  try {
    raw = storage()?.getItem(storageKey(slug)) ?? raw;
  } catch {
    /* sin almacenamiento: se usa la memoria */
  }
  try {
    const items = JSON.parse(raw || "[]");
    return Array.isArray(items) ? items.filter(valid).slice(0, MAX_PRODUCTS) : [];
  } catch {
    return [];
  }
}

export function writeGuestItems(slug, items) {
  const raw = JSON.stringify(items);
  memory.set(slug, raw);
  try {
    storage()?.setItem(storageKey(slug), raw);
  } catch {
    /* sin almacenamiento: se usa la memoria */
  }
}

export function clearGuestItems(slug) {
  memory.delete(slug);
  try {
    storage()?.removeItem(storageKey(slug));
  } catch {
    /* nada que limpiar */
  }
}

export const guestStorageKey = storageKey;

// Lo mínimo del producto que necesita el carrito para mostrarse.
export function snapshot(product, quantity = 1) {
  return {
    product_id: product.id,
    name: product.name,
    description: product.description ?? null,
    category: product.category?.name ?? "",
    unit_price: String(product.price),
    quantity,
    available: !!product.can_order,
    image_url: product.image_url ?? null,
  };
}

// Mismo formato que devuelve el carrito del servidor, para reutilizar las mismas pantallas.
export function guestCartData(items) {
  let total = 0;
  let quantity = 0;
  const issues = [];
  const rows = items.map((item) => {
    const subtotal = cents(item.unit_price) * item.quantity;
    total += subtotal;
    quantity += item.quantity;
    if (!item.available) issues.push(`${item.name} ya no está disponible.`);
    return { ...item, subtotal: money(subtotal) };
  });

  return {
    id: null,
    revision: 0,
    items: rows,
    item_count: rows.length,
    total_quantity: quantity,
    subtotal: money(total),
    delivery_fee: "0.00",
    total: money(total),
    currency: "USD",
    issues,
    pending_order: null,
  };
}

// Reglas del carrito del servidor, aplicadas al del visitante.
export function addItem(items, product) {
  const found = items.find((item) => item.product_id === product.id);
  if (!product.can_order) return { items, error: "El producto ya no está disponible." };
  if (found) {
    if (found.quantity >= MAX_UNITS)
      return { items, error: "Puedes elegir hasta 99 unidades por producto." };
    return {
      items: items.map((item) =>
        item === found ? { ...snapshot(product, found.quantity + 1) } : item,
      ),
    };
  }
  if (items.length >= MAX_PRODUCTS)
    return { items, error: "El carrito admite hasta 50 productos diferentes." };
  return { items: [...items, snapshot(product)] };
}

export const setQuantity = (items, productId, quantity) =>
  items.map((item) =>
    item.product_id === productId
      ? { ...item, quantity: Math.min(MAX_UNITS, Math.max(1, quantity)) }
      : item,
  );

export const removeItem = (items, productId) =>
  items.filter((item) => item.product_id !== productId);
