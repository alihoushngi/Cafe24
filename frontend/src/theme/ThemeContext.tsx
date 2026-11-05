import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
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
  saving: boolean;
  saveError: boolean;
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
  const savingRef = useRef(false);
  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState(false);

  useEffect(() => {
    clearOtherUserThemeCaches(userId);
    applyResolvedTheme(resolved, panelTheming);
    if (panelTheming) writeStoredTheme(userId, preference);
  }, [preference, resolved, panelTheming, userId]);

  const setPreference = useCallback(
    (next: ThemePreference) => {
      if (!panelTheming || savingRef.current) return;
      savingRef.current = true;
      setSaving(true);
      setSaveError(false);
      const previous = preference;
      setPreferenceState(next);
      writeStoredTheme(userId, next);
      applyResolvedTheme(resolveTheme(next), true);
      void staffMutate("staff/preferences", "PATCH", { theme: next })
        .catch(() => {
          setPreferenceState(previous);
          writeStoredTheme(userId, previous);
          applyResolvedTheme(resolveTheme(previous), true);
          setSaveError(true);
        })
        .finally(() => { savingRef.current = false; setSaving(false); });
    },
    [panelTheming, userId, preference],
  );

  const value = useMemo(
    () => ({ preference, resolved, setPreference, panelTheming, saving, saveError }),
    [preference, resolved, setPreference, panelTheming, saving, saveError],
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
