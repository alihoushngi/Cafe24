import { useEffect, useState } from "react";
import { Button } from "@/ui/Button";
import { Dialog } from "@/ui/Dialog";
type InstallPrompt = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: string }> };
export function InstallButton() {
  const [prompt, setPrompt] = useState<InstallPrompt | null>(null);
  const [help, setHelp] = useState(false);
  const [installed, setInstalled] = useState(() => window.matchMedia("(display-mode: standalone)").matches);
  useEffect(() => {
    const ready = (event: Event) => { event.preventDefault(); setPrompt(event as InstallPrompt); };
    const done = () => { setInstalled(true); setPrompt(null); };
    window.addEventListener("beforeinstallprompt", ready);
    window.addEventListener("appinstalled", done);
    return () => { window.removeEventListener("beforeinstallprompt", ready); window.removeEventListener("appinstalled", done); };
  }, []);
  if (installed) return null;
  return <><Button variant="ghost" onClick={() => { if (!prompt) { setHelp(true); return; } void prompt.prompt().then(() => prompt.userChoice).then(choice => { if (choice.outcome === "accepted") setInstalled(true); setPrompt(null); }); }}>نصب برنامه کافه ۲۴</Button><Dialog open={help} variant="sheet" title="نصب برنامه" closeLabel="بستن" onClose={() => setHelp(false)}><p>در Chrome اندروید، منوی سه‌نقطه را باز کنید و «نصب برنامه» یا «افزودن به صفحه اصلی» را بزنید. اگر صفحه داخل پیام‌رسان باز شده، ابتدا آن را در Chrome باز کنید.</p><p>در آیفون: Safari، دکمه اشتراک‌گذاری، سپس Add to Home Screen.</p>{window.cafe24Bootstrap?.androidApkUrl && <a className="c24-btn c24-btn--primary" href={window.cafe24Bootstrap.androidApkUrl}>دانلود فایل نصب اندروید</a>}<p>فایل اندروید برای استفاده آنلاین است. برای اعلان‌های پس‌زمینه، نسخهٔ نصب‌شده از Chrome را استفاده کنید.</p></Dialog></>;
}
