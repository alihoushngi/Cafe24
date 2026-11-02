import type { PublicProduct } from "@/types/catalog";

export type CartLine = {
  productId: number;
  nameFa: string;
  nameEn: string | null;
  unitPrice: number;
  quantity: number;
  note: string;
  available: boolean;
};

const KEY = "cafe24.cart.v1";

export function loadCart(): CartLine[] {
  try {
    const raw = localStorage.getItem(KEY);
    if (!raw) return [];
    const parsed: unknown = JSON.parse(raw);
    return Array.isArray(parsed) ? (parsed as CartLine[]) : [];
  } catch {
    return [];
  }
}

export function saveCart(lines: CartLine[]): void {
  localStorage.setItem(KEY, JSON.stringify(lines));
}

export function clearCart(): void {
  localStorage.removeItem(KEY);
}

export function upsertLine(
  lines: CartLine[],
  product: PublicProduct,
  quantity: number,
  note: string,
): CartLine[] {
  const noteKey = note.trim();
  const idx = lines.findIndex(
    (l) => l.productId === product.id && l.note === noteKey,
  );
  const next = [...lines];
  if (quantity <= 0) {
    if (idx >= 0) next.splice(idx, 1);
    return next;
  }
  const line: CartLine = {
    productId: product.id,
    nameFa: product.name_fa,
    nameEn: product.name_en,
    unitPrice: product.price_toman,
    quantity,
    note: noteKey,
    available: product.available,
  };
  if (idx >= 0) next[idx] = line;
  else next.push(line);
  return next;
}

export function cartTotal(lines: CartLine[]): number {
  return lines.reduce((sum, l) => sum + l.unitPrice * l.quantity, 0);
}
