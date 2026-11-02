import assert from "node:assert/strict";

function isLocale(value) {
  return value === "fa" || value === "en";
}

function localeFromSearch(search) {
  const params = new URLSearchParams(search.startsWith("?") ? search.slice(1) : search);
  const value = params.get("lang");
  return isLocale(value) ? value : null;
}

function resolveInitialLocale({ search = "", bootstrapLocale, stored = null }) {
  const fromUrl = localeFromSearch(search);
  if (fromUrl) return fromUrl;
  if (stored) return stored;
  if (isLocale(bootstrapLocale)) return bootstrapLocale;
  return "fa";
}

function isThemePreference(value) {
  return value === "light" || value === "dark" || value === "system";
}

function resolveTheme(preference, system = "light") {
  return preference === "system" ? system : preference;
}

assert.equal(resolveInitialLocale({ search: "?lang=en&table=x" }), "en");
assert.equal(resolveInitialLocale({ search: "?lang=de", stored: "en" }), "en");
assert.equal(resolveInitialLocale({ search: "", stored: null, bootstrapLocale: "en" }), "en");
assert.equal(resolveInitialLocale({}), "fa");
assert.equal(resolveTheme("system", "dark"), "dark");
assert.equal(resolveTheme("light", "dark"), "light");
assert.equal(isThemePreference("nope"), false);
assert.equal(isLocale("fa"), true);

const faPrice = new Intl.NumberFormat("fa-IR").format(185000);
const enPrice = new Intl.NumberFormat("en-US").format(185000);
assert.match(`${faPrice} تومان`, /تومان$/);
assert.match(`${enPrice} Toman`, /Toman$/);

console.log("locale/theme checks passed");
