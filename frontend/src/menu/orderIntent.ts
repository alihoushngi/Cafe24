/** Persist only non-authorizing identifiers; never cookie, CSRF or QR secrets. */
export type OrderItemPayload = { product_id: number; quantity: number; expected_unit_price_toman: number; note?: string };
export type OrderIntent = {
  version: 2;
  idempotencyKey: string;
  tableId: number;
  sessionRef: string | null;
  payload: { items: OrderItemPayload[]; note?: string };
  status: "pending" | "unknown" | "confirmed";
  createdAt: string;
};
const KEY = "cafe24.orderIntent.v1";
export function loadIntent(): OrderIntent | null {
  try {
    const o = JSON.parse(localStorage.getItem(KEY) || "null") as OrderIntent | null;
    if (!o || ![1, 2].includes(o.version) || typeof o.idempotencyKey !== "string" || !/^[\w-]{8,64}$/.test(o.idempotencyKey) || !o.payload || !Array.isArray(o.payload.items) || o.payload.items.length < 1 || o.payload.items.length > 50) return null;
    if (!o.payload.items.every(i => Number.isSafeInteger(i.product_id) && i.product_id > 0 && Number.isInteger(i.quantity) && i.quantity >= 1 && i.quantity <= 99 && Number.isSafeInteger(i.expected_unit_price_toman) && i.expected_unit_price_toman >= 0 && (!i.note || (typeof i.note === "string" && i.note.length <= 300)))) return null;
    if (!["pending", "unknown", "confirmed"].includes(o.status) || !Number.isSafeInteger(o.tableId) || typeof o.createdAt !== "string" || (o.payload.note !== undefined && (typeof o.payload.note !== "string" || o.payload.note.length > 1000))) return null;
    // Legacy intents have no session binding: display only, never automatically resend.
    return { ...o, version: 2, sessionRef: typeof o.sessionRef === "string" ? o.sessionRef : null };
  } catch { return null; }
}
export function saveIntent(intent: OrderIntent): boolean {
  try { localStorage.setItem(KEY, JSON.stringify(intent)); return true; } catch { return false; }
}
export function clearIntent(): void { try { localStorage.removeItem(KEY); } catch { /* confirmed intent remains safe */ } }
export function buildIntent(items: OrderItemPayload[], tableId: number, sessionRef: string, note = ""): OrderIntent {
  return { version: 2, idempotencyKey: crypto.randomUUID(), tableId, sessionRef, payload: { items, ...(note.trim() ? { note: note.trim() } : {}) }, status: "pending", createdAt: new Date().toISOString() };
}
export function intentMatchesSession(intent: OrderIntent, session: { session_ref: string; table: { id: number } }): boolean {
  return intent.sessionRef === session.session_ref && intent.tableId === session.table.id;
}
export function archiveUnresolvedIntent(intent: OrderIntent): boolean {
  try {
    const archive: unknown = JSON.parse(localStorage.getItem("cafe24.unresolvedIntents") || "[]");
    const previous = Array.isArray(archive) ? archive.slice(-9) : [];
    localStorage.setItem("cafe24.unresolvedIntents", JSON.stringify([...previous, intent]));
    clearIntent(); return true;
  } catch { return false; }
}
