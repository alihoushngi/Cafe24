import type { PublicCategory, PublicProduct, PaginationMeta } from "@/types/catalog";

export type ApiError = {
  code: string;
  message: string;
  data?: {
    status?: number;
    fields?: string[];
    changes?: unknown;
    current?: unknown;
    retry_after?: number;
  };
};

function restBase(): string {
  const fromBootstrap = window.cafe24Bootstrap?.restUrl;
  if (fromBootstrap && fromBootstrap.length > 0) {
    return fromBootstrap.endsWith("/") ? fromBootstrap : `${fromBootstrap}/`;
  }
  return "/wp-json/cafe24/v1/";
}

function staffHeaders(): HeadersInit {
  const nonce = window.cafe24Bootstrap?.nonce ?? "";
  return {
    Accept: "application/json",
    "Content-Type": "application/json",
    "X-WP-Nonce": nonce,
  };
}

export async function apiFetch<T>(
  path: string,
  init: RequestInit = {},
  opts?: { staff?: boolean; csrf?: string | null },
): Promise<T> {
  const headers = new Headers(init.headers);
  headers.set("Accept", "application/json");
  if (opts?.staff) {
    const nonce = window.cafe24Bootstrap?.nonce ?? "";
    headers.set("X-WP-Nonce", nonce);
  }
  if (opts?.csrf) {
    headers.set("X-Cafe24-CSRF", opts.csrf);
  }
  if (init.body && !headers.has("Content-Type")) {
    headers.set("Content-Type", "application/json");
  }
  const response = await fetch(`${restBase()}${path.replace(/^\//, "")}`, {
    ...init,
    credentials: "same-origin",
    headers,
  });
  const payload: unknown = await response.json().catch(() => null);
  if (!response.ok) {
    const err = (payload ?? {}) as ApiError;
    err.code = err.code ?? `http_${response.status}`;
    err.data = { ...(err.data ?? {}), status: response.status };
    throw err;
  }
  return payload as T;
}

export type Envelope<T> = { data: T; meta?: PaginationMeta };

export function fetchCategories() {
  return apiFetch<Envelope<PublicCategory[]>>("categories");
}

export function fetchProducts(params: URLSearchParams) {
  return apiFetch<Envelope<PublicProduct[]>>(`products?${params.toString()}`);
}

export function fetchProduct(id: number) {
  return apiFetch<Envelope<PublicProduct>>(`products/${id}`);
}

export function fetchSession() {
  return apiFetch<Envelope<{
    table: { id: number; label: string };
    expires_at: string;
    csrf_token: string;
  } | null>>("session");
}

export function exchangeSession(body: {
  table_token: string;
  confirm_table_change?: boolean;
}) {
  return apiFetch<
    Envelope<{
      table: { id: number; label: string };
      expires_at: string;
      csrf_token: string;
      reused?: boolean;
    }>
  >("sessions/exchange", { method: "POST", body: JSON.stringify(body) });
}

export function createOrder(
  body: unknown,
  idempotencyKey: string,
  csrf: string,
) {
  return apiFetch<Envelope<Record<string, unknown>>>("orders", {
    method: "POST",
    body: JSON.stringify(body),
    headers: { "Idempotency-Key": idempotencyKey },
  }, { csrf });
}

export function fetchOrderByKey(key: string) {
  return apiFetch<Envelope<Record<string, unknown>>>(
    `orders/by-key/${encodeURIComponent(key)}`,
    { headers: { "Cache-Control": "no-store" } },
  );
}

export function fetchMyOrders(params: URLSearchParams = new URLSearchParams()) {
  const q = params.toString();
  return apiFetch<Envelope<Record<string, unknown>[]>>(
    q ? `orders?${q}` : "orders",
    { headers: { "Cache-Control": "no-store" } },
  );
}

export function staffGet<T>(path: string) {
  return apiFetch<Envelope<T>>(path, { headers: staffHeaders() }, { staff: true });
}

export function staffMutate<T>(path: string, method: string, body?: unknown) {
  const init: RequestInit = {
    method,
    headers: staffHeaders(),
  };
  if (body !== undefined) {
    init.body = JSON.stringify(body);
  }
  return apiFetch<Envelope<T>>(path, init, { staff: true });
}

export { restBase };
