import { useCallback, useEffect, useState } from "react";
import QRCode from "qrcode";
import { AppChrome } from "@/app/AppChrome";
import { useLocale } from "@/locale/LocaleContext";
import { formatDateTime, formatPriceToman } from "@/locale/format";
import { Button } from "@/ui/Button";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { Skeleton } from "@/ui/Skeleton";
import { useToast } from "@/ui/Toast";
import { Input } from "@/ui/Input";
import { Dialog } from "@/ui/Dialog";
import { staffGet, staffMutate, type ApiError } from "@/api/client";
import type { AdminCategory, AdminProduct } from "@/types/catalog";
import { CatalogPanel } from "./CatalogPanel";

type Tab =
  | "dashboard"
  | "catalog"
  | "tables"
  | "orders"
  | "reviews"
  | "settings";

type AdminOrder = {
  id: number;
  public_code: string;
  status: string;
  payment_status: string;
  total_toman: number;
  version: number;
  table_id?: number;
  table_label?: string;
  table_label_snapshot?: string;
  note?: string | null;
  created_at?: string;
  items?: Array<{
    name_fa: string;
    name_en: string | null;
    quantity: number;
    note: string | null;
    unit_price_toman: number;
    line_total_toman: number;
  }>;
  events?: Array<{
    id: number;
    type: string;
    from_state: string | null;
    to_state: string | null;
    created_at: string;
  }>;
};

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

function orderTableLabel(o: AdminOrder): string {
  return o.table_label || o.table_label_snapshot || "—";
}

type AdminTable = {
  id: number;
  label: string;
  active: boolean;
  sort_order: number;
};

type ReviewRow = {
  id: number;
  rating: number;
  body: string | null;
  status: string;
  created_at: string;
  table_label?: string | null;
};

type SettleMethod = "cash" | "card_terminal" | "other";

