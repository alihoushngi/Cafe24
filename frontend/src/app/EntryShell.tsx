import { useLocale } from "@/locale/LocaleContext";
import { AppChrome } from "./AppChrome";
import { FoundationStatus } from "./FoundationStatus";

type Props = {
  entry: "menu" | "staff" | "admin";
};

export function EntryShell({ entry }: Props) {
  const { locale, t } = useLocale();
  const bootstrap = window.cafe24Bootstrap;
  const brand =
    locale === "en"
      ? bootstrap?.brandNameEn || t("brandFallbackEn")
      : bootstrap?.brandNameFa || t("brandFallbackFa");

  const entryLabel =
    entry === "menu" ? t("entryMenu") : entry === "staff" ? t("entryStaff") : t("entryAdmin");

  return (
    <AppChrome title={brand} subtitle={`${entryLabel} — ${t("foundationHint")}`}>
      <FoundationStatus />
    </AppChrome>
  );
}
