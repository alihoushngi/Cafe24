import { PersianCalendarField } from "@/ui/PersianCalendarField";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useLocale } from "@/locale/LocaleContext";
import { formatNumber, formatPriceToman, utcToTehranInput, tehranInputToUtc } from "@/locale/format";
import { tehranInputToPersian } from "@/locale/persianDate";
import { Button } from "@/ui/Button";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { Input } from "@/ui/Input";
import { Skeleton } from "@/ui/Skeleton";
import { useToast } from "@/ui/Toast";
import { apiUrl, staffGet, type ApiError } from "@/api/client";

type Summary = {
  order_count: number;
  item_count: number;
  ordered_total_toman: number;
  settled_sales_toman: number;
  settled_count: number;
  definitions?: Record<string, string>;
};

type ProductBucket = {
  product_id: number;
  name_fa: string;
  quantity: number;
};

type ProductsReport = {
  popular: ProductBucket[];
  least: ProductBucket[];
};

type HourlyRow = { day: string; hour: number; count: number };

type FilterSnapshot = {
  from: string;
  to: string;
  tableId: string;
};

type Props = {
  tables: Array<{ id: number; label: string }>;
};

function tehranTodayRange(): { from: string; to: string } {
  const now = new Date();
  const fmt = new Intl.DateTimeFormat("en-CA", {
    timeZone: "Asia/Tehran",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  });
  const day = fmt.format(now); // YYYY-MM-DD
  const startLocal = new Date(`${day}T00:00:00+03:30`);
  const endLocal = new Date(startLocal.getTime() + 24 * 60 * 60 * 1000);
  return { from: startLocal.toISOString(), to: endLocal.toISOString() };
}

