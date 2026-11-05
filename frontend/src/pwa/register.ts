import { staffGet, staffMutate, type ApiError } from "@/api/client";

export type PushUiState =
  | "unsupported"
  | "default"
  | "denied"
  | "granted"
  | "subscribed"
  | "auth_expired"
  | "error";

type Cafe24NativeBridge = {
  isNativeManageApp?: () => boolean;
  getPushPlatform?: () => string;
  requestNotificationPermission?: () => void;
  getNotificationChannelId?: () => string;
  getPushToken?: () => string;
  setPushAccount?: (account: string) => void;
  getPreviousPushToken?: () => string;
  getInstallationSecret?: () => string;
  markPushTokenRegistered?: (token: string) => void;
  getNotificationPermission?: () => string;
};

function nativeBridge(): Cafe24NativeBridge | null {
  const bridge = (window as Window & { Cafe24Native?: Cafe24NativeBridge }).Cafe24Native;
  return bridge && typeof bridge === "object" ? bridge : null;
}

/** Android System WebView clients (APK) lack reliable Web Push without FCM. */
export function isAndroidWebView(): boolean {
  if (typeof navigator === "undefined") return false;
  if (nativeBridge()?.isNativeManageApp?.()) return true;
  const ua = navigator.userAgent || "";
  return /; wv\)/i.test(ua) || /\bwv\b/i.test(ua);
}

/** Older management APKs expose only the pre-FCM permission bridge. */
export function nativeManagePushStatus(): "pending_fcm" | null {
  const bridge = nativeBridge();
  if (!bridge?.isNativeManageApp?.()) return null;
  const platform = bridge.getPushPlatform?.() || "";
  if (platform === "android-fcm") return null;
  return "pending_fcm";
}

async function restoreNativePush(requestPermission = false): Promise<PushUiState> {
  const bridge = nativeBridge();
  if (!bridge?.getPushToken || !bridge.getNotificationPermission) return "unsupported";
  bridge.setPushAccount?.(String(window.cafe24Bootstrap?.userId ?? ""));
  if (requestPermission && bridge.getNotificationPermission() === "default") bridge.requestNotificationPermission?.();
  for (let i = 0; i < (requestPermission ? 60 : 12); i++) {
    const permission = bridge.getNotificationPermission();
    if (permission === "denied") return "denied";
    if (permission === "default" && !requestPermission) return "default";
    const token = bridge.getPushToken();
    if (permission === "granted" && token) {
      const previous = bridge.getPreviousPushToken?.() || null;
      try {
        await staffMutate("staff/push-subscriptions", "POST", { platform: "android", token, previous_token: previous, installation_secret: bridge.getInstallationSecret?.() });
        bridge.markPushTokenRegistered?.(token);
        return "subscribed";
      } catch (e) {
        const err = e as ApiError;
        return err.data?.status === 401 || err.code === "auth_required" ? "auth_expired" : "error";
      }
    }
    await new Promise(resolve => setTimeout(resolve, 500));
  }
  return "error";
}

