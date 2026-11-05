export type ThemePreference = "light" | "dark";
export type ResolvedTheme = "light" | "dark";

export function themeStorageKey(userId: number | undefined): string {
  return `cafe24.panelTheme.${userId && userId > 0 ? userId : "anon"}`;
}

export function isThemePreference(value: string | null | undefined): value is ThemePreference {
  return value === "light" || value === "dark";
}

export function resolveThemePreference(value: string | undefined): ThemePreference {
  return isThemePreference(value) ? value : "light";
}

/** Customer menu never follows staff dark preference. */
export function isPanelEntry(entry: string | undefined): boolean {
  return entry === "staff" || entry === "admin";
}

export function resolveTheme(preference: ThemePreference): ResolvedTheme {
  return preference === "dark" ? "dark" : "light";
}

export function applyResolvedTheme(resolved: ResolvedTheme, panel = true): void {
  const root = document.documentElement;
  if (!panel) {
    root.dataset.theme = "light";
    root.style.colorScheme = "light";
    return;
  }
  root.dataset.theme = resolved;
  root.style.colorScheme = resolved;
}

/** @deprecated Compatibility for shared/theme; panels should use ThemeProvider. */
export function applyThemePreference(preference: ThemePreference): ResolvedTheme {
  const resolved = resolveTheme(preference);
  applyResolvedTheme(resolved, true);
  return resolved;
}

export function readStoredTheme(userId: number | undefined): ThemePreference | null {
  try {
    const value = window.localStorage.getItem(themeStorageKey(userId));
    return isThemePreference(value) ? value : null;
  } catch {
    return null;
  }
}

export function writeStoredTheme(userId: number | undefined, preference: ThemePreference): void {
  try {
    window.localStorage.setItem(themeStorageKey(userId), preference);
  } catch {
    // Ignore quota / private mode failures.
  }
}

export function clearOtherUserThemeCaches(userId: number | undefined): void {
  try {
    const keep = themeStorageKey(userId);
    for (let i = localStorage.length - 1; i >= 0; i -= 1) {
      const key = localStorage.key(i);
      if (key && key.startsWith("cafe24.panelTheme.") && key !== keep) {
        localStorage.removeItem(key);
      }
    }
  } catch {
    // Ignore.
  }
}

/**
 * Bootstrap order for panels: server preference → per-user cache → light.
 * Customer entries always light (ignore foreign account cache).
 */
export function resolveInitialTheme(
  bootstrapTheme: string | undefined,
  entry: string | undefined,
  userId: number | undefined,
): ThemePreference {
  if (!isPanelEntry(entry)) return "light";
  if (isThemePreference(bootstrapTheme)) return bootstrapTheme;
  return readStoredTheme(userId) ?? "light";
}