export function ReportsPanel({ tables }: Props) {
  const { locale, t } = useLocale();
  const { pushToast } = useToast();
  const initial = useMemo(() => tehranTodayRange(), []);
  const initialFrom = utcToTehranInput(initial.from);
  const initialTo = utcToTehranInput(initial.to);
  const [draftFrom, setDraftFrom] = useState(initialFrom);
  const [draftTo, setDraftTo] = useState(initialTo);
  const [draftTableId, setDraftTableId] = useState("");
  const [appliedFrom, setAppliedFrom] = useState(initialFrom);
  const [appliedTo, setAppliedTo] = useState(initialTo);
  const [appliedTableId, setAppliedTableId] = useState("");
  const [rangeError, setRangeError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [summary, setSummary] = useState<Summary | null>(null);
  const [products, setProducts] = useState<ProductsReport | null>(null);
  const [hourly, setHourly] = useState<HourlyRow[]>([]);
  const requestSeq = useRef(0);
  const appliedRef = useRef<FilterSnapshot>({ from: initialFrom, to: initialTo, tableId: "" });
  /** Last requested filter set (may be unapplied on failure); used only for Retry. */
  const attemptRef = useRef<FilterSnapshot>({ from: initialFrom, to: initialTo, tableId: "" });

  const draftDirty =
    draftFrom !== appliedFrom || draftTo !== appliedTo || draftTableId !== appliedTableId;

  const load = useCallback(async (fromInput: string, toInput: string, tableInput: string) => {
    const seq = ++requestSeq.current;
    attemptRef.current = { from: fromInput, to: toInput, tableId: tableInput };
    setLoading(true);
    setError(null);
    try {
      const fromUtc = tehranInputToUtc(fromInput);
      const toUtc = tehranInputToUtc(toInput);
      const q = new URLSearchParams({ from: fromUtc, to: toUtc });
      if (tableInput) q.set("table_id", tableInput);
      const [s, p, h] = await Promise.all([
        staffGet<Summary>(`admin/reports/summary?${q}`),
        staffGet<ProductsReport>(`admin/reports/products?${q}`),
        staffGet<HourlyRow[]>(`admin/reports/hourly?${q}`),
      ]);
      if (seq !== requestSeq.current) return;
      setSummary(s.data);
      setProducts(p.data);
      setHourly(Array.isArray(h.data) ? h.data : []);
      setAppliedFrom(fromInput);
      setAppliedTo(toInput);
      setAppliedTableId(tableInput);
      appliedRef.current = { from: fromInput, to: toInput, tableId: tableInput };
    } catch (e) {
      if (seq !== requestSeq.current) return;
      const err = e as ApiError;
      setError(err.message || err.code);
    } finally {
      if (seq === requestSeq.current) setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load(appliedRef.current.from, appliedRef.current.to, appliedRef.current.tableId);
  }, [load]);

  function applyFilters() {
    const fromUtc = tehranInputToUtc(draftFrom);
    const toUtc = tehranInputToUtc(draftTo);
    if (!fromUtc || !toUtc) {
      setRangeError(locale === "fa" ? "تاریخ یا ساعت نامعتبر است" : "Invalid date or time");
      return;
    }
    if (Date.parse(fromUtc) >= Date.parse(toUtc)) {
      setRangeError(locale === "fa" ? "بازه وارونه است؛ «از» باید قبل از «تا» باشد" : "Reversed range: from must be before to");
      return;
    }
    setRangeError(null);
    void load(draftFrom, draftTo, draftTableId);
  }

  function onTableDraftChange(next: string) {
    setDraftTableId(next);
    // Immediate table filtering uses the last successful date range only.
    // Draft dates stay unapplied until «نمایش آمار در این تاریخ».
    void load(appliedFrom, appliedTo, next);
  }

  async function downloadCsv(type: "summary" | "products" | "hourly") {
    try {
      const q = new URLSearchParams({
        from: tehranInputToUtc(appliedFrom),
        to: tehranInputToUtc(appliedTo),
        type,
      });
      if (appliedTableId) q.set("table_id", appliedTableId);
      const nonce = window.cafe24Bootstrap?.nonce ?? "";
      const res = await fetch(apiUrl(`admin/reports/export?${q}`), {
        credentials: "same-origin",
        headers: {
          "X-WP-Nonce": nonce,
          Accept: "text/csv",
        },
      });
      if (!res.ok) {
        throw new Error(`export ${res.status}`);
      }
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = `cafe24-${type}.csv`;
      a.click();
      URL.revokeObjectURL(url);
      pushToast(locale === "fa" ? "CSV دریافت شد" : "CSV downloaded", "success");
    } catch (e) {
      const err = e as Error;
      pushToast(err.message || "export failed", "danger");
    }
  }

  const appliedTableLabel = appliedTableId
    ? tables.find((tbl) => String(tbl.id) === appliedTableId)?.label ?? appliedTableId
    : locale === "fa" ? "همه میزها" : "All tables";
  const draftTableLabel = draftTableId
    ? tables.find((tbl) => String(tbl.id) === draftTableId)?.label ?? draftTableId
    : locale === "fa" ? "همه میزها" : "All tables";
  const maxHourly = Math.max(1, ...hourly.map((h) => h.count));

  return (
    <section className="c24-stack">
      <h2 className="c24-section-title">
        {locale === "fa" ? "گزارش فروش و سفارش" : "Sales and order reports"}
      </h2>
      <p className="c24-muted">
        {locale === "fa"
          ? "بازه از نیمه‌شب تهران (از شامل، تا غیرشامل). فروش فقط از تسویه؛ محبوبیت فقط سفارش‌های سروشده."
          : "Range uses Tehran midnight (from inclusive, to exclusive). Sales from settlements only; popularity from served orders."}
      </p>
      <div className="c24-stack c24-report-filters">
        <PersianCalendarField
          label={locale === "fa" ? "از تاریخ (شمسی، تهران)" : "From date (Persian, Tehran)"}
          timeLabel={locale === "fa" ? "ساعت شروع" : "Start time"}
          value={draftFrom}
          onChange={setDraftFrom}
        />
        <PersianCalendarField
          label={locale === "fa" ? "تا تاریخ (شمسی، تهران)" : "To date (Persian, Tehran)"}
          timeLabel={locale === "fa" ? "ساعت پایان" : "End time"}
          value={draftTo}
          onChange={setDraftTo}
        />
        {window.cafe24Bootstrap?.capabilities?.includes("c24_manage_tables") ? <label className="c24-field">
          <span className="c24-field__label">{locale === "fa" ? "میز" : "Table"}</span>
          <select
            className="c24-input"
            value={draftTableId}
            data-applied-table={appliedTableId}
            onChange={(e) => onTableDraftChange(e.target.value)}
          >
            <option value="">{locale === "fa" ? "همه میزها" : "All tables"}</option>
            {tables.map((tbl) => (
              <option key={tbl.id} value={String(tbl.id)}>
                {tbl.label}
              </option>
            ))}
          </select>
        </label> : <Input
          label={locale === "fa" ? "شناسه میز (خالی: همه)" : "Table ID (empty: all)"}
          type="number"
          min="1"
          value={draftTableId}
          onChange={(e) => onTableDraftChange(e.target.value)}
        />}
        <Button onClick={applyFilters}>نمایش آمار در این تاریخ</Button>
        {rangeError ? <p role="alert">{rangeError}</p> : null}
        <p className="c24-muted" role="status">
          {locale === "fa" ? "بازه نمایش‌داده‌شده: " : "Displayed range: "}
          {tehranInputToPersian(appliedFrom)} — {tehranInputToPersian(appliedTo)}
          {" · "}
          {locale === "fa" ? "میز: " : "Table: "}
          <span data-applied-table-label>{appliedTableLabel}</span>
          {draftDirty ? (locale === "fa" ? ` (پیش‌نویس اعمال نشده: ${draftTableLabel})` : ` (unapplied draft: ${draftTableLabel})`) : ""}
        </p>
      </div>
      <div className="c24-row">
        <Button variant="secondary" onClick={() => void downloadCsv("summary")}>
          خروجی CSV خلاصه
        </Button>
        <Button variant="secondary" onClick={() => void downloadCsv("products")}>
          خروجی CSV محصولات
        </Button>
        <Button variant="secondary" onClick={() => void downloadCsv("hourly")}>
          خروجی CSV ساعتی
        </Button>
      </div>

      {loading && !summary ? <div role="status" aria-busy="true"><Skeleton lines={6} block /></div> : null}
      {error && !summary ? (
        <ErrorState
          title={t("errorTitle")}
          body={error}
          action={
            <Button
              onClick={() => void load(attemptRef.current.from, attemptRef.current.to, attemptRef.current.tableId)}
            >
              {t("retry")}
            </Button>
          }
        />
      ) : null}
      {error && summary ? <p className="c24-lab-note" role="status">{error}</p> : null}

      {summary ? (
        <div className="c24-metrics" role="group" aria-label={locale === "fa" ? "شاخص‌ها" : "KPIs"} aria-busy={loading || undefined}>
          <p>
            <strong>{locale === "fa" ? "فروش تسویه" : "Settled sales"}:</strong>{" "}
            {formatPriceToman(locale, summary.settled_sales_toman)}
          </p>
          <p>
            <strong>{locale === "fa" ? "تعداد تسویه" : "Settlements"}:</strong>{" "}
            {formatNumber(locale, summary.settled_count)}
          </p>
          <p>
            <strong>{locale === "fa" ? "سفارش (غیرلغو)" : "Orders (non-cancelled)"}:</strong>{" "}
            {formatNumber(locale, summary.order_count)}
          </p>
          <p>
            <strong>{locale === "fa" ? "مبلغ سفارش" : "Ordered total"}:</strong>{" "}
            {formatPriceToman(locale, summary.ordered_total_toman)}
          </p>
          <p>
            <strong>{locale === "fa" ? "اقلام سروشده" : "Served items"}:</strong>{" "}
            {formatNumber(locale, summary.item_count)}
          </p>
        </div>
      ) : null}

      {products ? (
        <div className="c24-stack" aria-busy={loading || undefined}>
          <h3 className="c24-section-title">
            {locale === "fa" ? "محبوب‌ترین (سروشده)" : "Most popular (served)"}
          </h3>
          {products.popular.length === 0 ? (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          ) : (
            <table className="c24-table">
              <thead>
                <tr>
                  <th>{locale === "fa" ? "محصول" : "Product"}</th>
                  <th>{locale === "fa" ? "تعداد" : "Qty"}</th>
                </tr>
              </thead>
              <tbody>
                {products.popular.slice(0, 15).map((row) => (
                  <tr key={`p-${row.product_id}`}>
                    <td>{row.name_fa}</td>
                    <td>{formatNumber(locale, row.quantity)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          <h3 className="c24-section-title">
            {locale === "fa" ? "کم‌سفارش فعال (با صفر)" : "Least ordered active (incl. zero)"}
          </h3>
          {products.least.length === 0 ? (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          ) : (
            <table className="c24-table">
              <thead>
                <tr>
                  <th>{locale === "fa" ? "محصول" : "Product"}</th>
                  <th>{locale === "fa" ? "تعداد" : "Qty"}</th>
                </tr>
              </thead>
              <tbody>
                {products.least.slice(0, 15).map((row) => (
                  <tr key={`l-${row.product_id}`}>
                    <td>{row.name_fa}</td>
                    <td>{formatNumber(locale, row.quantity)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      ) : null}

      {summary || products || hourly.length ? (
        <div className="c24-stack" aria-busy={loading || undefined}>
          <h3 className="c24-section-title">
            {locale === "fa" ? "ساعت پرتردد (تهران)" : "Busy hours (Tehran)"}
          </h3>
          {hourly.length === 0 ? (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          ) : (
            <>
              <div
                className="c24-stack"
                role="img"
                aria-label={locale === "fa" ? "نمودار ساعتی" : "Hourly chart"}
              >
                {hourly.map((row) => (
                  <div key={`${new Intl.DateTimeFormat("fa-IR-u-ca-persian", { dateStyle: "medium" }).format(new Date(`${row.day}T12:00:00+03:30`))}-${row.hour}`} className="c24-hourly-row">
                    <span className="c24-muted" style={{ minWidth: "7rem" }}>
                      {new Intl.DateTimeFormat("fa-IR-u-ca-persian", { dateStyle: "medium" }).format(new Date(`${row.day}T12:00:00+03:30`))} {formatNumber(locale, row.hour)}:00
                    </span>
                    <div
                      className="c24-hourly-bar"
                      style={{
                        width: `${Math.max(4, (row.count / maxHourly) * 100)}%`,
                      }}
                    />
                    <span>{formatNumber(locale, row.count)}</span>
                  </div>
                ))}
              </div>
              <table className="c24-table">
                <caption className="c24-muted">
                  {locale === "fa" ? "معادل متنی نمودار" : "Text equivalent of chart"}
                </caption>
                <thead>
                  <tr>
                    <th>{locale === "fa" ? "روز" : "Day"}</th>
                    <th>{locale === "fa" ? "ساعت" : "Hour"}</th>
                    <th>{locale === "fa" ? "تعداد" : "Count"}</th>
                  </tr>
                </thead>
                <tbody>
                  {hourly.map((row) => (
                    <tr key={`t-${new Intl.DateTimeFormat("fa-IR-u-ca-persian", { dateStyle: "medium" }).format(new Date(`${row.day}T12:00:00+03:30`))}-${row.hour}`}>
                      <td>{new Intl.DateTimeFormat("fa-IR-u-ca-persian", { dateStyle: "medium" }).format(new Date(`${row.day}T12:00:00+03:30`))}</td>
                      <td>{formatNumber(locale, row.hour)}</td>
                      <td>{formatNumber(locale, row.count)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </>
          )}
        </div>
      ) : null}
    </section>
  );
}
