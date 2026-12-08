import test from "node:test";
import assert from "node:assert/strict";
import {
  addItem,
  clearGuestItems,
  guestCartData,
  readGuestItems,
  removeItem,
  setQuantity,
  writeGuestItems,
} from "../src/services/guestCart.js";

const burger = { id: 1, name: "Hamburguesa", price: "5.50", can_order: true, category: { name: "Comida" }, image_url: "/api/x" };
const drink = { id: 2, name: "Bebida", price: "1.25", can_order: true, category: { name: "Bebidas" } };

test("agregar suma unidades y calcula importes con centavos", () => {
  let { items } = addItem([], burger);
  ({ items } = addItem(items, burger));
  ({ items } = addItem(items, drink));
  const data = guestCartData(items);

  assert.equal(data.item_count, 2);
  assert.equal(data.total_quantity, 3);
  assert.equal(data.items[0].subtotal, "11.00");
  assert.equal(data.subtotal, "12.25");
  assert.equal(data.total, "12.25");
  assert.deepEqual(data.issues, []);
});

test("respeta los límites del carrito del servidor", () => {
  assert.match(addItem([], { ...burger, can_order: false }).error, /ya no está disponible/);

  let items = [{ ...addItem([], burger).items[0], quantity: 99 }];
  assert.match(addItem(items, burger).error, /99 unidades/);

  items = Array.from({ length: 50 }, (_, index) => addItem([], { ...burger, id: index + 10 }).items[0]);
  assert.match(addItem(items, burger).error, /50 productos/);
  assert.equal(setQuantity(items, 10, 500)[0].quantity, 99);
  assert.equal(setQuantity(items, 10, 0)[0].quantity, 1);
});

test("un producto que dejó de estar disponible se marca en el carrito", () => {
  const { items } = addItem([], burger);
  const data = guestCartData([{ ...items[0], available: false }]);
  assert.deepEqual(data.issues, ["Hamburguesa ya no está disponible."]);
});

test("el carrito se guarda por negocio y se puede vaciar", () => {
  const { items } = addItem([], burger);
  writeGuestItems("fast-food", items);

  assert.equal(readGuestItems("fast-food").length, 1);
  assert.equal(readGuestItems("otro-negocio").length, 0);
  assert.equal(removeItem(readGuestItems("fast-food"), 1).length, 0);
  clearGuestItems("fast-food");
  assert.equal(readGuestItems("fast-food").length, 0);
});

test("datos alterados en el almacenamiento se descartan", () => {
  writeGuestItems("mal", [{ product_id: "1; DROP", quantity: 5, name: "x", unit_price: "1" }, { product_id: 3, quantity: 1000, name: "y", unit_price: "1" }]);
  assert.deepEqual(readGuestItems("mal"), []);
});
