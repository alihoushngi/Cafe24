import { useEffect, useState, type ReactNode } from "react";
import { InstallButton } from "@/pwa/InstallButton";
import { useLocale } from "@/locale/LocaleContext";
import { onlineBannerText } from "@/pwa/register";
import "./AppChrome.css";

type Props = {
  compact?: boolean;
  bare?: boolean;
  title: string;
  subtitle?: string;
  /** Compact table badge inside the header (customer session). */
  tableBadge?: string | null;
  tableBadgeLoading?: boolean;
  installRole?: "customer" | "management";
  showInstall?: boolean;
  children: ReactNode;
};

export function AppChrome({
  title,
  subtitle,
  children,
  compact = false,
  bare = false,
  tableBadge = null,
  tableBadgeLoading = false,
  installRole = "customer",
  showInstall = true,
}: Props) {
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
  const showTableSlot = compact && (tableBadgeLoading || !!tableBadge);

  return (
    <div className={`c24-app${compact ? " c24-app--compact" : ""}${bare ? " c24-app--bare" : ""}`}>
      <a className="c24-skip-link" href="#c24-main-content">
        {locale === "fa" ? "رفتن به محتوای اصلی" : "Skip to main content"}
      </a>
      {offlineText ? (
        <div className="c24-lab-note" role="status">
          {offlineText}
        </div>
      ) : null}
      {!bare ? (
        <header className={`c24-app__header${compact ? " c24-app__header--compact" : ""}`}>
          <div className="c24-brand-lockup">
            {window.cafe24Bootstrap?.logoUrl ? (
              <img
                className="c24-brand-logo"
                src={window.cafe24Bootstrap.logoUrl}
                alt={locale === "fa" ? "لوگوی کافه ۲۴" : "Cafe24 logo"}
                width={compact ? 36 : 64}
                height={compact ? 36 : 64}
              />
            ) : null}
            <div className="c24-brand-text">
              <h1 className="c24-app__brand">{title}</h1>
              {!compact && subtitle ? <p className="c24-muted">{subtitle}</p> : null}
              {showTableSlot ? (
                <p
                  className={`c24-table-chip${tableBadgeLoading && !tableBadge ? " is-loading" : ""}`}
                  role="status"
                  aria-busy={tableBadgeLoading && !tableBadge ? true : undefined}
                >
                  {tableBadge
                    ? `${locale === "fa" ? "میز" : "Table"} ${tableBadge}`
                    : locale === "fa"
                      ? "شناسایی میز…"
                      : "Finding table…"}
                </p>
              ) : null}
            </div>
          </div>
          {showInstall ? <InstallButton role={installRole} iconOnly={compact} /> : null}
        </header>
      ) : null}
      <main id="c24-main-content" tabIndex={-1} className="c24-app__main c24-stack">{children}</main>
    </div>
  );
}
