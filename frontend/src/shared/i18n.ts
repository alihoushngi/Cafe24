/** @deprecated Prefer `@/locale/*`. Kept for task-01 compatibility. */
export type { Locale, MessageKey } from "@/locale/types";
export { messages } from "@/locale/messages";
export { resolveInitialLocale as resolveLocale } from "@/locale/resolve";

import { messages } from "@/locale/messages";
import type { Locale, MessageKey } from "@/locale/types";

export function t(locale: Locale, key: MessageKey): string {
  return messages[locale][key];
}
