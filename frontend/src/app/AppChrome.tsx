import { useEffect, useState, type ReactNode } from "react";
import { InstallButton } from "@/pwa/InstallButton";
import { useLocale } from "@/locale/LocaleContext";
import { onlineBannerText } from "@/pwa/register";
import "./AppChrome.css";

type Props = {
  compact?: boolean;
  title: string;
  subtitle?: string;
  children: ReactNode;
};

export function AppChrome({ title, subtitle, children, compact = false }: Props) {
  const { locale } = useLocale();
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
    <div className={`c24-app${compact ? " c24-app--compact" : ""}`}>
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
        <InstallButton />
      </header>
      <main id="c24-main-content" tabIndex={-1} className="c24-app__main c24-stack">{children}</main>
    </div>
  );
}