export function pushPermissionState(): PushUiState {
  if (nativeBridge()?.getPushPlatform?.() === "android-fcm") {
    const permission = nativeBridge()?.getNotificationPermission?.();
    return permission === "granted" || permission === "denied" ? permission : "default";
  }
  if (typeof window === "undefined" || !("Notification" in window) || !("serviceWorker" in navigator)) {
    return "unsupported";
  }
  if (isAndroidWebView() || !("PushManager" in window)) {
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

async function postSubscription(sub: PushSubscription): Promise<"ok" | "auth_expired" | "error"> {
  try {
    const json = sub.toJSON();
    await staffMutate("staff/push-subscriptions", "POST", {
      endpoint: json.endpoint,
      keys: json.keys,
    });
    return "ok";
  } catch (e) {
    const err = e as ApiError;
    if (err.data?.status === 401 || err.code === "auth_required" || err.code === "session_expired") {
      return "auth_expired";
    }
    return "error";
  }
}

async function ensurePushSubscription(
  reg: ServiceWorkerRegistration,
): Promise<{ state: PushUiState; sub: PushSubscription | null }> {
  const cfg = await staffGet<{ vapid_public_key: string | null; enabled: boolean }>("staff/push-config");
  if (!cfg.data.enabled || !cfg.data.vapid_public_key) {
    return { state: "unsupported", sub: null };
  }
  const keyBytes = urlBase64ToUint8Array(cfg.data.vapid_public_key);
  let sub = await reg.pushManager.getSubscription();
  if (!sub) {
    sub = await reg.pushManager.subscribe({
      userVisibleOnly: true,
      applicationServerKey: keyBytes.buffer.slice(
        keyBytes.byteOffset,
        keyBytes.byteOffset + keyBytes.byteLength,
      ) as ArrayBuffer,
    });
  }
  const posted = await postSubscription(sub);
  if (posted === "auth_expired") return { state: "auth_expired", sub };
  if (posted === "error") return { state: "error", sub };
  return { state: "subscribed", sub };
}

/**
 * Restore real subscription state without prompting for permission.
 * Never treats localStorage as proof of notifications.
 */
export async function restoreStaffPushState(): Promise<PushUiState> {
  if (nativeBridge()?.getPushPlatform?.() === "android-fcm") return restoreNativePush();
  const permission = pushPermissionState();
  if (permission === "unsupported" || permission === "denied" || permission === "default") {
    return permission;
  }
  const reg = await registerCafe24ServiceWorker();
  if (!reg?.pushManager) return "unsupported";
  try {
    const existing = await reg.pushManager.getSubscription();
    if (!existing) {
      // Permission already granted: quietly recreate and reconcile with the server.
      const result = await ensurePushSubscription(reg);
      return result.state === "subscribed" ? "subscribed" : result.state === "auth_expired" ? "auth_expired" : "granted";
    }
    const posted = await postSubscription(existing);
    if (posted === "ok") return "subscribed";
    if (posted === "auth_expired") return "auth_expired";
    return "granted";
  } catch {
    return "granted";
  }
}

/** User-gesture activation path. Requests permission only when still undecided. */
export async function subscribeStaffPush(): Promise<PushUiState> {
  if (nativeBridge()?.getPushPlatform?.() === "android-fcm") return restoreNativePush(true);
  const state = pushPermissionState();
  if (state === "unsupported") return "unsupported";
  if (state === "denied") return "denied";

  if (Notification.permission === "default") {
    const permission = await Notification.requestPermission();
    if (permission !== "granted") {
      return permission === "denied" ? "denied" : "default";
    }
  } else if (Notification.permission !== "granted") {
    return Notification.permission === "denied" ? "denied" : "default";
  }

  const reg = await registerCafe24ServiceWorker();
  if (!reg?.pushManager) return "unsupported";

  try {
    const result = await ensurePushSubscription(reg);
    return result.state;
  } catch (e) {
    const err = e as ApiError;
    if (err.data?.status === 401 || err.code === "auth_required") return "auth_expired";
    return "error";
  }
}

export function pushStatusLabel(locale: "fa" | "en", state: PushUiState): string {
  if (state === "subscribed") {
    return locale === "fa" ? "اعلان گوشی فعال است" : "Phone notifications enabled";
  }
  if (state === "denied") {
    return locale === "fa" ? "مجوز اعلان رد شده است" : "Notification permission denied";
  }
  if (state === "unsupported") {
    if (nativeManagePushStatus()) {
      return locale === "fa"
        ? "اعلان پس‌زمینه بومی نیازمند پیکربندی FCM است"
        : "Native background Push needs FCM configuration";
    }
    return locale === "fa" ? "اعلان پس‌زمینه در این برنامه پشتیبانی نمی‌شود" : "Background notifications unsupported here";
  }
  if (state === "auth_expired") {
    return locale === "fa" ? "برای اعلان دوباره وارد شوید" : "Sign in again for notifications";
  }
  return locale === "fa" ? "فعال‌سازی اعلان گوشی" : "Enable phone notifications";
}

export function onlineBannerText(locale: "fa" | "en", online: boolean): string | null {
  if (online) return null;
  return locale === "fa"
    ? "آفلاین هستید؛ مرور ممکن است، ارسال سفارش ممکن نیست."
    : "You are offline; browsing may work, order submit will not.";
}
