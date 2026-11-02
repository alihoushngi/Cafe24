/**
 * Runnable cart + intent contract checks (F01 / R09).
 * Mirrors frontend/src/menu/cartStore.ts semantics.
 */
import assert from "node:assert/strict";

const MAX_QTY = 99;

function addLine(lines, product, quantityDelta, note) {
  const delta = Math.floor(quantityDelta);
  if (delta <= 0 || !product.available) return lines;
  const noteKey = note.trim();
  const idx = lines.findIndex((l) => l.productId === product.id && l.note === noteKey);
  const next = [...lines];
  if (idx >= 0) {
    next[idx] = {
      ...next[idx],
      quantity: Math.min(MAX_QTY, next[idx].quantity + delta),
      unitPrice: product.price_toman,
    };
    return next;
  }
  next.push({
    productId: product.id,
    nameFa: product.name_fa,
    nameEn: product.name_en,
    unitPrice: product.price_toman,
    quantity: Math.min(MAX_QTY, delta),
    note: noteKey,
    available: true,
  });
  return next;
}

function setLineQuantity(lines, productId, note, quantity) {
  const noteKey = note.trim();
  const idx = lines.findIndex((l) => l.productId === productId && l.note === noteKey);
  if (quantity <= 0) return lines.filter((_, i) => i !== idx);
  if (idx < 0) return lines;
  const next = [...lines];
  next[idx] = { ...next[idx], quantity: Math.min(MAX_QTY, Math.max(1, Math.floor(quantity))) };
  return next;
}

function cartTotal(lines) {
  return lines.reduce((s, l) => s + l.unitPrice * l.quantity, 0);
}

function isCartLine(value) {
  if (!value || typeof value !== "object") return false;
  return (
    typeof value.productId === "number" &&
    value.productId > 0 &&
    typeof value.quantity === "number" &&
    value.quantity >= 1 &&
    value.quantity <= 99
  );
}

const latte = {
  id: 1,
  name_fa: "لاته",
  name_en: "Latte",
  price_toman: 180000,
  available: true,
};

let cart = [];
cart = addLine(cart, latte, 1, "");
cart = addLine(cart, latte, 1, "");
assert.equal(cart.length, 1);
assert.equal(cart[0].quantity, 2);
assert.equal(cartTotal(cart), 360000);

cart = setLineQuantity(cart, 1, "", 2);
assert.equal(cart[0].quantity, 2);
assert.equal(cartTotal(cart), 360000);

cart = addLine(cart, latte, 1, "کم‌شیرین");
assert.equal(cart.length, 2);
assert.equal(cart[1].quantity, 1);
assert.equal(cart[1].note, "کم‌شیرین");

cart = addLine(cart, latte, 200, "");
assert.equal(cart[0].quantity, 99);

assert.equal(isCartLine({ productId: 1, quantity: 1 }), true);
assert.equal(isCartLine({ productId: "x", quantity: 1 }), false);
assert.equal(isCartLine({ productId: 1, quantity: 0 }), false);
assert.equal(isCartLine(null), false);

console.log("check-cart: ALL PASSED");
