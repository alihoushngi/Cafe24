import type { PublicProduct } from "@/types/catalog";

export type CartLine = {
  productId: number;
  nameFa: string;
  nameEn: string | null;
  unitPrice: number;
  quantity: number;
  note: string;
  available: boolean;
  imageUrl?: string | undefined;
  quantityLimit?: number;
  /** Server-reported price conflict awaiting confirm */
  priceConflict?: { expected: number; current: number } | null;
  unavailableReason?: "missing" | "unavailable" | null;
};

export type CartPersistResult = { ok: true } | { ok: false; reason: "quota" | "blocked" | "unknown" };

const KEY = "cafe24.cart.v1";
const MAX_QTY = 99;

function isCartLine(value: unknown): value is CartLine {
  if (!value || typeof value !== "object") return false;
  const v = value as Record<string, unknown>;
  return (
    typeof v.productId === "number" &&
    Number.isInteger(v.productId) &&
    v.productId > 0 &&
    typeof v.nameFa === "string" &&
    (v.nameEn === null || typeof v.nameEn === "string") &&
    typeof v.unitPrice === "number" &&
    Number.isFinite(v.unitPrice) &&
    v.unitPrice >= 0 &&
    typeof v.quantity === "number" &&
    Number.isInteger(v.quantity) &&
    v.quantity >= 1 &&
    v.quantity <= MAX_QTY &&
    typeof v.note === "string" &&
    typeof v.available === "boolean"
  );
}

export function loadCart(): CartLine[] {
  try {
    const raw = localStorage.getItem(KEY);
    if (!raw) return [];
    const parsed: unknown = JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];
    return parsed.filter(isCartLine).map((line) => ({
      ...line,
      note: line.note.trim(),
      priceConflict: null,
      unavailableReason: null,
    }));
  } catch {
    return [];
  }
}

export function saveCart(lines: CartLine[]): CartPersistResult {
  try {
    localStorage.setItem(KEY, JSON.stringify(lines));
    return { ok: true };
  } catch (e) {
    const name = e instanceof DOMException ? e.name : "";
    if (name === "QuotaExceededError" || name === "NS_ERROR_DOM_QUOTA_REACHED") {
      return { ok: false, reason: "quota" };
    }
    if (name === "SecurityError") {
      return { ok: false, reason: "blocked" };
    }
    return { ok: false, reason: "unknown" };
  }
}

export function clearCart(): CartPersistResult {
  try {
    localStorage.removeItem(KEY);
    return { ok: true };
  } catch {
    return { ok: false, reason: "blocked" };
  }
}

function lineFromProduct(
  product: PublicProduct,
  quantity: number,
  note: string,
): CartLine {
  return {
    productId: product.id,
    nameFa: product.name_fa,
    nameEn: product.name_en,
    unitPrice: product.price_toman,
    quantity,
    note: note.trim(),
    available: product.available,
    imageUrl: product.image?.url,
    quantityLimit: product.quantity_limit ?? 5,
    priceConflict: null,
    unavailableReason: null,
  };
}

/** Absolute quantity set (cart qty control). 0 removes the line. */
export function setLineQuantity(
  lines: CartLine[],
  productId: number,
  note: string,
  quantity: number,
): CartLine[] {
  const noteKey = note.trim();
  const idx = lines.findIndex((l) => l.productId === productId && l.note === noteKey);
  if (quantity <= 0) {
    if (idx < 0) return lines;
    return lines.filter((_, i) => i !== idx);
  }
  if (!Number.isFinite(quantity)) return lines;
  const other = lines.filter((l, i) => i !== idx && l.productId === productId).reduce((n, l) => n + l.quantity, 0);
  const qty = Math.min(Math.max(0, (lines[idx]?.quantityLimit ?? 5) - other), Math.max(1, Math.floor(quantity)));
  if (!qty) return lines;
  if (idx < 0) return lines;
  const current = lines[idx];
  if (!current) return lines;
  const next = [...lines];
  next[idx] = { ...current, quantity: qty };
  return next;
}

