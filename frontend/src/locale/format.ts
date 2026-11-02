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
      dateStyle: "medium",
      timeStyle: "short",
    }).format(date);
  }
  return new Intl.DateTimeFormat("en-US", {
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
