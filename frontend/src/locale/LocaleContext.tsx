import {
  createContext,
  useCallback,
  useContext,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import { messages } from "./messages";
import {
  applyDocumentLocale,
  readStoredLocale,
  resolveInitialLocale,
  storeLocale,
  writeLocaleQuery,
} from "./resolve";
import type { Locale, MessageKey } from "./types";

type LocaleContextValue = {
  locale: Locale;
  setLocale: (locale: Locale) => void;
  t: (key: MessageKey) => string;
};

const LocaleContext = createContext<LocaleContextValue | null>(null);

type Props = {
  children: ReactNode;
  bootstrapLocale?: string | undefined;
};

export function LocaleProvider({ children, bootstrapLocale }: Props) {
  const [locale, setLocaleState] = useState<Locale>(() => {
    const initial = resolveInitialLocale({
      search: typeof window !== "undefined" ? window.location.search : "",
      bootstrapLocale,
      stored: typeof window !== "undefined" ? readStoredLocale() : null,
    });
    if (typeof document !== "undefined") {
      applyDocumentLocale(initial);
    }
    return initial;
  });

  const setLocale = useCallback((next: Locale) => {
    setLocaleState(next);
    applyDocumentLocale(next);
    storeLocale(next);
    writeLocaleQuery(next);
  }, []);

  const value = useMemo<LocaleContextValue>(
    () => ({
      locale,
      setLocale,
      t: (key) => messages[locale][key],
    }),
    [locale, setLocale],
  );

  return <LocaleContext.Provider value={value}>{children}</LocaleContext.Provider>;
}

export function useLocale(): LocaleContextValue {
  const ctx = useContext(LocaleContext);
  if (!ctx) {
    throw new Error("useLocale must be used within LocaleProvider");
  }
  return ctx;
}
