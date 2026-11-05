import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import { staffMutate } from "@/api/client";
import {
  applyResolvedTheme,
  clearOtherUserThemeCaches,
  isPanelEntry,
  resolveInitialTheme,
  resolveTheme,
  writeStoredTheme,
  type ResolvedTheme,
  type ThemePreference,
} from "./theme";

type ThemeContextValue = {
  preference: ThemePreference;
  resolved: ResolvedTheme;
  setPreference: (preference: ThemePreference) => void;
  panelTheming: boolean;
};

const ThemeContext = createContext<ThemeContextValue | null>(null);

type Props = {
  children: ReactNode;
  bootstrapTheme?: string | undefined;
};

export function ThemeProvider({ children, bootstrapTheme }: Props) {
  const entry = window.cafe24Bootstrap?.entry;
  const userId = window.cafe24Bootstrap?.userId;
  const panelTheming = isPanelEntry(entry);
  const [preference, setPreferenceState] = useState<ThemePreference>(() =>
    resolveInitialTheme(bootstrapTheme, entry, userId),
  );
  const resolved = resolveTheme(preference);

  useEffect(() => {
    clearOtherUserThemeCaches(userId);
    applyResolvedTheme(resolved, panelTheming);
    if (panelTheming) writeStoredTheme(userId, preference);
  }, [preference, resolved, panelTheming, userId]);

  const setPreference = useCallback(
    (next: ThemePreference) => {
      if (!panelTheming) return;
      setPreferenceState(next);
      writeStoredTheme(userId, next);
      applyResolvedTheme(resolveTheme(next), true);
      void staffMutate("staff/preferences", "PATCH", { theme: next }).catch(() => {
        // Keep optimistic local preference; next refresh reconciles from server.
      });
    },
    [panelTheming, userId],
  );

  const value = useMemo(
    () => ({ preference, resolved, setPreference, panelTheming }),
    [preference, resolved, setPreference, panelTheming],
  );

  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

export function useTheme(): ThemeContextValue {
  const ctx = useContext(ThemeContext);
  if (!ctx) {
    throw new Error("useTheme must be used within ThemeProvider");
  }
  return ctx;
}
