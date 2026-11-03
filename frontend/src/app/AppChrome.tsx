import { useEffect, useState, type ReactNode } from "react";
import { useLocale } from "@/locale/LocaleContext";
import { useTheme } from "@/theme/ThemeContext";
import type { ThemePreference } from "@/theme/theme";
import { Button } from "@/ui/Button";
import { onlineBannerText } from "@/pwa/register";
import "./AppChrome.css";

type Props = {
  compact?: boolean;
  title: string;
  subtitle?: string;
  children: ReactNode;
};

export function AppChrome({ title, subtitle, children, compact = false }: Props) {
  const { locale, setLocale, t } = useLocale();
  const { preference, setPreference } = useTheme();
  const [online, setOnline] = useState(
    typeof navigator === "undefined" ? true : navigator.onLine,
  );

  useEffect(() => {
    const on = () => setOnline(true);
    const off = () => setOnline(false);
    window.addEventListener("online", on);
    window.addEventListener("offline", off);
    return () => {
      window.removeEventListener("online", on);
      window.removeEventListener("offline", off);
    };
  }, []);

  const offlineText = onlineBannerText(locale, online);

  return (
    <div className="c24-app">
      <a className="c24-skip-link" href="#c24-main-content">
        {locale === "fa" ? "رفتن به محتوای اصلی" : "Skip to main content"}
      </a>
      {offlineText ? (
        <div className="c24-lab-note" role="status">
          {offlineText}
        </div>
      ) : null}
      <header className="c24-app__header">
        <div className="c24-brand-lockup">
          {window.cafe24Bootstrap?.logoUrl && <img className="c24-brand-logo" src={window.cafe24Bootstrap.logoUrl} alt={locale === "fa" ? "لوگوی کافه ۲۴" : "Cafe24 logo"} width={64} height={64} />}
          <div><h1 className="c24-app__brand">{title}</h1>
          {subtitle ? <p className="c24-muted">{subtitle}</p> : null}</div>
        </div>
        {compact ? <details className="c24-preferences"><summary>{locale === "fa" ? "زبان و نمایش" : "Language & display"}</summary><div className="c24-preferences__body">        <div className="c24-app__controls" role="group" aria-label={t("language")}>
          <Button
            variant={locale === "fa" ? "primary" : "secondary"}
            onClick={() => setLocale("fa")}
            aria-pressed={locale === "fa"}
          >
            {t("languageFa")}
          </Button>
          <Button
            variant={locale === "en" ? "primary" : "secondary"}
            onClick={() => setLocale("en")}
            aria-pressed={locale === "en"}
          >
            {t("languageEn")}
          </Button>
        </div>
        <div className="c24-app__controls" role="group" aria-label={t("theme")}>
          {(["light", "dark", "system"] as ThemePreference[]).map((value) => (
            <Button
              key={value}
              variant={preference === value ? "primary" : "secondary"}
              onClick={() => setPreference(value)}
              aria-pressed={preference === value}
            >
              {value === "light"
                ? t("themeLight")
                : value === "dark"
                  ? t("themeDark")
                  : t("themeSystem")}
            </Button>
          ))}
        </div>
</div></details> : <>        <div className="c24-app__controls" role="group" aria-label={t("language")}>
          <Button
            variant={locale === "fa" ? "primary" : "secondary"}
            onClick={() => setLocale("fa")}
            aria-pressed={locale === "fa"}
          >
            {t("languageFa")}
          </Button>
          <Button
            variant={locale === "en" ? "primary" : "secondary"}
            onClick={() => setLocale("en")}
            aria-pressed={locale === "en"}
          >
            {t("languageEn")}
          </Button>
        </div>
        <div className="c24-app__controls" role="group" aria-label={t("theme")}>
          {(["light", "dark", "system"] as ThemePreference[]).map((value) => (
            <Button
              key={value}
              variant={preference === value ? "primary" : "secondary"}
              onClick={() => setPreference(value)}
              aria-pressed={preference === value}
            >
              {value === "light"
                ? t("themeLight")
                : value === "dark"
                  ? t("themeDark")
                  : t("themeSystem")}
            </Button>
          ))}
        </div>
</>}
      </header>
      <main id="c24-main-content" tabIndex={-1} className="c24-app__main c24-stack">{children}</main>
    </div>
  );
}