export function AdminApp() {
  const { locale, t } = useLocale();
  const { pushToast } = useToast();
  const [tab, setTab] = useState<Tab>("dashboard");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [summary, setSummary] = useState<Record<string, unknown> | null>(null);
  const [products, setProducts] = useState<AdminProduct[]>([]);
  const [categories, setCategories] = useState<AdminCategory[]>([]);
  const [tables, setTables] = useState<AdminTable[]>([]);
  const [orders, setOrders] = useState<AdminOrder[]>([]);
  const [reviews, setReviews] = useState<ReviewRow[]>([]);
  const [settings, setSettings] = useState<Record<string, unknown> | null>(null);
  const [newTableLabel, setNewTableLabel] = useState("");
  const [busy, setBusy] = useState(false);
  const [settleTarget, setSettleTarget] = useState<AdminOrder | null>(null);
  const [settleMethod, setSettleMethod] = useState<SettleMethod>("cash");
  const [rotateTarget, setRotateTarget] = useState<AdminTable | null>(null);
  const [orderDetail, setOrderDetail] = useState<AdminOrder | null>(null);
  const [orderPage, setOrderPage] = useState(1);
  const [orderStatus, setOrderStatus] = useState("");
  const [orderTableId, setOrderTableId] = useState("");
  const [orderFrom, setOrderFrom] = useState("");
  const [orderTo, setOrderTo] = useState("");
  const [reportFrom, setReportFrom] = useState(() => {
    const d = new Date();
    d.setHours(0, 0, 0, 0);
    return d.toISOString();
  });
  const [reportTo, setReportTo] = useState(() => new Date().toISOString());

  const loadTab = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      if (tab === "dashboard") {
        const q = new URLSearchParams({ from: reportFrom, to: reportTo });
        const res = await staffGet<Record<string, unknown>>(`admin/reports/summary?${q}`);
        setSummary(res.data);
      } else if (tab === "catalog") {
        const [p, c] = await Promise.all([
          staffGet<AdminProduct[]>("admin/products?per_page=100"),
          staffGet<AdminCategory[]>("admin/categories?per_page=100"),
        ]);
        setProducts(Array.isArray(p.data) ? p.data : []);
        setCategories(Array.isArray(c.data) ? c.data : []);
      } else if (tab === "tables") {
        const res = await staffGet<AdminTable[]>("admin/tables?per_page=100");
        setTables(Array.isArray(res.data) ? res.data : []);
      } else if (tab === "orders") {
        const q = new URLSearchParams({ per_page: "20", page: String(orderPage) });
        if (orderStatus) q.set("status", orderStatus);
        if (orderTableId) q.set("table_id", orderTableId);
        if (orderFrom) q.set("from", orderFrom);
        if (orderTo) q.set("to", orderTo);
        const res = await staffGet<AdminOrder[]>(`admin/orders?${q}`);
        setOrders(Array.isArray(res.data) ? res.data : []);
      } else if (tab === "reviews") {
        const res = await staffGet<ReviewRow[]>("admin/reviews?per_page=50");
        setReviews(Array.isArray(res.data) ? res.data : []);
      } else if (tab === "settings") {
        const res = await staffGet<Record<string, unknown>>("admin/settings");
        setSettings(res.data);
      }
    } catch (e) {
      const err = e as ApiError;
      setError(err.message || err.code);
    } finally {
      setLoading(false);
    }
  }, [tab, reportFrom, reportTo, orderPage, orderStatus, orderTableId, orderFrom, orderTo]);

  useEffect(() => {
    void loadTab();
  }, [loadTab]);

  async function createTable() {
    if (!newTableLabel.trim()) return;
    setBusy(true);
    try {
      await staffMutate("admin/tables", "POST", { label: newTableLabel.trim() });
      setNewTableLabel("");
      pushToast(locale === "fa" ? "میز اضافه شد" : "Table added", "success");
      await loadTab();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function confirmRotate() {
    if (!rotateTarget) return;
    setBusy(true);
    try {
      // rotate_token also revokes sessions server-side
      await staffMutate(`admin/tables/${rotateTarget.id}/rotate-token`, "POST", {});
      pushToast(
        locale === "fa"
          ? "توکن چرخید و نشست‌ها باطل شدند"
          : "Token rotated and sessions revoked",
        "success",
      );
      setRotateTarget(null);
      await loadTab();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function archiveTable(id: number) {
    setBusy(true);
    try {
      await staffMutate(`admin/tables/${id}`, "DELETE", {});
      pushToast(locale === "fa" ? "میز بایگانی شد" : "Table archived", "success");
      await loadTab();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function openOrderDetail(id: number) {
    setBusy(true);
    try {
      const res = await staffGet<AdminOrder>(`admin/orders/${id}`);
      setOrderDetail(res.data);
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function printQr(id: number) {
    // Open window synchronously to avoid popup blockers; write after await.
    const w = window.open("about:blank", "cafe24-qr-print", "width=480,height=720");
    if (!w) {
      pushToast(locale === "fa" ? "پاپ‌آپ مسدود شد" : "Popup blocked", "danger");
      return;
    }
    try {
      w.document.write(
        `<!doctype html><html><body style="font-family:system-ui;padding:24px;text-align:center">${
          locale === "fa" ? "در حال آماده‌سازی…" : "Preparing…"
        }</body></html>`,
      );
      const res = await staffGet<{ url: string; label: string }>(`admin/tables/${id}/qr-payload`);
      const url = escapeHtml(res.data.url);
      const label = escapeHtml(res.data.label);
      const dataUrl = await QRCode.toDataURL(res.data.url, {
        width: 280,
        margin: 4,
        errorCorrectionLevel: "M",
      });
      const title = locale === "fa" ? "چاپ QR میز" : "Print table QR";
      const hint =
        locale === "fa"
          ? "این برگه فقط برای چاپ کارکنان است. توکن را در کانال عمومی نفرستید."
          : "Staff print sheet only. Do not share the token on public channels.";
      w.document.open();
      w.document.write(`<!doctype html><html lang="${locale}" dir="${locale === "fa" ? "rtl" : "ltr"}"><head><meta charset="utf-8"/><title>${escapeHtml(title)} ${label}</title>
<style>
@font-face{font-family:"Yekan Bakh";src:local("Yekan Bakh")}
body{font-family:"Yekan Bakh",Tahoma,sans-serif;padding:24px;text-align:center;color:#111}
img{width:280px;height:280px}
.url{word-break:break-all;font-size:11px;margin-top:12px;max-width:36rem;margin-inline:auto}
@media print{button{display:none}}
@page{size:A4;margin:16mm}
</style></head><body>
<h1>${label}</h1>
<p>${locale === "fa" ? "اسکن برای منوی میز" : "Scan for table menu"}</p>
<img alt="QR" src="${dataUrl}" width="280" height="280" />
<p class="url">${url}</p>
<p>${hint}</p>
<button type="button" onclick="window.print()">${locale === "fa" ? "چاپ" : "Print"}</button>
</body></html>`);
      w.document.close();
    } catch (e) {
      const err = e as ApiError;
      try {
        w.close();
      } catch {
        /* ignore */
      }
      pushToast(err.message || err.code, "danger");
    }
  }

  async function confirmSettle() {
    if (!settleTarget) return;
    setBusy(true);
    try {
      await staffMutate(`admin/orders/${settleTarget.id}/settle`, "POST", {
        method: settleMethod,
        version: settleTarget.version,
      });
      pushToast(locale === "fa" ? "تسویه شد" : "Settled", "success");
      setSettleTarget(null);
      await loadTab();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function moderateReview(id: number, status: string) {
    setBusy(true);
    try {
      await staffMutate(`admin/reviews/${id}`, "PATCH", { status });
      await loadTab();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function saveSettings() {
    if (!settings) return;
    setBusy(true);
    try {
      await staffMutate("admin/settings", "PATCH", settings);
      pushToast(locale === "fa" ? "تنظیمات ذخیره شد" : "Settings saved", "success");
      await loadTab();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  const tabs: { id: Tab; fa: string; en: string }[] = [
    { id: "dashboard", fa: "آمار", en: "Dashboard" },
    { id: "catalog", fa: "کاتالوگ", en: "Catalog" },
    { id: "tables", fa: "میز و QR", en: "Tables" },
    { id: "orders", fa: "سفارش و تسویه", en: "Orders" },
    { id: "reviews", fa: "نظرات", en: "Reviews" },
    { id: "settings", fa: "تنظیمات", en: "Settings" },
  ];

  return (
    <AppChrome
      title={t("entryAdmin")}
      subtitle={locale === "fa" ? "مدیریت سالن" : "Hall management"}
    >
      <nav className="c24-panel-nav" aria-label={locale === "fa" ? "مدیریت" : "Admin"}>
        {tabs.map((item) => (
          <Button
            key={item.id}
            variant={tab === item.id ? "primary" : "secondary"}
            onClick={() => setTab(item.id)}
          >
            {locale === "fa" ? item.fa : item.en}
          </Button>
        ))}
      </nav>

      {loading ? <Skeleton lines={5} block /> : null}
      {error ? (
        <ErrorState
          title={t("errorTitle")}
          body={error}
          action={<Button onClick={() => void loadTab()}>{t("retry")}</Button>}
        />
      ) : null}

      {!loading && !error && tab === "dashboard" ? (
        <section className="c24-stack">
          <h2 className="c24-section-title">
            {locale === "fa" ? "خلاصه فروش تسویه‌شده" : "Settled sales summary"}
          </h2>
          <div className="c24-row">
            <Input
              label={locale === "fa" ? "از (ISO)" : "From (ISO)"}
              value={reportFrom}
              onChange={(e) => setReportFrom(e.target.value)}
            />
            <Input
              label={locale === "fa" ? "تا (ISO)" : "To (ISO)"}
              value={reportTo}
              onChange={(e) => setReportTo(e.target.value)}
            />
            <Button variant="secondary" onClick={() => void loadTab()}>
              {t("retry")}
            </Button>
          </div>
          {summary ? (
            <div className="c24-row">
              <p>
                <strong>{locale === "fa" ? "فروش تسویه" : "Settled sales"}:</strong>{" "}
                {formatPriceToman(locale, Number(summary.settled_sales_toman ?? summary.total_toman ?? 0))}
              </p>
              <p>
                <strong>{locale === "fa" ? "تعداد تسویه" : "Settlements"}:</strong>{" "}
                {String(summary.settled_count ?? summary.settlement_count ?? "—")}
              </p>
            </div>
          ) : (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          )}
          {summary ? (
            <pre className="c24-lab-note" style={{ whiteSpace: "pre-wrap" }}>
              {JSON.stringify(summary, null, 2)}
            </pre>
          ) : null}
          <p className="c24-muted">
            {locale === "fa"
              ? "گزارش فقط بر اساس تسویه واقعی است، نه ثبت سفارش."
              : "Reports use settled sales, not mere order placement."}
          </p>
        </section>
      ) : null}

      {!loading && !error && tab === "catalog" ? (
        <CatalogPanel
          products={products}
          categories={categories}
          busy={busy}
          setBusy={setBusy}
          onReload={loadTab}
        />
      ) : null}

      {!loading && !error && tab === "tables" ? (
        <section className="c24-stack">
          <div className="c24-row">
            <Input
              label={locale === "fa" ? "برچسب میز" : "Table label"}
              value={newTableLabel}
              onChange={(e) => setNewTableLabel(e.target.value)}
            />
            <Button loading={busy} onClick={() => void createTable()}>
              {locale === "fa" ? "افزودن میز" : "Add table"}
            </Button>
          </div>
          {tables.length === 0 ? (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          ) : (
            <table className="c24-table">
              <thead>
                <tr>
                  <th>{locale === "fa" ? "برچسب" : "Label"}</th>
                  <th>{locale === "fa" ? "فعال" : "Active"}</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {tables.map((tbl) => (
                  <tr key={tbl.id}>
                    <td>{tbl.label}</td>
                    <td>{tbl.active ? "✓" : "—"}</td>
                    <td className="c24-row">
                      <Button variant="secondary" onClick={() => void printQr(tbl.id)}>
                        {locale === "fa" ? "چاپ QR" : "Print QR"}
                      </Button>
                      <Button variant="ghost" onClick={() => setRotateTarget(tbl)}>
                        {locale === "fa" ? "چرخش توکن" : "Rotate"}
                      </Button>
                      {tbl.active ? (
                        <Button variant="danger" loading={busy} onClick={() => void archiveTable(tbl.id)}>
                          {locale === "fa" ? "بایگانی" : "Archive"}
                        </Button>
                      ) : null}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </section>
      ) : null}

      {!loading && !error && tab === "orders" ? (
        <section className="c24-stack">
          <div className="c24-row">
            <label className="c24-field">
              <span className="c24-field__label">{locale === "fa" ? "وضعیت" : "Status"}</span>
              <select
                className="c24-input"
                value={orderStatus}
                onChange={(e) => {
                  setOrderPage(1);
                  setOrderStatus(e.target.value);
                }}
              >
                <option value="">{locale === "fa" ? "همه" : "All"}</option>
                <option value="submitted">submitted</option>
                <option value="accepted">accepted</option>
                <option value="preparing">preparing</option>
                <option value="served">served</option>
                <option value="cancelled">cancelled</option>
              </select>
            </label>
            <Input
              label={locale === "fa" ? "شناسه میز" : "Table id"}
              value={orderTableId}
              onChange={(e) => {
                setOrderPage(1);
                setOrderTableId(e.target.value);
              }}
            />
            <Input
              label={locale === "fa" ? "از (ISO)" : "From (ISO)"}
              value={orderFrom}
              onChange={(e) => {
                setOrderPage(1);
                setOrderFrom(e.target.value);
              }}
            />
            <Input
              label={locale === "fa" ? "تا (ISO)" : "To (ISO)"}
              value={orderTo}
              onChange={(e) => {
                setOrderPage(1);
                setOrderTo(e.target.value);
              }}
            />
          </div>
          {orders.length === 0 ? (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          ) : (
            <table className="c24-table">
              <thead>
                <tr>
                  <th>{locale === "fa" ? "کد" : "Code"}</th>
                  <th>{locale === "fa" ? "میز" : "Table"}</th>
                  <th>{locale === "fa" ? "وضعیت" : "Status"}</th>
                  <th>{locale === "fa" ? "مبلغ" : "Total"}</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {orders.map((o) => (
                  <tr key={o.id}>
                    <td>
                      <button type="button" className="c24-linkish" onClick={() => void openOrderDetail(o.id)}>
                        {o.public_code}
                      </button>
                    </td>
                    <td>{orderTableLabel(o)}</td>
                    <td>
                      {o.status} / {o.payment_status}
                    </td>
                    <td>{formatPriceToman(locale, o.total_toman)}</td>
                    <td className="c24-row">
                      <Button variant="secondary" onClick={() => void openOrderDetail(o.id)}>
                        {locale === "fa" ? "جزئیات" : "Detail"}
                      </Button>
                      {o.status === "served" && o.payment_status === "unpaid" ? (
                        <Button
                          loading={busy}
                          onClick={() => {
                            setSettleMethod("cash");
                            setSettleTarget(o);
                          }}
                        >
                          {locale === "fa" ? "تسویه" : "Settle"}
                        </Button>
                      ) : null}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          <div className="c24-row">
            <Button
              variant="secondary"
              disabled={orderPage <= 1}
              onClick={() => setOrderPage((p) => Math.max(1, p - 1))}
            >
              {locale === "fa" ? "قبلی" : "Prev"}
            </Button>
            <span className="c24-muted">
              {locale === "fa" ? `صفحه ${orderPage}` : `Page ${orderPage}`}
            </span>
            <Button variant="secondary" onClick={() => setOrderPage((p) => p + 1)}>
              {locale === "fa" ? "بعدی" : "Next"}
            </Button>
          </div>
        </section>
      ) : null}

      {!loading && !error && tab === "reviews" ? (
        <section className="c24-stack">
          {reviews.length === 0 ? (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          ) : (
            <ul className="c24-cart-list">
              {reviews.map((r) => (
                <li key={r.id} className="c24-cart-row">
                  <div>
                    <strong>{r.rating}/5</strong>
                    <p className="c24-muted">
                      {r.table_label || "—"} ·{" "}
                      {formatDateTime(locale, new Date(r.created_at))} · {r.status}
                    </p>
                    <p>{r.body || "—"}</p>
                  </div>
                  <div className="c24-row">
                    <Button variant="secondary" onClick={() => void moderateReview(r.id, "approved")}>
                      {locale === "fa" ? "تأیید" : "Approve"}
                    </Button>
                    <Button variant="danger" onClick={() => void moderateReview(r.id, "rejected")}>
                      {locale === "fa" ? "رد" : "Reject"}
                    </Button>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </section>
      ) : null}

      {!loading && !error && tab === "settings" && settings ? (
        <section className="c24-stack">
          <Input
            label={locale === "fa" ? "نام فارسی" : "Brand FA"}
            value={String(settings.brand_name_fa ?? "")}
            onChange={(e) => setSettings((s) => ({ ...(s ?? {}), brand_name_fa: e.target.value }))}
          />
          <Input
            label={locale === "fa" ? "نام انگلیسی" : "Brand EN"}
            value={String(settings.brand_name_en ?? "")}
            onChange={(e) => setSettings((s) => ({ ...(s ?? {}), brand_name_en: e.target.value }))}
          />
          <label className="c24-field">
            <span className="c24-field__label">{locale === "fa" ? "کافه باز است" : "Cafe open"}</span>
            <input
              type="checkbox"
              checked={Boolean(settings.open ?? true)}
              onChange={(e) => setSettings((s) => ({ ...(s ?? {}), open: e.target.checked }))}
            />
          </label>
          <Button loading={busy} onClick={() => void saveSettings()}>
            {t("save")}
          </Button>
        </section>
      ) : null}

      <Dialog
        open={Boolean(settleTarget)}
        title={locale === "fa" ? "ثبت تسویه حضوری" : "Record in-hall settlement"}
        closeLabel={t("close")}
        onClose={() => setSettleTarget(null)}
        actions={
          <>
            <Button variant="secondary" onClick={() => setSettleTarget(null)}>
              {locale === "fa" ? "لغو" : "Cancel"}
            </Button>
            <Button loading={busy} onClick={() => void confirmSettle()}>
              {locale === "fa" ? "دریافت حضوری ثبت شود" : "Confirm in-person receipt"}
            </Button>
          </>
        }
      >
        {settleTarget ? (
          <div className="c24-stack">
            <p>
              <strong>{settleTarget.public_code}</strong> · {orderTableLabel(settleTarget)}
            </p>
            <p>
              {locale === "fa" ? "مبلغ قطعی (غیرقابل ویرایش):" : "Exact amount (read-only):"}{" "}
              <strong>{formatPriceToman(locale, settleTarget.total_toman)}</strong>
            </p>
            <fieldset className="c24-stack">
              <legend>{locale === "fa" ? "روش پرداخت" : "Payment method"}</legend>
              {(
                [
                  ["cash", locale === "fa" ? "نقد" : "Cash"],
                  ["card_terminal", locale === "fa" ? "کارت‌خوان" : "Card terminal"],
                  ["other", locale === "fa" ? "سایر" : "Other"],
                ] as const
              ).map(([value, label]) => (
                <label key={value} className="c24-row">
                  <input
                    type="radio"
                    name="settle-method"
                    checked={settleMethod === value}
                    onChange={() => setSettleMethod(value)}
                  />
                  {label}
                </label>
              ))}
            </fieldset>
          </div>
        ) : null}
      </Dialog>

      <Dialog
        open={Boolean(rotateTarget)}
        title={locale === "fa" ? "چرخش توکن QR" : "Rotate QR token"}
        closeLabel={t("close")}
        onClose={() => setRotateTarget(null)}
        actions={
          <>
            <Button variant="secondary" onClick={() => setRotateTarget(null)}>
              {locale === "fa" ? "لغو" : "Cancel"}
            </Button>
            <Button variant="danger" loading={busy} onClick={() => void confirmRotate()}>
              {locale === "fa" ? "تأیید چرخش و ابطال نشست‌ها" : "Confirm rotate & revoke"}
            </Button>
          </>
        }
      >
        {rotateTarget ? (
          <p>
            {locale === "fa"
              ? `میز «${rotateTarget.label}»: QR قبلی بی‌اعتبار می‌شود و همه نشست‌های فعال این میز باطل می‌شوند. برگه‌های چاپی قدیمی دیگر کار نمی‌کنند.`
              : `Table “${rotateTarget.label}”: the previous QR becomes invalid and all active sessions for this table are revoked. Old printed sheets will stop working.`}
          </p>
        ) : null}
      </Dialog>

      <Dialog
        open={Boolean(orderDetail)}
        title={
          orderDetail
            ? `${orderDetail.public_code} · ${orderTableLabel(orderDetail)}`
            : locale === "fa"
              ? "جزئیات سفارش"
              : "Order detail"
        }
        closeLabel={t("close")}
        onClose={() => setOrderDetail(null)}
        variant="sheet"
        actions={
          orderDetail && orderDetail.status === "served" && orderDetail.payment_status === "unpaid" ? (
            <Button
              onClick={() => {
                setSettleMethod("cash");
                setSettleTarget(orderDetail);
              }}
            >
              {locale === "fa" ? "تسویه" : "Settle"}
            </Button>
          ) : null
        }
      >
        {orderDetail ? (
          <div className="c24-stack">
            <p className="c24-muted">
              {orderDetail.status} / {orderDetail.payment_status} ·{" "}
              {formatPriceToman(locale, orderDetail.total_toman)}
              {orderDetail.created_at
                ? ` · ${formatDateTime(locale, new Date(orderDetail.created_at))}`
                : ""}
            </p>
            {orderDetail.note ? (
              <p>
                {locale === "fa" ? "یادداشت:" : "Note:"} {orderDetail.note}
              </p>
            ) : null}
            <ul className="c24-cart-list">
              {(orderDetail.items ?? []).map((it, idx) => (
                <li key={`${it.name_fa}-${idx}`} className="c24-cart-row">
                  <div>
                    <strong>{locale === "fa" ? it.name_fa : it.name_en || it.name_fa}</strong>
                    <p className="c24-muted">
                      ×{it.quantity} · {formatPriceToman(locale, it.line_total_toman)}
                    </p>
                    {it.note ? <p>{it.note}</p> : null}
                  </div>
                </li>
              ))}
            </ul>
            <h3 className="c24-section-title">{locale === "fa" ? "جدول زمانی" : "Timeline"}</h3>
            <ul className="c24-cart-list">
              {(orderDetail.events ?? []).map((ev) => (
                <li key={ev.id} className="c24-muted">
                  {ev.type}: {ev.from_state ?? "—"} → {ev.to_state ?? "—"} ·{" "}
                  {formatDateTime(locale, new Date(ev.created_at))}
                </li>
              ))}
            </ul>
          </div>
        ) : null}
      </Dialog>
    </AppChrome>
  );
}
