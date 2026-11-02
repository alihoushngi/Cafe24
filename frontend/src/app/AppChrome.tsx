import type { ReactNode } from "react";
import { useLocale } from "@/locale/LocaleContext";
import { useTheme } from "@/theme/ThemeContext";
import type { ThemePreference } from "@/theme/theme";
import { Button } from "@/ui/Button";

type Props = {
  title: string;
  subtitle?: string;
  children: ReactNode;
};

export function AppChrome({ title, subtitle, children }: Props) {
  const { locale, setLocale, t } = useLocale();
  const { preference, setPreference } = useTheme();

  return (
    <div className="c24-app">
      <header className="c24-app__header">
        <div>
          <h1 className="c24-app__brand">{title}</h1>
          {subtitle ? <p className="c24-muted">{subtitle}</p> : null}
        </div>
        <div className="c24-app__controls" role="group" aria-label={t("language")}>
          <Button
            variant={locale === "fa" ? "primary" : "secondary"}
            onClick={() => setLocale("fa")}
          >
            {t("languageFa")}
          </Button>
          <Button
            variant={locale === "en" ? "primary" : "secondary"}
            onClick={() => setLocale("en")}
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
            >
              {value === "light"
                ? t("themeLight")
                : value === "dark"
                  ? t("themeDark")
                  : t("themeSystem")}
            </Button>
          ))}
        </div>
      </header>
      <main className="c24-app__main c24-stack">{children}</main>
    </div>
  );
}
