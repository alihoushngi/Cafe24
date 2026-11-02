import { staffGet, staffMutate, type ApiError } from "@/api/client";

export type PushUiState =
  | "unsupported"
  | "default"
  | "denied"
  | "granted"
  | "subscribed";

export function pushPermissionState(): PushUiState {
  if (typeof window === "undefined" || !("Notification" in window) || !("serviceWorker" in navigator)) {
    return "unsupported";
  }
  const p = Notification.permission;
  if (p === "denied") return "denied";
  if (p === "granted") return "granted";
  return "default";
}

export async function registerCafe24ServiceWorker(): Promise<ServiceWorkerRegistration | null> {
  if (!("serviceWorker" in navigator)) return null;
  try {
    const swUrl =
      window.cafe24Bootstrap?.swUrl ||
      `${window.cafe24Bootstrap?.restUrl ?? "/wp-json/cafe24/v1/"}pwa/sw.js`;
    const scope = window.cafe24Bootstrap?.swScope || window.cafe24Bootstrap?.homeUrl || "/";
    return await navigator.serviceWorker.register(swUrl, { scope });
  } catch {
    return null;
  }
}

function urlBase64ToUint8Array(base64String: string): Uint8Array {
  const padding = "=".repeat((4 - (base64String.length % 4)) % 4);
  const base64 = (base64String + padding).replace(/-/g, "+").replace(/_/g, "/");
  const raw = atob(base64);
  const out = new Uint8Array(raw.length);
  for (let i = 0; i < raw.length; i += 1) out[i] = raw.charCodeAt(i);
  return out;
}

export async function subscribeStaffPush(): Promise<"subscribed" | PushUiState | "error"> {
  const state = pushPermissionState();
  if (state === "unsupported") return "unsupported";
  if (state === "denied") return "denied";

  const permission = await Notification.requestPermission();
  if (permission !== "granted") {
    return permission === "denied" ? "denied" : "default";
  }

  const reg = await registerCafe24ServiceWorker();
  if (!reg) return "error";

  try {
    const cfg = await staffGet<{ vapid_public_key: string | null; enabled: boolean }>(
      "staff/push-config",
    );
    if (!cfg.data.enabled || !cfg.data.vapid_public_key) {
      return "unsupported";
    }
    const keyBytes = urlBase64ToUint8Array(cfg.data.vapid_public_key);
    const sub = await reg.pushManager.subscribe({
      userVisibleOnly: true,
      applicationServerKey: keyBytes.buffer.slice(
        keyBytes.byteOffset,
        keyBytes.byteOffset + keyBytes.byteLength,
      ) as ArrayBuffer,
    });
    const json = sub.toJSON();
    await staffMutate("staff/push-subscriptions", "POST", {
      endpoint: json.endpoint,
      keys: json.keys,
    });
    return "subscribed";
  } catch (e) {
    const err = e as ApiError;
    if (err.code) return "error";
    return "error";
  }
}

export function onlineBannerText(locale: "fa" | "en", online: boolean): string | null {
  if (online) return null;
  return locale === "fa"
    ? "آفلاین هستید؛ مرور ممکن است، ارسال سفارش ممکن نیست."
    : "You are offline; browsing may work, order submit will not.";
}
