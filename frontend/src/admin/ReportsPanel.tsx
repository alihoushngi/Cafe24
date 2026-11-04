import { PersianDateInput } from "@/ui/PersianDateInput";
import { useCallback, useEffect, useMemo, useState } from "react";
import { useLocale } from "@/locale/LocaleContext";
import { formatNumber, formatPriceToman, utcToTehranInput, tehranInputToUtc } from "@/locale/format";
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
  const [from, setFrom] = useState(utcToTehranInput(initial.from));
  const [to, setTo] = useState(utcToTehranInput(initial.to));
  const [tableId, setTableId] = useState("");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [summary, setSummary] = useState<Summary | null>(null);
  const [products, setProducts] = useState<ProductsReport | null>(null);
  const [hourly, setHourly] = useState<HourlyRow[]>([]);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const q = new URLSearchParams({ from: tehranInputToUtc(from), to: tehranInputToUtc(to) });
      if (tableId) q.set("table_id", tableId);
      const [s, p, h] = await Promise.all([
        staffGet<Summary>(`admin/reports/summary?${q}`),
        staffGet<ProductsReport>(`admin/reports/products?${q}`),
        staffGet<HourlyRow[]>(`admin/reports/hourly?${q}`),
      ]);
      setSummary(s.data);
      setProducts(p.data);
      setHourly(Array.isArray(h.data) ? h.data : []);
    } catch (e) {
      const err = e as ApiError;
      setError(err.message || err.code);
    } finally {
      setLoading(false);
    }
  }, [from, to, tableId]);

  useEffect(() => {
    void load();
  }, [load]);

  async function downloadCsv(type: "summary" | "products" | "hourly") {
    try {
      const q = new URLSearchParams({ from: tehranInputToUtc(from), to: tehranInputToUtc(to), type });
      if (tableId) q.set("table_id", tableId);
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
      <div className="c24-row">
        <PersianDateInput
          label={locale === "fa" ? "از (شمسی، تهران)" : "From (Persian, Tehran)"}

          value={from}
          onChange={(value) => setFrom(value)}
        />
        <PersianDateInput
          label={locale === "fa" ? "تا (شمسی، تهران)" : "To (Persian, Tehran)"}

          value={to}
          onChange={(value) => setTo(value)}
        />
        {window.cafe24Bootstrap?.capabilities?.includes("c24_manage_tables") ? <label className="c24-field">
          <span className="c24-field__label">{locale === "fa" ? "میز" : "Table"}</span>
          <select className="c24-input" value={tableId} onChange={(e) => setTableId(e.target.value)}>
            <option value="">{locale === "fa" ? "همه میزها" : "All tables"}</option>
            {tables.map((tbl) => (
              <option key={tbl.id} value={String(tbl.id)}>
                {tbl.label}
              </option>
            ))}
          </select>
        </label> : <Input label={locale === "fa" ? "شناسه میز (خالی: همه)" : "Table ID (empty: all)"} type="number" min="1" value={tableId} onChange={e => setTableId(e.target.value)} />}
        <Button variant="secondary" onClick={() => void load()}>
          {t("retry")}
        </Button>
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
          action={<Button onClick={() => void load()}>{t("retry")}</Button>}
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
                      style={{
                        height: "0.75rem",
                        width: `${Math.max(4, (row.count / maxHourly) * 100)}%`,
                        background: "var(--color-primary)", borderRadius: "8px",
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
