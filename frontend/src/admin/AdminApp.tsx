import { useCallback, useEffect, useState } from "react";
import QRCode from "qrcode";
import { AppChrome } from "@/app/AppChrome";
import { useLocale } from "@/locale/LocaleContext";
import { formatDateTime, formatPriceToman, stateLabel, tehranInputToUtc } from "@/locale/format";
import { Button } from "@/ui/Button";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { Skeleton } from "@/ui/Skeleton";
import { useToast } from "@/ui/Toast";
import { Input } from "@/ui/Input";
import { Dialog } from "@/ui/Dialog";
import { staffGet, staffMutate, staffList, type ApiError } from "@/api/client";
import type { AdminCategory, AdminProduct } from "@/types/catalog";
import { CatalogPanel } from "./CatalogPanel";
import { ReportsPanel } from "./ReportsPanel";
import { StaffApp } from "@/staff/StaffApp";

type Tab =
  | "live"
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
  const can = (cap: string) => window.cafe24Bootstrap?.capabilities?.includes(cap) === true;
  const allowed: Record<Tab, boolean> = {
    live: can("c24_view_orders") || can("c24_handle_calls"),
    dashboard: can("c24_view_reports"), catalog: can("c24_manage_catalog"),
    tables: can("c24_manage_tables"), orders: can("c24_view_orders"),
    reviews: can("c24_moderate_reviews"), settings: can("c24_manage_settings"),
  };
  const [tab, setTab] = useState<Tab>(() => (Object.keys(allowed) as Tab[]).find(key => allowed[key]) ?? "live");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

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
  const [orderPages, setOrderPages] = useState(1);
  const [reviewPage, setReviewPage] = useState(1);
  const [reviewPages, setReviewPages] = useState(1);
  const [reviewStatus, setReviewStatus] = useState("");
  const [reviewTable, setReviewTable] = useState("");
  const [reviewFrom, setReviewFrom] = useState("");
  const [reviewTo, setReviewTo] = useState("");
  const [editTable, setEditTable] = useState<AdminTable | null>(null);
  const [sessionTable, setSessionTable] = useState<AdminTable | null>(null);
  const [tableSessions, setTableSessions] = useState<{ id: number; created_at: string; expires_at: string }[]>([]);
  const [orderStatus, setOrderStatus] = useState("");
  const [orderTableId, setOrderTableId] = useState("");
  const [orderFrom, setOrderFrom] = useState("");
  const [orderTo, setOrderTo] = useState("");

  const loadTab = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      if (tab === "dashboard") {
        // Reports remain usable when table management is revoked.
        setTables(window.cafe24Bootstrap?.capabilities?.includes("c24_manage_tables") ? await staffList<AdminTable>("admin/tables") : []);
      } else if (tab === "catalog") {
        const [p, c] = await Promise.all([
          staffList<AdminProduct>("admin/products"),
          staffList<AdminCategory>("admin/categories"),
        ]);
        setProducts(p);
        setCategories(c);
      } else if (tab === "tables") {
        const res = await staffList<AdminTable>("admin/tables");
        setTables(res);
      } else if (tab === "orders") {
        const q = new URLSearchParams({ per_page: "20", page: String(orderPage) });
        if (orderStatus) q.set("status", orderStatus);
        if (orderTableId) q.set("table_id", orderTableId);
        if (orderFrom) q.set("from", tehranInputToUtc(orderFrom));
        if (orderTo) q.set("to", tehranInputToUtc(orderTo));
        const res = await staffGet<AdminOrder[]>(`admin/orders?${q}`);
        setOrders(Array.isArray(res.data) ? res.data : []);
        setOrderPages(res.meta?.total_pages || 1);
      } else if (tab === "reviews") {
        const q = new URLSearchParams({ per_page: "20", page: String(reviewPage) });
        if (reviewStatus) q.set("status", reviewStatus);
        if (reviewTable) q.set("table_id", reviewTable);
        if (reviewFrom) q.set("from", tehranInputToUtc(reviewFrom));
        if (reviewTo) q.set("to", tehranInputToUtc(reviewTo));
        const res = await staffGet<ReviewRow[]>(`admin/reviews?${q}`);
        setReviewPages(res.meta?.total_pages || 1);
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
  }, [tab, orderPage, orderStatus, orderTableId, orderFrom, orderTo, reviewPage, reviewStatus, reviewTable, reviewFrom, reviewTo]);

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
    if (!window.confirm(locale === "fa" ? "میز غیرفعال شود؟ سفارش‌های گذشته حفظ می‌شوند." : "Deactivate this table? Past orders are retained.")) return;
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

  async function saveTable() {
    if (!editTable || !editTable.label.trim()) return;
    setBusy(true);
    try { await staffMutate(`admin/tables/${editTable.id}`, "PATCH", { label: editTable.label, active: editTable.active }); setEditTable(null); await loadTab(); }
    catch (e) { pushToast((e as ApiError).message, "danger"); }
    finally { setBusy(false); }
  }
  async function showSessions(table: AdminTable) {
    try { const res = await staffGet<typeof tableSessions>(`admin/tables/${table.id}/sessions`); setTableSessions(res.data); setSessionTable(table); }
    catch (e) { pushToast((e as ApiError).message, "danger"); }
  }
  async function revokeSession(id: number) {
    setBusy(true);
    try { await staffMutate(`admin/sessions/${id}/revoke`, "POST", {}); if (sessionTable) await showSessions(sessionTable); }
    catch (e) { pushToast((e as ApiError).message, "danger"); }
    finally { setBusy(false); }
  }
  async function downloadQr(table: AdminTable) {
    try {
      const res = await staffGet<{ url: string }>(`admin/tables/${table.id}/qr-payload`);
      const png = await QRCode.toDataURL(res.data.url, { width: 1024, margin: 4, errorCorrectionLevel: "M" });
      const a = document.createElement("a"); a.href = png; a.download = `cafe24-table-${table.id}.png`; a.click();
    } catch (e) { pushToast((e as ApiError).message, "danger"); }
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
@font-face{font-family:"Yekan Bakh";src:url("${new URL("../fonts/YekanBakh-Regular.woff2", import.meta.url).href}")}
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
      const settled = await staffMutate<{ order: AdminOrder }>(`admin/orders/${settleTarget.id}/settle`, "POST", {
        method: settleMethod,
        version: settleTarget.version,
      });
      pushToast(locale === "fa" ? "تسویه شد" : "Settled", "success");
      setSettleTarget(null);
      if (orderDetail?.id === settleTarget.id) setOrderDetail(settled.data.order);
      await loadTab();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function changeOrderStatus(status: string) {
    if (!orderDetail) return;
    if (status === "cancelled" && !window.confirm(locale === "fa" ? "سفارش لغو شود؟" : "Cancel this order?")) return;
    setBusy(true);
    try {
      const res = await staffMutate<AdminOrder>(`staff/orders/${orderDetail.id}/status`, "POST", { status, version: orderDetail.version });
      setOrderDetail(res.data);
      await loadTab();
    } catch (e) {
      pushToast((e as ApiError).message, "danger");
      try { setOrderDetail((await staffGet<AdminOrder>(`admin/orders/${orderDetail.id}`)).data); } catch { setOrderDetail(null); }
    } finally { setBusy(false); }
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
    { id: "live", fa: "سفارش‌ها و فراخوان‌های زنده", en: "Live orders & calls" },
    { id: "dashboard", fa: "آمار", en: "Dashboard" },
    { id: "catalog", fa: "کاتالوگ", en: "Catalog" },
    { id: "tables", fa: "میز و QR", en: "Tables" },
    { id: "orders", fa: "سفارش و تسویه", en: "Orders" },
    { id: "reviews", fa: "نظرات", en: "Reviews" },
    { id: "settings", fa: "تنظیمات", en: "Settings" },
  ];

  const nextOrderStatus = orderDetail ? ({ submitted: "accepted", accepted: "preparing", preparing: "served" } as Record<string, string>)[orderDetail.status] : undefined;

  return (
    <AppChrome compact
      title={t("entryAdmin")}
      subtitle={locale === "fa" ? "مدیریت سالن" : "Hall management"}
    >
      <nav className="c24-panel-nav c24-admin-nav" aria-label={locale === "fa" ? "مدیریت" : "Admin"}>
        <select className="c24-input c24-mobile-nav" aria-label={locale === "fa" ? "بخش‌های کافه" : "Cafe sections"} value={tab} onChange={e => setTab(e.target.value as Tab)}>
          {tabs.filter(item => allowed[item.id]).map(item => <option key={item.id} value={item.id}>{locale === "fa" ? item.fa : item.en}</option>)}
        </select>
        {tabs.filter(item => allowed[item.id]).map((item) => (
          <Button
            key={item.id}
            variant={tab === item.id ? "primary" : "secondary"}
            onClick={() => setTab(item.id)}
          >
            {locale === "fa" ? item.fa : item.en}
          </Button>
        ))}
      </nav>

      <div className="c24-row">
        {window.cafe24Bootstrap?.usersUrl && <a className="c24-linkish" href={window.cafe24Bootstrap.usersUrl}>{locale === "fa" ? "گارسون‌ها و دسترسی‌ها (ویرایش حساب)" : "Waiters & permissions (edit account)"}</a>}
        {window.cafe24Bootstrap?.logoutUrl && <a className="c24-linkish" href={window.cafe24Bootstrap.logoutUrl}>{locale === "fa" ? "خروج" : "Sign out"}</a>}
      </div>
      {allowed.live && <div hidden={tab !== "live"}><StaffApp embedded /></div>}
      {!Object.values(allowed).some(Boolean) && <p role="status">{locale === "fa" ? "دسترسی بخش‌های کافه برای این حساب غیرفعال است؛ با مدیر تماس بگیرید." : "Cafe access is disabled for this account. Contact the administrator."}</p>}
      {loading ? <Skeleton lines={5} block /> : null}
      {error ? (
        <ErrorState
          title={t("errorTitle")}
          body={error}
          action={<Button onClick={() => void loadTab()}>{t("retry")}</Button>}
        />
      ) : null}

      {!loading && !error && tab === "dashboard" ? <ReportsPanel tables={tables} /> : null}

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
                      <Button variant="ghost" onClick={() => setEditTable({ ...tbl })}>{locale === "fa" ? "ویرایش" : "Edit"}</Button>
                      <Button variant="ghost" onClick={() => void showSessions(tbl)}>{locale === "fa" ? "نشست‌ها" : "Sessions"}</Button>
                      <Button variant="secondary" onClick={() => void downloadQr(tbl)} disabled={!tbl.active}>{locale === "fa" ? "دریافت QR" : "Download QR"}</Button>
                      <Button variant="secondary" onClick={() => void printQr(tbl.id)} disabled={!tbl.active}>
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

      {tab === "orders" ? (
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
                <option value="submitted">{stateLabel(locale, "submitted")}</option>
                <option value="accepted">{stateLabel(locale, "accepted")}</option>
                <option value="preparing">{stateLabel(locale, "preparing")}</option>
                <option value="served">{stateLabel(locale, "served")}</option>
                <option value="cancelled">{stateLabel(locale, "cancelled")}</option>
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
              type="datetime-local" label={locale === "fa" ? "از (میلادی، تهران)" : "From (Gregorian, Tehran)"}
              value={orderFrom}
              onChange={(e) => {
                setOrderPage(1);
                setOrderFrom(e.target.value);
              }}
            />
            <Input
              type="datetime-local" label={locale === "fa" ? "تا (میلادی، تهران)" : "To (Gregorian, Tehran)"}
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
                      {stateLabel(locale, o.status)} / {stateLabel(locale, o.payment_status)}
                    </td>
                    <td>{formatPriceToman(locale, o.total_toman)}</td>
                    <td className="c24-row">
                      <Button variant="secondary" onClick={() => void openOrderDetail(o.id)}>
                        {locale === "fa" ? "جزئیات" : "Detail"}
                      </Button>
                      {can("c24_settle_orders") && o.status === "served" && o.payment_status === "unpaid" ? (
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
              {locale === "fa" ? `صفحه ${orderPage} / ${orderPages}` : `Page ${orderPage} / ${orderPages}`}
            </span>
            <Button variant="secondary" disabled={orderPage >= orderPages} onClick={() => setOrderPage((p) => p + 1)}>
              {locale === "fa" ? "بعدی" : "Next"}
            </Button>
          </div>
        </section>
      ) : null}

      {tab === "reviews" ? <div className="c24-row c24-filter-bar">
        <label className="c24-field"><span>{locale === "fa" ? "وضعیت نظر" : "Review status"}</span><select className="c24-input" value={reviewStatus} onChange={e => { setReviewStatus(e.target.value); setReviewPage(1); }}><option value="">{locale === "fa" ? "همه" : "All"}</option>{["pending", "approved", "rejected"].map(v => <option key={v} value={v}>{stateLabel(locale, v)}</option>)}</select></label>
        <Input label={locale === "fa" ? "شناسه میز" : "Table ID"} inputMode="numeric" value={reviewTable} onChange={e => { setReviewTable(e.target.value); setReviewPage(1); }} />
        <Input type="datetime-local" label={locale === "fa" ? "از (میلادی، تهران)" : "From (Gregorian, Tehran)"} value={reviewFrom} onChange={e => { setReviewFrom(e.target.value); setReviewPage(1); }} />
        <Input type="datetime-local" label={locale === "fa" ? "تا (میلادی، تهران)" : "To (Gregorian, Tehran)"} value={reviewTo} onChange={e => { setReviewTo(e.target.value); setReviewPage(1); }} />
      </div> : null}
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
                      {formatDateTime(locale, new Date(r.created_at))} · {stateLabel(locale, r.status)}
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

      {tab === "reviews" && reviewPages > 1 ? <div className="c24-row"><Button disabled={reviewPage <= 1} onClick={() => setReviewPage(p => p - 1)}>{locale === "fa" ? "قبلی" : "Previous"}</Button><span>{reviewPage} / {reviewPages}</span><Button disabled={reviewPage >= reviewPages} onClick={() => setReviewPage(p => p + 1)}>{locale === "fa" ? "بعدی" : "Next"}</Button></div> : null}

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
          <Input type="number" min={0} max={3600} label={locale === "fa" ? "فاصله مجاز فراخوان گارسون (ثانیه)" : "Waiter call cooldown (seconds)"} value={String(settings.call_cooldown_sec ?? 60)} onChange={e => setSettings(s => ({ ...s, call_cooldown_sec: Number(e.target.value) }))} />
          <p className="c24-muted">{locale === "fa" ? "واحد قیمت: تومان · منطقه زمانی: تهران. مدیریت حساب گارسون از کاربران وردپرس با نقش Waiter انجام می‌شود." : "Currency: Toman · Time zone: Tehran. Create waiter accounts from WordPress Users using the Waiter role."}</p>
          <Button loading={busy} onClick={() => void saveSettings()}>
            {t("save")}
          </Button>
        </section>
      ) : null}

      <Dialog open={!!editTable} title={locale === "fa" ? "ویرایش میز" : "Edit table"} closeLabel={t("close")} onClose={() => setEditTable(null)} actions={<Button loading={busy} onClick={() => void saveTable()}>{t("save")}</Button>}>
        {editTable && <div className="c24-stack"><Input label={locale === "fa" ? "نام میز" : "Table label"} value={editTable.label} onChange={e => setEditTable({ ...editTable, label: e.target.value })} /><label className="c24-row"><input type="checkbox" checked={editTable.active} onChange={e => setEditTable({ ...editTable, active: e.target.checked })} />{locale === "fa" ? "فعال" : "Active"}</label></div>}
      </Dialog>
      <Dialog open={!!sessionTable} title={`${locale === "fa" ? "نشست‌های میز" : "Table sessions"} ${sessionTable?.label || ""}`} closeLabel={t("close")} onClose={() => setSessionTable(null)}>
        {!tableSessions.length ? <p>{locale === "fa" ? "نشست فعالی نیست" : "No active sessions"}</p> : <ul className="c24-cart-list">{tableSessions.map(row => <li className="c24-cart-row" key={row.id}><div><strong>#{row.id}</strong><p className="c24-muted">{locale === "fa" ? "انقضا" : "Expires"}: {formatDateTime(locale, new Date(row.expires_at))}</p></div><Button variant="danger" loading={busy} onClick={() => void revokeSession(row.id)}>{locale === "fa" ? "ابطال نشست" : "Revoke session"}</Button></li>)}</ul>}
      </Dialog>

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
          orderDetail ? <>
          {can("c24_update_orders") && nextOrderStatus && <Button loading={busy} onClick={() => void changeOrderStatus(nextOrderStatus)}>{stateLabel(locale, nextOrderStatus)}</Button>}
          {can("c24_update_orders") && ["submitted", "accepted", "preparing"].includes(orderDetail.status) && <Button variant="danger" loading={busy} onClick={() => void changeOrderStatus("cancelled")}>{locale === "fa" ? "لغو سفارش" : "Cancel order"}</Button>}
          {can("c24_settle_orders") && orderDetail.status === "served" && orderDetail.payment_status === "unpaid" ? (
            <Button
              onClick={() => {
                setSettleMethod("cash");
                setSettleTarget(orderDetail);
              }}
            >
              {locale === "fa" ? "تسویه" : "Settle"}
            </Button>
          ) : null}</> : null
        }
      >
        {orderDetail ? (
          <div className="c24-stack">
            <p className="c24-muted">
              {stateLabel(locale, orderDetail.status)} / {stateLabel(locale, orderDetail.payment_status)} ·{" "}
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
                  {stateLabel(locale, ev.type)}: {stateLabel(locale, ev.from_state ?? "—")} → {stateLabel(locale, ev.to_state ?? "—")} ·{" "}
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
