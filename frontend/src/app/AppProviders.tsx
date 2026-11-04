import { useEffect, type ReactNode } from "react";
import { registerCafe24ServiceWorker } from "@/pwa/register";
import { LocaleProvider } from "@/locale/LocaleContext";
import { ThemeProvider } from "@/theme/ThemeContext";
import { ToastProvider } from "@/ui/Toast";

type Props = {
  children: ReactNode;
};

export function AppProviders({ children }: Props) {
  const bootstrap = window.cafe24Bootstrap;
  useEffect(() => { void registerCafe24ServiceWorker(); }, []);

  return (
    <LocaleProvider bootstrapLocale={bootstrap?.locale}>
      <ThemeProvider bootstrapTheme={bootstrap?.theme}>
        <ToastProvider>{children}</ToastProvider>
      </ThemeProvider>
    </LocaleProvider>
  );
}
