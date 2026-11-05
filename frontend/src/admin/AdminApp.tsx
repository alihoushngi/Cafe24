import { PersianDateInput } from "@/ui/PersianDateInput";
import { useCallback, useEffect, useRef, useState } from "react";
import QRCode from "qrcode";
import { AppChrome } from "@/app/AppChrome";
import { InstallButton } from "@/pwa/InstallButton";
import { useLocale } from "@/locale/LocaleContext";
import { formatDateTime, formatPriceToman, stateLabel, tehranInputToUtc } from "@/locale/format";
import { Button } from "@/ui/Button";
import { ThemePreferenceFields } from "@/ui/ThemePreferenceFields";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { Skeleton } from "@/ui/Skeleton";
import { useToast } from "@/ui/Toast";
import { Input } from "@/ui/Input";
import { OrderItems } from "@/ui/OrderItems";
import { MenuIcon } from "@/menu/MenuIcons";
import { Dialog } from "@/ui/Dialog";
import { Confirmation } from "@/ui/Confirmation";
import { staffGet, staffMutate, staffList, type ApiError } from "@/api/client";
import type { AdminCategory, AdminProduct } from "@/types/catalog";
import { CatalogPanel } from "./CatalogPanel";
import { ReportsPanel } from "./ReportsPanel";
import { StaffApp } from "@/staff/StaffApp";

