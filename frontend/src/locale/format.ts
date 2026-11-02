import type { Locale } from "./types";

export function formatNumber(locale: Locale, value: number): string {
  return new Intl.NumberFormat(locale === "fa" ? "fa-IR" : "en-US").format(value);
}

/** Price in Toman for both locales — no FX conversion. */
export function formatPriceToman(locale: Locale, amount: number): string {
  const number = formatNumber(locale, amount);
  return locale === "fa" ? `${number} تومان` : `${number} Toman`;
}

export function formatDateTime(locale: Locale, date: Date): string {
  if (locale === "fa") {
    return new Intl.DateTimeFormat("fa-IR-u-ca-persian", {
      timeZone: "Asia/Tehran",
      dateStyle: "medium",
      timeStyle: "short",
    }).format(date);
  }
  return new Intl.DateTimeFormat("en-US", {
    timeZone: "Asia/Tehran",
      dateStyle: "medium",
    timeStyle: "short",
  }).format(date);
}

export function pluralItems(locale: Locale, count: number): string {
  const n = formatNumber(locale, count);
  if (locale === "fa") {
    return count === 1 ? `${n} مورد` : `${n} مورد`;
  }
  return count === 1 ? `${n} item` : `${n} items`;
}

/** Native datetime inputs use Gregorian wall time, always interpreted in Tehran. */
export function utcToTehranInput(value: string): string {
  if (!value || !Number.isFinite(Date.parse(value))) return "";
  const parts = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Tehran", year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).formatToParts(new Date(value));
  const get = (type: string) => parts.find(p => p.type === type)?.value;
  return `${get("year")}-${get("month")}-${get("day")}T${get("hour")}:${get("minute")}`;
}
export function tehranInputToUtc(value: string): string {
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) return "";
  const target = Date.parse(`${value}:00Z`);
  if (!Number.isFinite(target)) return "";
  let guess = target;
  for (let i = 0; i < 4; i++) {
    const wall = utcToTehranInput(new Date(guess).toISOString());
    const offset = Date.parse(`${wall}:00Z`) - guess;
    guess = target - offset;
  }
  const result = new Date(guess).toISOString();
  return utcToTehranInput(result) === value ? result : "";
}
export function stateLabel(locale: Locale, value: string): string {
  const labels: Record<string, [string, string]> = {
    status_changed: ["تغییر وضعیت", "Status changed"], submitted: ["ثبت‌شده", "Submitted"], accepted: ["پذیرفته‌شده", "Accepted"], preparing: ["در حال آماده‌سازی", "Preparing"], served: ["سروشده", "Served"], cancelled: ["لغوشده", "Cancelled"], unpaid: ["تسویه‌نشده", "Unpaid"], paid: ["تسویه‌شده", "Paid"], settled: ["تسویه‌شده", "Settled"], open: ["در انتظار دریافت", "Waiting"], acknowledged: ["دریافت‌شده", "Acknowledged"], resolved: ["رسیدگی‌شده", "Resolved"], pending: ["در انتظار بررسی", "Pending"], approved: ["تأییدشده", "Approved"], rejected: ["ردشده", "Rejected"], draft: ["پیش‌نویس", "Draft"], publish: ["منتشرشده", "Published"], trash: ["بایگانی", "Archived"], order_created: ["ثبت سفارش", "Order placed"], order_status_changed: ["تغییر وضعیت", "Status changed"], order_settled: ["ثبت تسویه", "Settlement recorded"]
  };
  return labels[value]?.[locale === "fa" ? 0 : 1] ?? value;
}