/** Card stepper totals all note variants; decreasing preserves remaining notes. */
export function setProductQuantity(lines: CartLine[], product: PublicProduct, quantity: number): CartLine[] {
  if (!Number.isFinite(quantity)) return lines;
  const current = lines.filter(l => l.productId === product.id).reduce((sum, l) => sum + l.quantity, 0);
  const target = Math.max(0, Math.min((product.quantity_limit ?? 5), Math.trunc(quantity)));
  if (target >= current) return addLine(lines, product, target - current, "");
  let remove = current - target;
  return [...lines].reverse().map(l => {
    if (l.productId !== product.id || !remove) return l;
    const delta = Math.min(remove, l.quantity);
    remove -= delta;
    return { ...l, quantity: l.quantity - delta };
  }).reverse().filter(l => l.quantity > 0);
}

/** Additive Add: increments existing matching line, capped at 99. */
export function addLine(
  lines: CartLine[],
  product: PublicProduct,
  quantityDelta: number,
  note: string,
): CartLine[] {
  const currentTotal = lines.filter(l => l.productId === product.id).reduce((n, l) => n + l.quantity, 0);
  const delta = Math.min(Math.floor(quantityDelta), (product.quantity_limit ?? 5) - currentTotal);
  if (!Number.isFinite(delta)) return lines;
  if (delta <= 0 || !product.available) return lines;
  const noteKey = note.trim();
  const idx = lines.findIndex((l) => l.productId === product.id && l.note === noteKey);
  const next = [...lines];
  if (idx >= 0) {
    const current = next[idx];
    if (!current) return lines;
    const merged = Math.min(MAX_QTY, current.quantity + delta);
    next[idx] = {
      productId: current.productId,
      nameFa: product.name_fa,
      nameEn: product.name_en,
      unitPrice: product.price_toman,
      quantity: merged,
      note: current.note,
      available: product.available,
    imageUrl: product.image?.url,
    quantityLimit: product.quantity_limit ?? 5,
      priceConflict: null,
      unavailableReason: null,
    };
    return next;
  }
  next.push(lineFromProduct(product, Math.min(MAX_QTY, delta), noteKey));
  return next;
}

/** @deprecated Prefer addLine / setLineQuantity */
export function upsertLine(
  lines: CartLine[],
  product: PublicProduct,
  quantity: number,
  note: string,
): CartLine[] {
  return addLine(lines, product, quantity, note);
}

export function cartTotal(lines: CartLine[]): number {
  return lines.reduce((sum, l) => sum + l.unitPrice * l.quantity, 0);
}

export function applyPriceChanges(
  lines: CartLine[],
  changes: Array<{
    product_id: number;
    expected?: number;
    current_price?: number;
    reason?: string;
  }>,
): CartLine[] {
  return lines.map((line) => {
    const hit = changes.find((c) => c.product_id === line.productId);
    if (!hit) return { ...line, priceConflict: null, unavailableReason: null };
    if (hit.reason === "missing" || hit.reason === "unavailable") {
      return {
        ...line,
        available: false,
        unavailableReason: hit.reason === "missing" ? "missing" : "unavailable",
        priceConflict: null,
      };
    }
    if (typeof hit.current_price === "number") {
      return {
        ...line,
        priceConflict: {
          expected: hit.expected ?? line.unitPrice,
          current: hit.current_price,
        },
      };
    }
    return line;
  });
}

export function acceptPriceUpdates(lines: CartLine[]): CartLine[] {
  return lines
    .filter((l) => l.available && !l.unavailableReason)
    .map((l) => {
      if (!l.priceConflict) return { ...l, priceConflict: null };
      return {
        ...l,
        unitPrice: l.priceConflict.current,
        priceConflict: null,
      };
    });
}

export { MAX_QTY };
