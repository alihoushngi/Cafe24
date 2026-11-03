import type { Locale } from "./types";

export const LOCALE_STORAGE_KEY = "cafe24.locale";

export function isLocale(value: string | null | undefined): value is Locale {
  return value === "fa" || value === "en";
}

export function readStoredLocale(): Locale | null {
  try {
    const value = window.localStorage.getItem(LOCALE_STORAGE_KEY);
    return isLocale(value) ? value : null;
  } catch {
    return null;
  }
}

export function storeLocale(locale: Locale): void {
  try {
    window.localStorage.setItem(LOCALE_STORAGE_KEY, locale);
  } catch {
    // Ignore private-mode / blocked storage.
  }
}

export function localeFromSearch(search: string): Locale | null {
  const params = new URLSearchParams(search.startsWith("?") ? search.slice(1) : search);
  const value = params.get("lang");
  return isLocale(value) ? value : null;
}

/**
 * Priority: valid URL lang → stored preference → default fa.
 */
export function resolveInitialLocale(options: {
  search?: string | undefined;
  bootstrapLocale?: string | undefined;
  stored?: Locale | null | undefined;
}): Locale {
  const fromUrl = localeFromSearch(options.search ?? "");
  if (fromUrl) {
    return fromUrl;
  }
  if (options.stored) {
    return options.stored;
  }
  if (isLocale(options.bootstrapLocale)) {
    return options.bootstrapLocale;
  }
  return "fa";
}

export function applyDocumentLocale(locale: Locale): void {
  const root = document.getElementById("cafe24-admin-root") ?? document.documentElement;
  root.lang = locale;
  root.dir = locale === "fa" ? "rtl" : "ltr";
}

export function writeLocaleQuery(locale: Locale): void {
  const url = new URL(window.location.href);
  url.searchParams.set("lang", locale);
  window.history.replaceState(window.history.state, "", url.toString());
}
