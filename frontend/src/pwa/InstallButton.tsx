import { useEffect, useState } from "react";
import { Button } from "@/ui/Button";
import { Dialog } from "@/ui/Dialog";
import { MenuIcon } from "@/menu/MenuIcons";

type InstallPrompt = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: string }> };
type Role = "customer" | "management";

type Props = {
  role?: Role;
  iconOnly?: boolean;
  className?: string;
};

export function InstallButton({ role = "customer", iconOnly = false, className }: Props) {
  const [prompt, setPrompt] = useState<InstallPrompt | null>(null);
  const [help, setHelp] = useState(false);
  const [installed, setInstalled] = useState(() => window.matchMedia("(display-mode: standalone)").matches);
  const apkUrl = role === "management"
    ? window.cafe24Bootstrap?.androidManageApkUrl
    : window.cafe24Bootstrap?.androidApkUrl;
  const title = role === "management" ? "نصب برنامه مدیریت کافه ۲۴" : "نصب برنامه کافه ۲۴";
  const apkLabel = role === "management"
    ? "دانلود اپ اندروید مدیریت کافه ۲۴"
    : "دانلود اپ اندروید کافه ۲۴ (مشتری)";

  useEffect(() => {
    const ready = (event: Event) => { event.preventDefault(); setPrompt(event as InstallPrompt); };
    const done = () => { setInstalled(true); setPrompt(null); };
    window.addEventListener("beforeinstallprompt", ready);
    window.addEventListener("appinstalled", done);
    return () => {
      window.removeEventListener("beforeinstallprompt", ready);
      window.removeEventListener("appinstalled", done);
    };
  }, []);

  if (installed) return null;

  function openInstall() {
    if (!prompt) { setHelp(true); return; }
    void prompt.prompt().then(() => prompt.userChoice).then(choice => {
      if (choice.outcome === "accepted") setInstalled(true);
      setPrompt(null);
    });
  }

  return <>
    {iconOnly ? (
      <button type="button" className={`c24-install-icon ${className ?? ""}`.trim()} aria-label={title} onClick={openInstall}>
        <MenuIcon name="download" />
      </button>
    ) : (
      <Button className={className} variant="ghost" onClick={openInstall}>{title}</Button>
    )}
    <Dialog open={help} variant="sheet" title="نصب برنامه" closeLabel="بستن" onClose={() => setHelp(false)}>
      <p>در Chrome اندروید، منوی سه‌نقطه را باز کنید و «نصب برنامه» یا «افزودن به صفحه اصلی» را بزنید. اگر صفحه داخل پیام‌رسان باز شده، ابتدا آن را در Chrome باز کنید.</p>
      <p>در آیفون: Safari، دکمه اشتراک‌گذاری، سپس Add to Home Screen.</p>
      {apkUrl ? <a className="c24-btn c24-btn--primary" href={apkUrl}>{apkLabel}</a> : null}
      <p>فایل اندروید برای استفاده آنلاین است. برای اعلان‌های پس‌زمینه، نسخهٔ نصب‌شده از Chrome را استفاده کنید.</p>
    </Dialog>
  </>;
}