type Tab =
  | "live"
  | "dashboard"
  | "catalog"
  | "categories"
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
    product_id?: number | null;
    image_url?: string | null;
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
  settlement?: {
    method: string;
    amount_toman: number;
    settled_at: string;
  } | null;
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
    dashboard: can("c24_view_reports"), catalog: can("c24_manage_catalog"), categories: can("c24_manage_catalog"),
    tables: can("c24_manage_tables"), orders: can("c24_view_orders"),
    reviews: can("c24_moderate_reviews"), settings: can("c24_manage_settings"),
  };
  useEffect(() => {
    const show = () => { setTab("live"); setNavigationOpen(false); };
    window.addEventListener("c24-show-live", show);
    return () => window.removeEventListener("c24-show-live", show);
  }, []);
  const [tab, setTab] = useState<Tab>(() => (Object.keys(allowed) as Tab[]).find(key => allowed[key]) ?? "live");
  const [navigationOpen, setNavigationOpen] = useState(false);
  const [tableCreateOpen, setTableCreateOpen] = useState(false);
  const [orderFiltersOpen, setOrderFiltersOpen] = useState(false);
  const [reviewFiltersOpen, setReviewFiltersOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<AdminOrder | null>(null);
  const [cancelConfirm, setCancelConfirm] = useState(false);
  const [orderDetailLoading, setOrderDetailLoading] = useState(false);
  const loadedTabs = useRef<Set<Tab>>(new Set());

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
    const first = !loadedTabs.current.has(tab);
    if (first) setLoading(true);
    setError(null);
    try {
      if (tab === "dashboard") {
        // Reports remain usable when table management is revoked.
        setTables(window.cafe24Bootstrap?.capabilities?.includes("c24_manage_tables") ? await staffList<AdminTable>("admin/tables") : []);
      } else if (tab === "catalog" || tab === "categories") {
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
      loadedTabs.current.add(tab);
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
      setNewTableLabel(""); setTableCreateOpen(false);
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
    setOrderDetail(null);
    setOrderDetailLoading(true);
    try {
      const res = await staffGet<AdminOrder>(`admin/orders/${id}`);
      setOrderDetail(res.data);
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
      setOrderDetail(null);
    } finally {
      setOrderDetailLoading(false);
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
    if (!orderDetail || busy) return;
    if (status === "cancelled") { setCancelConfirm(true); return; }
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

  async function confirmCancelOrder() {
    if (!orderDetail || busy) return;
    setBusy(true);
    try {
      const res = await staffMutate<AdminOrder>(`staff/orders/${orderDetail.id}/status`, "POST", { status: "cancelled", version: orderDetail.version });
      setOrderDetail(res.data);
      await loadTab();
    } catch (e) {
      pushToast((e as ApiError).message, "danger");
      try { setOrderDetail((await staffGet<AdminOrder>(`admin/orders/${orderDetail.id}`)).data); } catch { setOrderDetail(null); }
    } finally { setBusy(false); }
  }

  async function deleteOrder(order: AdminOrder) {
    if (busy) return;
    setBusy(true);
    try { await staffMutate(`admin/orders/${order.id}/delete`, "POST", { version: order.version }); setOrderDetail(null); await loadTab(); }
    catch (e) { pushToast((e as ApiError).message, "danger"); }
    finally { setBusy(false); }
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
    { id: "categories", fa: "دسته‌بندی‌ها", en: "Categories" },
    { id: "catalog", fa: "غذاها", en: "Foods" },
    { id: "tables", fa: "میز و QR", en: "Tables" },
    { id: "orders", fa: "سفارش و تسویه", en: "Orders" },
    { id: "reviews", fa: "نظرات", en: "Reviews" },
    { id: "settings", fa: "تنظیمات", en: "Settings" },
  ];

  const nextOrderStatus = orderDetail ? ({ submitted: "accepted", accepted: "preparing", preparing: "served" } as Record<string, string>)[orderDetail.status] : undefined;

  const tabIcon = (id: Tab) => {
    if (id === "live") return "bell" as const;
    if (id === "orders") return "orders" as const;
    if (id === "categories") return "categories" as const;
    if (id === "catalog") return "menu" as const;
    if (id === "tables") return "qr" as const;
    if (id === "reviews") return "star" as const;
    if (id === "settings") return "settings" as const;
    return "coffee" as const;
  };

  return (
    <AppChrome bare title={t("entryAdmin")}>
      <nav className="c24-admin-nav c24-ops-dock" aria-label="مدیریت کافه">
        {tabs.filter(item => allowed[item.id] && ["live", "orders", "catalog"].includes(item.id)).map(item => <button key={item.id} aria-current={tab === item.id ? "page" : undefined} onClick={() => { setTab(item.id); if (item.id === "live") window.dispatchEvent(new Event("c24-staff-live")); }}><MenuIcon name={item.id === "live" ? "bell" : item.id === "orders" ? "orders" : "menu"} /><span>{item.id === "live" ? "سالن زنده" : item.id === "orders" ? "سفارش‌ها" : item.fa}</span></button>)}
        <button onClick={() => setNavigationOpen(true)} aria-expanded={navigationOpen}><MenuIcon name="categories" /><span>بخش‌ها</span></button>
      </nav>
      <Dialog open={navigationOpen} variant="sheet" title="بخش‌ها" closeLabel={t("close")} onClose={() => setNavigationOpen(false)}>
        <div id="c24-staff-actions" />
        <div className="c24-sheet-menu" role="menu">
          {tabs.filter(item => allowed[item.id]).map(item => (
            <button
              key={item.id}
              type="button"
              role="menuitem"
              className={`c24-sheet-row${tab === item.id ? " is-active" : ""}`}
              aria-current={tab === item.id ? "page" : undefined}
              onClick={() => { setTab(item.id); setNavigationOpen(false); if (item.id === "live") window.dispatchEvent(new Event("c24-staff-live")); }}
            >
              <MenuIcon name={tabIcon(item.id)} />
              <span>{item.fa}</span>
            </button>
          ))}
          <InstallButton role="management" sheetRow />
          {window.cafe24Bootstrap?.usersUrl ? (
            <a className="c24-sheet-row" href={window.cafe24Bootstrap.usersUrl}>
              <MenuIcon name="user" />
              <span>{locale === "fa" ? "ویرایش حساب و دسترسی‌ها" : "Edit account & permissions"}</span>
            </a>
          ) : window.cafe24Bootstrap?.profileUrl ? (
            <a className="c24-sheet-row" href={window.cafe24Bootstrap.profileUrl}>
              <MenuIcon name="user" />
              <span>{locale === "fa" ? "ویرایش حساب" : "Edit account"}</span>
            </a>
          ) : null}
          {window.cafe24Bootstrap?.logoutUrl ? (
            <a className="c24-sheet-row" href={window.cafe24Bootstrap.logoutUrl}>
              <MenuIcon name="logout" />
              <span>{locale === "fa" ? "خروج" : "Sign out"}</span>
            </a>
          ) : null}
        </div>
      </Dialog>

      {allowed.live && <div hidden={tab !== "live"}><StaffApp embedded /></div>}
      {!Object.values(allowed).some(Boolean) && <p role="status">{locale === "fa" ? "دسترسی بخش‌های کافه برای این حساب غیرفعال است؛ با مدیر تماس بگیرید." : "Cafe access is disabled for this account. Contact the administrator."}</p>}
      {loading && tab !== "live" ? <div role="status" aria-busy="true"><span className="c24-sr-only">در حال بارگذاری</span><Skeleton lines={5} block /></div> : null}
      {error ? (
        <ErrorState
          title={t("errorTitle")}
          body={error}
          action={<Button onClick={() => void loadTab()}>{t("retry")}</Button>}
        />
      ) : null}

      {!loading && !error && tab === "dashboard" ? <ReportsPanel tables={tables} /> : null}

      {!loading && !error && (tab === "catalog" || tab === "categories") ? (
        <CatalogPanel
          mode={tab === "categories" ? "categories" : "products"}
          products={products}
          categories={categories}
          busy={busy}
          setBusy={setBusy}
          onReload={loadTab}
        />
      ) : null}

      {!loading && !error && tab === "tables" ? (
        <section className="c24-stack">
          <Button onClick={() => setTableCreateOpen(true)}>افزودن میز</Button>
          <Dialog open={tableCreateOpen} variant="sheet" title="میز جدید" closeLabel={t("close")} onClose={() => setTableCreateOpen(false)}>          <div className="c24-row">
            <Input
              label={locale === "fa" ? "برچسب میز" : "Table label"}
              value={newTableLabel}
              onChange={(e) => setNewTableLabel(e.target.value)}
            />
            <Button loading={busy} onClick={() => void createTable()}>
              {locale === "fa" ? "افزودن میز" : "Add table"}
            </Button>
          </div>
</Dialog>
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
          <Button variant="secondary" onClick={() => setOrderFiltersOpen(true)}>فیلتر سفارشات</Button><Dialog open={orderFiltersOpen} variant="sheet" title="فیلتر سفارشات" closeLabel={t("close")} onClose={() => setOrderFiltersOpen(false)}>          <div className="c24-row">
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
            <PersianDateInput
               label={locale === "fa" ? "از (شمسی، تهران)" : "From (Persian, Tehran)"}
              value={orderFrom}
              onChange={(value) => {
                setOrderPage(1);
                setOrderFrom(value);
              }}
            />
            <PersianDateInput
               label={locale === "fa" ? "تا (شمسی، تهران)" : "To (Persian, Tehran)"}
              value={orderTo}
              onChange={(value) => {
                setOrderPage(1);
                setOrderTo(value);
              }}
            />
          </div>
<Button onClick={() => setOrderFiltersOpen(false)}>نمایش نتایج</Button></Dialog>
          {loading && !orders.length ? <div role="status" aria-busy="true"><Skeleton lines={4} block /></div> : null}
          {!loading && orders.length === 0 ? (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          ) : orders.length ? (
            <div className="c24-table-scroll">
            <table className="c24-table">
              <thead>
                <tr>
                  <th>جزئیات</th>
                  <th>{locale === "fa" ? "میز" : "Table"}</th>
                  <th>{locale === "fa" ? "وضعیت" : "Status"}</th>
                  <th>تسویه</th>
                  <th>تاریخ</th>
                  <th>{locale === "fa" ? "مبلغ" : "Total"}</th>
                  <th>اقدام</th>
                </tr>
              </thead>
              <tbody>
                {orders.map((o) => (
                  <tr key={o.id}>
                    <td>
                      <Button className="c24-action-compact" variant="secondary" onClick={() => void openOrderDetail(o.id)}>
                        <MenuIcon name="eye" />
                        <span>جزئیات</span>
                      </Button>
                    </td>
                    <td>{orderTableLabel(o)}</td>
                    <td>{stateLabel(locale, o.status)}</td>
                    <td>{stateLabel(locale, o.payment_status)}</td>
                    <td>{o.created_at && formatDateTime(locale, new Date(o.created_at))}</td>
                    <td>{formatPriceToman(locale, o.total_toman)}</td>
                    <td>
                      <div className="c24-table-actions">
                        {window.cafe24Bootstrap?.canDeleteOrders ? (
                          <button type="button" className="c24-icon-action c24-icon-action--danger" aria-label={`حذف سفارش ${o.public_code}`} disabled={busy} onClick={() => setDeleteTarget(o)}>
                            <MenuIcon name="trash" />
                          </button>
                        ) : null}
                        {can("c24_settle_orders") && o.status !== "cancelled" && o.payment_status === "unpaid" ? (
                          <Button
                            className="c24-action-compact"
                            loading={busy}
                            onClick={() => {
                              setSettleMethod("cash");
                              setSettleTarget(o);
                            }}
                          >
                            <MenuIcon name="settle" />
                            <span>تسویه</span>
                          </Button>
                        ) : null}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            </div>
          ) : null}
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

      {tab === "reviews" ? <><Button variant="secondary" onClick={() => setReviewFiltersOpen(true)}>فیلتر نظرات</Button><Dialog open={reviewFiltersOpen} variant="sheet" title="فیلتر نظرات" closeLabel={t("close")} onClose={() => setReviewFiltersOpen(false)}><div className="c24-row c24-filter-bar">
        <label className="c24-field"><span>{locale === "fa" ? "وضعیت نظر" : "Review status"}</span><select className="c24-input" value={reviewStatus} onChange={e => { setReviewStatus(e.target.value); setReviewPage(1); }}><option value="">{locale === "fa" ? "همه" : "All"}</option>{["pending", "approved", "rejected"].map(v => <option key={v} value={v}>{stateLabel(locale, v)}</option>)}</select></label>
        <Input label={locale === "fa" ? "شناسه میز" : "Table ID"} inputMode="numeric" value={reviewTable} onChange={e => { setReviewTable(e.target.value); setReviewPage(1); }} />
        <PersianDateInput  label={locale === "fa" ? "از (شمسی، تهران)" : "From (Persian, Tehran)"} value={reviewFrom} onChange={value => { setReviewFrom(value); setReviewPage(1); }} />
        <PersianDateInput  label={locale === "fa" ? "تا (شمسی، تهران)" : "To (Persian, Tehran)"} value={reviewTo} onChange={value => { setReviewTo(value); setReviewPage(1); }} />
      </div><Button onClick={() => setReviewFiltersOpen(false)}>نمایش نتایج</Button></Dialog></> : null}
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
          <ThemePreferenceFields />
          <Input
            label={locale === "fa" ? "نام فارسی" : "Brand FA"}
            value={String(settings.brand_name_fa ?? "")}
            onChange={(e) => setSettings((s) => ({ ...(s ?? {}), brand_name_fa: e.target.value }))}
          />
          <label className="c24-field">
            <span className="c24-field__label">{locale === "fa" ? "کافه باز است" : "Cafe open"}</span>
            <input
              type="checkbox"
              checked={Boolean(settings.open ?? true)}
              onChange={(e) => setSettings((s) => ({ ...(s ?? {}), open: e.target.checked }))}
            />
          </label>
          <Input type="number" min={1} max={99} label="سقف کلی تعداد هر محصول برای مشتری" value={String(settings.item_quantity_limit ?? 5)} onChange={e => setSettings(s => ({ ...s, item_quantity_limit: Number(e.target.value) }))} />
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

      <Confirmation
        open={!!deleteTarget}
        variant="sheet"
        title="حذف سفارش"
        body="آیا از حذف این سفارش مطمئنید؟"
        confirmLabel="حذف"
        cancelLabel="انصراف"
        closeLabel={t("close")}
        onConfirm={() => { if (deleteTarget) void deleteOrder(deleteTarget); }}
        onClose={() => setDeleteTarget(null)}
      />
      <Confirmation
        open={cancelConfirm}
        variant="sheet"
        title="لغو سفارش"
        body="آیا می‌خواهید سفارش را لغو کنید؟"
        confirmLabel="لغو سفارش"
        cancelLabel="انصراف"
        closeLabel={t("close")}
        onConfirm={() => { void confirmCancelOrder(); }}
        onClose={() => setCancelConfirm(false)}
      />

      <Dialog
        open={Boolean(orderDetail) || orderDetailLoading}
        title={
          orderDetail
            ? `سفارش ${orderDetail.public_code}`
            : locale === "fa"
              ? "جزئیات سفارش"
              : "Order detail"
        }
        closeLabel={t("close")}
        onClose={() => { if (!busy) { setOrderDetail(null); setOrderDetailLoading(false); } }}
        variant="sheet"
        actions={
          orderDetail ? <>
          <div className="c24-order-actions__primary">
            {can("c24_update_orders") && nextOrderStatus && <Button className="c24-action-compact" loading={busy} onClick={() => void changeOrderStatus(nextOrderStatus)}><MenuIcon name="check" /><span>{stateLabel(locale, nextOrderStatus)}</span></Button>}
            {can("c24_settle_orders") && orderDetail.status !== "cancelled" && orderDetail.payment_status === "unpaid" ? (
              <Button
                className="c24-action-compact c24-action-settle"
                variant="secondary"
                onClick={() => {
                  setSettleMethod("cash");
                  setSettleTarget(orderDetail);
                }}
              >
                <MenuIcon name="settle" />
                <span>تسویه شده</span>
              </Button>
            ) : null}
          </div>
          {can("c24_update_orders") && ["submitted", "accepted", "preparing"].includes(orderDetail.status) && (
            <button type="button" className="c24-icon-action" aria-label="لغو سفارش" disabled={busy} onClick={() => void changeOrderStatus("cancelled")}>
              <MenuIcon name="close" />
            </button>
          )}
          </> : null
        }
      >
        {orderDetailLoading && !orderDetail ? <div role="status" aria-busy="true"><Skeleton lines={5} block /></div> : null}
        {orderDetail ? (
          <div className="c24-stack c24-order-detail-sheet">
            <p><strong>کد سفارش:</strong> {orderDetail.public_code}</p>
            <p><strong>میز:</strong> {orderTableLabel(orderDetail)}</p>
            <p><strong>وضعیت:</strong> {stateLabel(locale, orderDetail.status)}</p>
            <p><strong>پرداخت:</strong> {stateLabel(locale, orderDetail.payment_status)}</p>
            {orderDetail.settlement ? (
              <>
                <p><strong>{locale === "fa" ? "روش تسویه:" : "Settlement method:"}</strong> {stateLabel(locale, orderDetail.settlement.method)}</p>
                <p><strong>{locale === "fa" ? "مبلغ تسویه:" : "Settlement amount:"}</strong> {formatPriceToman(locale, orderDetail.settlement.amount_toman)}</p>
                <p><strong>{locale === "fa" ? "زمان تسویه:" : "Settled at:"}</strong> {formatDateTime(locale, new Date(orderDetail.settlement.settled_at))}</p>
              </>
            ) : null}
            {orderDetail.created_at ? <p><strong>زمان:</strong> {formatDateTime(locale, new Date(orderDetail.created_at))}</p> : null}
            <p><strong>جمع:</strong> {formatPriceToman(locale, orderDetail.total_toman)}</p>
            {orderDetail.note ? (
              <p>
                <strong>{locale === "fa" ? "یادداشت سفارش:" : "Note:"}</strong> {orderDetail.note}
              </p>
            ) : null}
            <OrderItems items={orderDetail.items ?? []} />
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
