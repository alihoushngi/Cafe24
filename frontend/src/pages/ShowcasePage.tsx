import { useRef, useState } from "react";
import { AppChrome } from "@/app/AppChrome";
import { formatDateTime, formatPriceToman, pluralItems } from "@/locale/format";
import { useLocale } from "@/locale/LocaleContext";
import { Badge } from "@/ui/Badge";
import { Button } from "@/ui/Button";
import { Card } from "@/ui/Card";
import { CategoryChip } from "@/ui/CategoryChip";
import { Confirmation } from "@/ui/Confirmation";
import { Dialog } from "@/ui/Dialog";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { IconBack } from "@/ui/icons";
import { IconButton } from "@/ui/IconButton";
import { Input } from "@/ui/Input";
import { QuantityControl } from "@/ui/QuantityControl";
import { Search } from "@/ui/Search";
import { Skeleton } from "@/ui/Skeleton";
import { Textarea } from "@/ui/Textarea";
import { useToast } from "@/ui/Toast";

export function ShowcasePage() {
  const { locale, t } = useLocale();
  const { pushToast } = useToast();
  const dialogTriggerRef = useRef<HTMLButtonElement>(null);
  const sheetTriggerRef = useRef<HTMLButtonElement>(null);
  const confirmTriggerRef = useRef<HTMLButtonElement>(null);

  const [name, setName] = useState(locale === "fa" ? "نمونه آزمایشی" : "Lab sample");
  const [note, setNote] = useState("");
  const [search, setSearch] = useState("");
  const [qty, setQty] = useState(2);
  const [chip, setChip] = useState<"a" | "b">("b");
  const [nameError, setNameError] = useState("");
  const [dialogOpen, setDialogOpen] = useState(false);
  const [sheetOpen, setSheetOpen] = useState(false);
  const [confirmOpen, setConfirmOpen] = useState(false);

  return (
    <AppChrome title={t("labTitle")} subtitle={t("labSubtitle")}>
      <p className="c24-lab-note">{t("labBanner")}</p>
      <p className="c24-muted">{t("formPersistedHint")}</p>

      <Card className="c24-stack">
        <h2 className="c24-section-title">{t("priceSample")}</h2>
        <p className="c24-price">{formatPriceToman(locale, 185000)}</p>
        <p className="c24-muted">{pluralItems(locale, qty)}</p>
        <p className="c24-muted">{formatDateTime(locale, new Date("2026-11-02T16:30:00Z"))}</p>
        <p>{t("longText")}</p>
        <span lang="fa" dir="rtl">
          نمونه متن فارسی با lang/dir موضعی در صفحه انگلیسی.
        </span>
      </Card>

      <Card className="c24-stack">
        <form
          className="c24-stack"
          onSubmit={(event) => {
            event.preventDefault();
            if (!name.trim()) {
              setNameError(locale === "fa" ? "نام الزامی است" : "Name is required");
              return;
            }
            setNameError("");
            pushToast(t("toastSuccess"), "success");
          }}
        >
          <Input
            label={t("nameLabel")}
            name="sampleName"
            value={name}
            onChange={(event) => setName(event.target.value)}
            error={nameError}
            hint={t("formPersistedHint")}
          />
          <Textarea
            label={t("noteLabel")}
            name="sampleNote"
            value={note}
            onChange={(event) => setNote(event.target.value)}
          />
          <Search
            label={t("search")}
            clearLabel={t("searchClear")}
            placeholder={t("searchPlaceholder")}
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            onClear={() => setSearch("")}
          />
          <QuantityControl
            label={t("quantityLabel")}
            value={qty}
            onChange={setQty}
            decreaseLabel={t("decrease")}
            increaseLabel={t("increase")}
          />
          <div className="c24-row">
            <Button type="submit">{t("save")}</Button>
            <Button type="button" variant="secondary" disabled>
              {t("disabled")}
            </Button>
            <Button type="button" loading>
              {t("loading")}
            </Button>
          </div>
        </form>
      </Card>

      <Card className="c24-stack">
        <div className="c24-row">
          <Badge tone="success">{t("badgeAvailable")}</Badge>
          <Badge tone="danger">{t("badgeUnavailable")}</Badge>
          <CategoryChip selected={chip === "a"} onClick={() => setChip("a")}>
            {t("categorySample")}
          </CategoryChip>
          <CategoryChip selected={chip === "b"} onClick={() => setChip("b")}>
            {t("categoryActive")}
          </CategoryChip>
          <IconButton label={t("back")}>
            <IconBack />
          </IconButton>
        </div>
      </Card>

      <div className="c24-lab-grid">
        <Card className="c24-stack">
          <Skeleton block lines={3} />
          <p className="c24-muted">{t("loading")}</p>
        </Card>
        <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
        <ErrorState
          title={t("errorTitle")}
          body={t("errorBody")}
          action={
            <Button type="button" variant="secondary" onClick={() => pushToast(t("toastInfo"))}>
              {t("retry")}
            </Button>
          }
        />
      </div>

      <Card className="c24-row">
        <Button
          ref={dialogTriggerRef}
          type="button"
          onClick={() => setDialogOpen(true)}
        >
          {t("openDialog")}
        </Button>
        <Button
          ref={sheetTriggerRef}
          type="button"
          variant="secondary"
          onClick={() => setSheetOpen(true)}
        >
          {t("openSheet")}
        </Button>
        <Button
          ref={confirmTriggerRef}
          type="button"
          variant="danger"
          onClick={() => setConfirmOpen(true)}
        >
          {t("openConfirm")}
        </Button>
        <Button type="button" variant="ghost" onClick={() => pushToast(t("toastInfo"))}>
          {t("showToast")}
        </Button>
      </Card>

      <Dialog
        open={dialogOpen}
        title={t("dialogTitle")}
        closeLabel={t("close")}
        onClose={() => setDialogOpen(false)}
        returnFocusRef={dialogTriggerRef}
        actions={
          <Button type="button" onClick={() => setDialogOpen(false)}>
            {t("close")}
          </Button>
        }
      >
        <p>{t("dialogBody")}</p>
      </Dialog>

      <Dialog
        open={sheetOpen}
        title={t("sheetTitle")}
        closeLabel={t("close")}
        onClose={() => setSheetOpen(false)}
        variant="sheet"
        returnFocusRef={sheetTriggerRef}
        actions={
          <Button type="button" onClick={() => setSheetOpen(false)}>
            {t("close")}
          </Button>
        }
      >
        <p>{t("sheetBody")}</p>
      </Dialog>

      <Confirmation
        open={confirmOpen}
        title={t("confirmTitle")}
        body={t("confirmBody")}
        confirmLabel={t("confirm")}
        cancelLabel={t("cancel")}
        closeLabel={t("close")}
        returnFocusRef={confirmTriggerRef}
        onConfirm={() => pushToast(t("toastSuccess"), "success")}
        onClose={() => setConfirmOpen(false)}
      />
    </AppChrome>
  );
}
