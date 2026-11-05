import { useLocale } from "@/locale/LocaleContext";
import { useTheme } from "@/theme/ThemeContext";
import type { ThemePreference } from "@/theme/theme";

const OPTIONS: Array<{ value: ThemePreference; fa: string; en: string }> = [
  { value: "light", fa: "روشن", en: "Light" },
  { value: "dark", fa: "تیره", en: "Dark" },
];

/** Per-account panel appearance; no effect on the customer menu. */
export function ThemePreferenceFields() {
  const { locale } = useLocale();
  const { preference, setPreference, panelTheming, saving, saveError } = useTheme();
  if (!panelTheming) return null;
  const fa = locale === "fa";

  return (
    <fieldset className="c24-field c24-theme-pref" disabled={saving} aria-busy={saving || undefined} onClick={event => event.stopPropagation()}>
      <legend className="c24-field__label">{fa ? "ظاهر پنل" : "Panel appearance"}</legend>
      <p className="c24-muted">
        {fa
          ? "فقط برای حساب شما در پنل گارسون/مدیریت ذخیره می‌شود و منوی مشتری را تغییر نمی‌دهد."
          : "Saved for your staff/admin account only. Does not change the customer menu."}
      </p>
      <div className="c24-row c24-theme-pref__options" role="radiogroup" aria-label={fa ? "تم پنل" : "Panel theme"}>
        {OPTIONS.map((opt) => (
          <label key={opt.value} className={`c24-theme-pref__option${preference === opt.value ? " is-selected" : ""}`}>
            <input
              type="radio"
              name="cafe24-panel-theme"
              value={opt.value}
              checked={preference === opt.value}
              onChange={() => setPreference(opt.value)}
            />
            <span>{fa ? opt.fa : opt.en}</span>
          </label>
        ))}
      </div>
      {saving ? <p role="status">{fa ? "در حال ذخیره ظاهر پنل…" : "Saving panel appearance…"}</p> : null}
      {saveError ? <p role="alert">{fa ? "ظاهر پنل ذخیره نشد؛ انتخاب قبلی بازگردانده شد. دوباره انتخاب کنید." : "Appearance could not be saved. Previous setting restored; select again to retry."}</p> : null}
    </fieldset>
  );
}
