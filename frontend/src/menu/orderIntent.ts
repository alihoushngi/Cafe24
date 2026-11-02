/** Persistent submit intent — no secrets / CSRF / QR tokens. */

export type OrderItemPayload = {
  product_id: number;
  quantity: number;
  expected_unit_price_toman: number;
  note?: string;
};

export type OrderIntent = {
  version: 1;
  idempotencyKey: string;
  /** Non-sensitive table id for mismatch detection after refresh */
  tableId: number | null;
  payload: { items: OrderItemPayload[] };
  status: "pending" | "unknown" | "confirmed" | "failed";
  createdAt: string;
};

const KEY = "cafe24.orderIntent.v1";

export function loadIntent(): OrderIntent | null {
  try {
    const raw = localStorage.getItem(KEY);
    if (!raw) return null;
    const parsed: unknown = JSON.parse(raw);
    if (!parsed || typeof parsed !== "object") return null;
    const o = parsed as Record<string, unknown>;
    if (o.version !== 1 || typeof o.idempotencyKey !== "string") return null;
    if (!o.payload || typeof o.payload !== "object") return null;
    const items = (o.payload as { items?: unknown }).items;
    if (!Array.isArray(items) || items.length === 0) return null;
    return parsed as OrderIntent;
  } catch {
    return null;
  }
}

export function saveIntent(intent: OrderIntent): boolean {
  try {
    localStorage.setItem(KEY, JSON.stringify(intent));
    return true;
  } catch {
    return false;
  }
}

export function clearIntent(): void {
  try {
    localStorage.removeItem(KEY);
  } catch {
    /* ignore */
  }
}

export function buildIntent(
  items: OrderItemPayload[],
  tableId: number | null,
  existingKey?: string,
): OrderIntent {
  return {
    version: 1,
    idempotencyKey: existingKey && existingKey.length > 0 ? existingKey : crypto.randomUUID(),
    tableId,
    payload: { items },
    status: "pending",
    createdAt: new Date().toISOString(),
  };
}

export function payloadFingerprint(items: OrderItemPayload[]): string {
  return JSON.stringify(
    items.map((i) => ({
      product_id: i.product_id,
      quantity: i.quantity,
      expected_unit_price_toman: i.expected_unit_price_toman,
      note: i.note ?? "",
    })),
  );
}
