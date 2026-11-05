import { PersianDateInput } from "@/ui/PersianDateInput";
import { useCallback, useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { OrderItems } from "@/ui/OrderItems";
import { Dialog } from "@/ui/Dialog";
import { Confirmation } from "@/ui/Confirmation";
import { AppChrome } from "@/app/AppChrome";
import { useLocale } from "@/locale/LocaleContext";
import { formatPriceToman, formatDateTime, stateLabel, tehranInputToUtc } from "@/locale/format";
import { Button } from "@/ui/Button";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { Input } from "@/ui/Input";
import { Skeleton } from "@/ui/Skeleton";
import { useToast } from "@/ui/Toast";
import { MenuIcon } from "@/menu/MenuIcons";
import { staffGet, staffMutate, type ApiError } from "@/api/client";
import { TableOrder } from "./TableOrder";
import {
  pushPermissionState,
  pushStatusLabel,
  registerCafe24ServiceWorker,
  restoreStaffPushState,
  subscribeStaffPush,
  type PushUiState,
} from "@/pwa/register";
import { ThemePreferenceFields } from "@/ui/ThemePreferenceFields";

type FeedOrder = {
  id: number | string;
  public_code: string;
  table_label_snapshot?: string;
  table_label?: string;
  status: string;
  payment_status: string;
  total_toman: number | string;
  version: number | string;
  created_at?: string;
  note?: string | null;
};

type OrderItem = {
  image_url?: string | null;
  product_id?: number | null;
  name_fa: string;
  name_en: string | null;
  quantity: number;
  note: string | null;
  unit_price_toman: number;
};

type OrderDetail = FeedOrder & {
  items: OrderItem[];
  events: Array<{ id: number; type: string; from_state: string | null; to_state: string | null; created_at: string }>;
  note?: string | null;
  settlement?: { method: string; amount_toman: number; settled_at: string } | null;
};

type FeedCall = {
  id: number | string;
  table_id: number | string;
  table_label?: string;
  status: string;
  created_at: string;
};

type Tab = "live" | "history" | "create";

const NEXT: Record<string, string | null> = {
  submitted: "accepted",
  accepted: "preparing",
  preparing: "served",
  served: null,
  cancelled: null,
};

function tableLabel(o: FeedOrder): string {
  return (o.table_label_snapshot || o.table_label || "—").replace(/^میز\s+/, "");
}

export function StaffApp({ embedded = false }: { embedded?: boolean }) {
  const can = (cap: string) => window.cafe24Bootstrap?.capabilities?.includes(cap) === true;
  const { locale, t } = useLocale();
  const { pushToast } = useToast();
  const [toolbarHost, setToolbarHost] = useState<HTMLElement | null>(null);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [settleTarget, setSettleTarget] = useState<FeedOrder | null>(null);
  const [settleMethod, setSettleMethod] = useState("cash");
  const [deleteTarget, setDeleteTarget] = useState<FeedOrder | null>(null);
  const [cancelTarget, setCancelTarget] = useState<FeedOrder | null>(null);
  useEffect(() => {
    setToolbarHost(document.getElementById("c24-staff-actions"));
    const create = () => setTab("create");
    const live = () => setTab("live");
    window.addEventListener("c24-staff-create", create); window.addEventListener("c24-staff-live", live);
    return () => { window.removeEventListener("c24-staff-create", create); window.removeEventListener("c24-staff-live", live); };
  }, []);
  const [tab, setTab] = useState<Tab>("live");
  const [orders, setOrders] = useState<FeedOrder[]>([]);
  const [calls, setCalls] = useState<FeedCall[]>([]);
  const [history, setHistory] = useState<FeedOrder[]>([]);
  const [historyPage, setHistoryPage] = useState(1);
  const [historyTotalPages, setHistoryTotalPages] = useState(1);
  const [historyLoading, setHistoryLoading] = useState(false);
  const [filterTable, setFilterTable] = useState("");
  const [filterStatus, setFilterStatus] = useState("");
  const [filterFrom, setFilterFrom] = useState("");
  const [filterTo, setFilterTo] = useState("");
  const [lastSync, setLastSync] = useState<Date | null>(null);
  const polling = useRef(false);
  const seen = useRef<Set<string> | null>(null);
  const [truncated, setTruncated] = useState<{ orders: boolean; calls: boolean }>({
    orders: false,
    calls: false,
  });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [pushState, setPushState] = useState<PushUiState>(pushPermissionState);
  const [detailOrderId, setDetailOrderId] = useState<number | null>(null);
  const [detail, setDetail] = useState<OrderDetail | null>(null);
  const [detailLoading, setDetailLoading] = useState(false);

  useEffect(() => {
    void registerCafe24ServiceWorker();
    let cancelled = false;
    let restoring = false;
    const restore = () => {
      if (document.hidden || restoring) return;
      restoring = true;
      void restoreStaffPushState().then(state => {
        if (!cancelled) setPushState(state);
      }).finally(() => { restoring = false; });
    };
    restore();
    document.addEventListener("visibilitychange", restore);
    window.addEventListener("cafe24-native-push", restore);
    return () => {
      cancelled = true;
      document.removeEventListener("visibilitychange", restore);
      window.removeEventListener("cafe24-native-push", restore);
    };
  }, []);

  const loadSnapshot = useCallback(async (opts?: { quiet?: boolean }) => {
    const quiet = opts?.quiet || lastSync !== null;
    if (!quiet) setLoading(true);
    if (!quiet) setError(null);
    try {
      const res = await staffGet<{
        snapshot?: { orders: FeedOrder[]; calls: FeedCall[] };
        cursor: number;
        truncated?: { orders: boolean; calls: boolean };
      }>("staff/feed?after_event_id=0");
      setOrders(res.data.snapshot?.orders ?? []);
      setCalls(res.data.snapshot?.calls ?? []);
      setLastSync(new Date());
      setTruncated(res.data.truncated ?? { orders: false, calls: false });
      setError(null);
    } catch (e) {
      const err = e as ApiError;
      if (!quiet || !lastSync) setError(err.message || err.code);
    } finally {
      setLoading(false);
    }
  }, [lastSync]);

  useEffect(() => {
    void loadSnapshot({ quiet: false });
    // Initial load only; polling refreshes quietly afterwards.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    let cancelled = false;
    let timer: ReturnType<typeof setTimeout>;
    let delay = 5000;
    const poll = async () => {
      if (polling.current || cancelled) return;
      if (document.hidden) { timer = setTimeout(poll, 15000); return; }
      polling.current = true;
      try {
        const res = await staffGet<{ snapshot: { orders: FeedOrder[]; calls: FeedCall[] } }>("staff/feed?after_event_id=0");
        if (!cancelled) {
          setOrders(res.data.snapshot.orders); setCalls(res.data.snapshot.calls);
          setLastSync(new Date()); setError(null); delay = 5000;
        }
      } catch (e) {
        if (!cancelled) { setError((e as ApiError).message || "Connection lost"); delay = Math.min(delay * 2, 30000); }
      } finally { polling.current = false; if (!cancelled) timer = setTimeout(poll, delay); }
    };
    const visible = () => { if (!document.hidden) { clearTimeout(timer); void poll(); } };
    timer = setTimeout(poll, 5000);
    document.addEventListener("visibilitychange", visible);
    return () => { cancelled = true; clearTimeout(timer); document.removeEventListener("visibilitychange", visible); };
  }, []);

  useEffect(() => {
    if (!lastSync) return;
    const keys = [...orders.map(o => `order:${o.id}`), ...calls.map(c => `call:${c.id}`)];
    if (seen.current) {
      const freshCalls = calls.filter(c => !seen.current!.has(`call:${c.id}`));
      const freshOrders = orders.filter(o => !seen.current!.has(`order:${o.id}`));
      if (freshCalls.length) pushToast(locale === "fa" ? `فراخوان جدید: میز ${freshCalls.map(c => c.table_label || c.table_id).join("، ")}` : `New call: table ${freshCalls.map(c => c.table_label || c.table_id).join(", ")}`, "call");
      if (freshOrders.length) pushToast(locale === "fa" ? `${freshOrders.length} سفارش جدید` : `${freshOrders.length} new orders`, "neutral");
    }
    seen.current = new Set(keys);
  }, [orders, calls, lastSync, locale, pushToast]);

  const loadHistory = useCallback(async () => {
    setHistoryLoading(true);
    try {
      const params = new URLSearchParams();
      params.set("per_page", "20");
      params.set("page", String(historyPage));
      if (filterStatus) params.set("status", filterStatus);
      if (filterTable.trim() && /^\d+$/.test(filterTable.trim())) {
        params.set("table_id", filterTable.trim());
      }
      if (filterFrom) params.set("from", tehranInputToUtc(filterFrom));
      if (filterTo) params.set("to", tehranInputToUtc(filterTo));
      const res = await staffGet<FeedOrder[]>(`staff/orders?${params.toString()}`);
      setHistory(Array.isArray(res.data) ? res.data : []);
      setHistoryTotalPages(res.meta?.total_pages ?? 1);
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setHistoryLoading(false);
    }
  }, [historyPage, filterStatus, filterTable, filterFrom, filterTo, pushToast]);

  useEffect(() => {
    if (tab !== "history") return;
    void loadHistory();
  }, [tab, loadHistory]);

  async function openDetail(orderId: number) {
    setDetailOrderId(orderId);
    setDetail(null);
    setDetailLoading(true);
    try {
      const res = await staffGet<OrderDetail>(`staff/orders/${orderId}`);
      setDetail(res.data);
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
      setDetailOrderId(null);
      setDetail(null);
    } finally {
      setDetailLoading(false);
    }
  }

  async function advanceOrder(order: FeedOrder) {
    const next = NEXT[order.status];
    if (!next || busyId !== null) return;
    const id = Number(order.id);
    setBusyId(id);
    try {
      await staffMutate(`staff/orders/${id}/status`, "PATCH", {
        status: next,
        version: Number(order.version),
      });
      pushToast(locale === "fa" ? "وضعیت به‌روز شد" : "Status updated", "success");
      await loadSnapshot({ quiet: true });
      if (detailOrderId === id) await openDetail(id);
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
      if (err.code === "version_conflict") {
        const current = (err.data?.current as OrderDetail | undefined) ?? null;
        if (current) {
          setDetail(current);
          setDetailOrderId(id);
        }
        await loadSnapshot({ quiet: true });
      }
    } finally {
      setBusyId(null);
    }
  }

  async function confirmCancel(order: FeedOrder) {
    if (busyId !== null) return;
    const id = Number(order.id);
    setBusyId(id);
    try {
      await staffMutate(`staff/orders/${id}/status`, "PATCH", {
        status: "cancelled",
        version: Number(order.version),
      });
      pushToast(locale === "fa" ? "سفارش لغو شد" : "Order cancelled", "success");
      if (detailOrderId === id) { setDetailOrderId(null); setDetail(null); }
      await loadSnapshot({ quiet: true });
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
      if (err.code === "version_conflict") await loadSnapshot({ quiet: true });
    } finally {
      setBusyId(null);
    }
  }

  async function confirmDelete(order: FeedOrder) {
    if (busyId !== null) return;
    setBusyId(Number(order.id));
    try {
      await staffMutate(`admin/orders/${order.id}/delete`, "POST", { version: Number(order.version) });
      setDetailOrderId(null);
      setDetail(null);
      await loadSnapshot({ quiet: true });
      if (tab === "history") await loadHistory();
    } catch (e) {
      pushToast((e as ApiError).message, "danger");
    } finally {
      setBusyId(null);
    }
  }

  async function settleOrder() {
    if (!settleTarget || busyId !== null) return;
    setBusyId(Number(settleTarget.id));
    try {
      await staffMutate(`admin/orders/${settleTarget.id}/settle`, "POST", { version: Number(settleTarget.version), method: settleMethod });
      setSettleTarget(null);
      await loadSnapshot({ quiet: true });
      if (tab === "history") await loadHistory();
      if (detailOrderId === Number(settleTarget.id)) await openDetail(Number(settleTarget.id));
    } catch (e) {
      pushToast((e as ApiError).message, "danger");
    } finally {
      setBusyId(null);
    }
  }

  async function ackCall(call: FeedCall) {
    const id = Number(call.id);
    setBusyId(id);
    try {
      await staffMutate(`staff/calls/${id}`, "PATCH", { status: "acknowledged" });
      await loadSnapshot({ quiet: true });
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusyId(null);
    }
  }

  async function closeCall(call: FeedCall) {
    const id = Number(call.id);
    setBusyId(id);
    try {
      await staffMutate(`staff/calls/${id}`, "PATCH", { status: "resolved" });
      await loadSnapshot({ quiet: true });
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusyId(null);
    }
  }

  function renderOrderCard(o: FeedOrder, live: boolean) {
    const id = Number(o.id);
    const next = NEXT[o.status];
    return (
      <li key={String(o.id)} className="c24-cart-row c24-active-order" data-status={o.status}>
        <div className="c24-active-order__meta">
          <strong className="c24-table-identity">میز {tableLabel(o)}</strong>
          <small className="c24-order-code">سفارش {o.public_code}</small>
          <p className="c24-muted">
            {stateLabel(locale, o.status)} · {stateLabel(locale, o.payment_status)}
          </p>
          <p>{formatPriceToman(locale, Number(o.total_toman) || 0)}</p>
          {o.created_at ? (
            <p className="c24-muted">{formatDateTime(locale, new Date(o.created_at))}</p>
          ) : null}
        </div>
        <div className="c24-order-actions">
          <div className="c24-order-actions__primary">
            {live && can("c24_update_orders") && next ? (
              <Button className="c24-action-compact" loading={busyId === id} disabled={busyId !== null && busyId !== id} onClick={() => void advanceOrder(o)}>
                <MenuIcon name="check" />
                <span>{stateLabel(locale, next)}</span>
              </Button>
            ) : null}
            {can("c24_settle_orders") && o.payment_status === "unpaid" && o.status !== "cancelled" ? (
              <Button className="c24-action-compact c24-action-settle" variant="secondary" disabled={busyId !== null && busyId !== id} onClick={() => { setSettleTarget(o); setSettleMethod("cash"); }}>
                <MenuIcon name="settle" />
                <span>تسویه شده</span>
              </Button>
            ) : null}
          </div>
          <div className="c24-order-actions__icons">
            {window.cafe24Bootstrap?.canDeleteOrders ? (
              <button type="button" className="c24-icon-action c24-icon-action--danger" aria-label={`حذف سفارش ${o.public_code}`} disabled={busyId === id} onClick={() => setDeleteTarget(o)}>
                <MenuIcon name="trash" />
              </button>
            ) : null}
            {live && can("c24_update_orders") && o.status !== "cancelled" && o.status !== "served" ? (
              <button type="button" className="c24-icon-action" aria-label={`لغو سفارش ${o.public_code}`} disabled={busyId === id} onClick={() => setCancelTarget(o)}>
                <MenuIcon name="close" />
              </button>
            ) : null}
          </div>
          <Button className="c24-action-details" variant="secondary" onClick={() => void openDetail(id)}>
            <MenuIcon name="eye" />
            <span>جزئیات</span>
          </Button>
        </div>
      </li>
    );
  }

  const toolbar = (
    <nav onClick={() => { if (embedded) window.dispatchEvent(new Event("c24-show-live")); }} className="c24-staff-toolbar" aria-label={locale === "fa" ? "بخش‌ها" : "Sections"}>
        {can("c24_update_orders") && can("c24_view_orders") && (
          <button type="button" className={`c24-sheet-row${tab === "create" ? " is-active" : ""}`} onClick={() => setTab("create")}>
            <MenuIcon name="orders" /><span>{locale === "fa" ? "ثبت سفارش میز" : "New table order"}</span>
          </button>
        )}
        <button type="button" className={`c24-sheet-row${tab === "live" ? " is-active" : ""}`} onClick={() => setTab("live")}>
          <MenuIcon name="bell" /><span>{locale === "fa" ? "زنده" : "Live"}</span>
        </button>
        {can("c24_view_orders") && (
          <button type="button" className={`c24-sheet-row${tab === "history" ? " is-active" : ""}`} onClick={() => setTab("history")}>
            <MenuIcon name="clock" /><span>{locale === "fa" ? "تاریخچه" : "History"}</span>
          </button>
        )}
        <button type="button" className="c24-sheet-row" onClick={() => void loadSnapshot({ quiet: false })}>
          <MenuIcon name="arrow" /><span>{t("retry")}</span>
        </button>
        <button
          type="button"
          className="c24-sheet-row"
          disabled={pushState === "subscribed" || pushState === "unsupported" || pushState === "denied"}
          onClick={() => {
            if (pushState === "subscribed" || pushState === "unsupported" || pushState === "denied") return;
            void (async () => {
              const result = await subscribeStaffPush();
              setPushState(result);
              if (result === "subscribed") {
                pushToast(
                  locale === "fa" ? "اعلان فعال شد" : "Notifications enabled",
                  "success",
                );
              } else {
                pushToast(
                  locale === "fa"
                    ? "اعلان گوشی فعال نشد؛ مجوز اعلان و پشتیبانی مرورگر را بررسی کنید. درخواست‌ها در پنل نمایش داده می‌شوند."
                    : "Phone notifications could not be enabled. Check browser permission and support. Requests still appear in the panel.",
                  "danger",
                );
              }
            })();
          }}
        >
          <MenuIcon name="bell" />
          <span>{pushStatusLabel(locale === "fa" ? "fa" : "en", pushState)}</span>
        </button>
        <div className="c24-sheet-row c24-sheet-row--static">
          <ThemePreferenceFields />
        </div>
      </nav>
  );

  const content = (
    <>
      <Dialog open={!!settleTarget} variant="sheet" title="ثبت تسویه حضوری" closeLabel={t("close")} onClose={() => setSettleTarget(null)}><p>سفارش {settleTarget?.public_code} · میز {settleTarget && tableLabel(settleTarget)}</p><strong>{formatPriceToman(locale, Number(settleTarget?.total_toman ?? 0))}</strong><label className="c24-field"><span>روش پرداخت</span><select className="c24-input" value={settleMethod} onChange={e => setSettleMethod(e.target.value)}><option value="cash">نقد</option><option value="card_terminal">کارت‌خوان</option><option value="other">سایر</option></select></label><Button loading={busyId !== null} onClick={() => void settleOrder()}>تأیید دریافت مبلغ و تسویه</Button></Dialog>
      <Confirmation
        open={!!deleteTarget}
        variant="sheet"
        title="حذف سفارش"
        body="آیا از حذف این سفارش مطمئنید؟"
        confirmLabel="حذف"
        cancelLabel="انصراف"
        closeLabel={t("close")}
        onConfirm={() => { if (deleteTarget) void confirmDelete(deleteTarget); }}
        onClose={() => setDeleteTarget(null)}
      />
      <Confirmation
        open={!!cancelTarget}
        variant="sheet"
        title="لغو سفارش"
        body="آیا می‌خواهید سفارش را لغو کنید؟"
        confirmLabel="لغو سفارش"
        cancelLabel="انصراف"
        closeLabel={t("close")}
        onConfirm={() => { if (cancelTarget) void confirmCancel(cancelTarget); }}
        onClose={() => setCancelTarget(null)}
      />
      <Dialog
        open={detailOrderId !== null}
        variant="sheet"
        title={detail ? `سفارش ${detail.public_code}` : "جزئیات سفارش"}
        closeLabel={t("close")}
        onClose={() => { setDetailOrderId(null); setDetail(null); }}
      >
        {detailLoading ? <div role="status" aria-busy="true"><span className="c24-sr-only">در حال دریافت جزئیات</span><Skeleton lines={5} block /></div> : null}
        {detail && !detailLoading ? (
          <div className="c24-stack c24-order-detail-sheet">
            <p><strong>کد سفارش:</strong> {detail.public_code}</p>
            <p><strong>میز:</strong> {tableLabel(detail)}</p>
            <p><strong>وضعیت:</strong> {stateLabel(locale, detail.status)}</p>
            <p><strong>پرداخت:</strong> {stateLabel(locale, detail.payment_status)}</p>
            {detail.settlement ? (
              <>
                <p><strong>{locale === "fa" ? "روش تسویه:" : "Settlement method:"}</strong> {stateLabel(locale, detail.settlement.method)}</p>
                <p><strong>{locale === "fa" ? "مبلغ تسویه:" : "Settlement amount:"}</strong> {formatPriceToman(locale, detail.settlement.amount_toman)}</p>
                <p><strong>{locale === "fa" ? "زمان تسویه:" : "Settled at:"}</strong> {formatDateTime(locale, new Date(detail.settlement.settled_at))}</p>
              </>
            ) : null}
            {detail.created_at ? <p><strong>زمان:</strong> {formatDateTime(locale, new Date(detail.created_at))}</p> : null}
            <p><strong>جمع:</strong> {formatPriceToman(locale, Number(detail.total_toman) || 0)}</p>
            {detail.note ? <p><strong>یادداشت سفارش:</strong> {detail.note}</p> : null}
            <OrderItems items={detail.items} />
            <h3 className="c24-section-title">زمان‌خط</h3>
            <ol className="c24-status-steps">
              {detail.events.map((ev) => (
                <li key={ev.id} className="is-done">
                  {stateLabel(locale, ev.type)}: {stateLabel(locale, ev.from_state ?? "—")} → {stateLabel(locale, ev.to_state ?? "—")}{" "}
                  <span className="c24-muted">{formatDateTime(locale, new Date(ev.created_at))}</span>
                </li>
              ))}
            </ol>
          </div>
        ) : null}
      </Dialog>
      <div className="c24-staff-links">{!embedded && window.cafe24Bootstrap?.adminUrl && <a className="c24-linkish" href={window.cafe24Bootstrap.adminUrl}>{locale === "fa" ? "همه بخش‌های کافه" : "All cafe sections"}</a>}
      {!embedded && window.cafe24Bootstrap?.logoutUrl && <a className="c24-linkish" href={window.cafe24Bootstrap.logoutUrl}>{locale === "fa" ? "خروج از حساب" : "Sign out"}</a>}
      </div>{embedded ? toolbarHost ? createPortal(toolbar, toolbarHost) : null : toolbar}

      <p className="c24-sync" role="status">{lastSync ? `${locale === "fa" ? "آخرین همگام‌سازی" : "Last synced"}: ${formatDateTime(locale, lastSync)}` : locale === "fa" ? "در حال اتصال…" : "Connecting…"}</p>
      {loading && !lastSync ? <div role="status" aria-busy="true"><span className="c24-sr-only">در حال بارگذاری</span><Skeleton lines={4} block /></div> : null}
      {error && !orders.length && !calls.length ? (
        <ErrorState
          title={t("errorTitle")}
          body={error}
          action={<Button onClick={() => void loadSnapshot({ quiet: false })}>{t("retry")}</Button>}
        />
      ) : null}
      {error && (orders.length > 0 || calls.length > 0) ? <p className="c24-lab-note" role="status">{error}</p> : null}

      {tab === "live" && !loading && <div className="c24-row" role="status">
        {can("c24_view_orders") && <a className="c24-btn c24-btn--secondary" href="#c24-live-orders">{locale === "fa" ? `سفارش‌های فعال: ${orders.length}` : `Active orders: ${orders.length}`}</a>}
        {can("c24_handle_calls") && <a className="c24-btn c24-btn--primary" href="#c24-live-calls">{locale === "fa" ? `فراخوان‌ها: ${calls.length}` : `Calls: ${calls.length}`}</a>}
      </div>}
      {tab === "live" && (!loading || lastSync) ? (
        <div className="c24-live-grid">
          {truncated.orders || truncated.calls ? (
            <p className="c24-lab-note" role="status">
              {locale === "fa"
                ? "فهرست زنده کوتاه شده؛ برای بقیه به تاریخچه بروید."
                : "Live list truncated; use History for the rest."}
            </p>
          ) : null}
          {can("c24_handle_calls") && <section id="c24-live-calls" className="c24-stack">
            <h2 className="c24-section-title">{locale === "fa" ? "فراخوان‌ها" : "Calls"}</h2>
            {calls.length === 0 ? (
              <EmptyState
                title={locale === "fa" ? "فراخوانی نیست" : "No open calls"}
                body={locale === "fa" ? "فراخوان جدید اینجا می‌آید" : "New calls appear here"}
              />
            ) : (
              <ul className="c24-cart-list">
                {calls.map((c) => (
                  <li key={String(c.id)} className="c24-cart-row">
                    <div>
                      <strong className="c24-table-identity">
                        {locale === "fa" ? "میز" : "Table"} {(c.table_label || String(c.table_id)).replace(/^میز\s+/, "")}
                      </strong>
                      <p className="c24-muted">{stateLabel(locale, c.status)} · {formatDateTime(locale, new Date(c.created_at))}</p>
                    </div>
                    <div className="c24-row">
                      {c.status === "open" ? (
                        <Button loading={busyId === Number(c.id)} onClick={() => void ackCall(c)}>
                          {locale === "fa" ? "دریافت" : "Ack"}
                        </Button>
                      ) : null}
                      <Button
                        variant="secondary"
                        loading={busyId === Number(c.id)}
                        onClick={() => void closeCall(c)}
                      >
                        {locale === "fa" ? "بستن" : "Close"}
                      </Button>
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </section>}

          {can("c24_view_orders") && <section id="c24-live-orders" className="c24-stack">
            <h2 className="c24-section-title">
              {locale === "fa" ? "سفارش‌های فعال" : "Active orders"}
            </h2>
            {orders.length === 0 ? (
              <EmptyState
                title={locale === "fa" ? "سفارشی نیست" : "No active orders"}
                body={locale === "fa" ? "سفارش‌های باز اینجا هستند" : "Open orders show here"}
              />
            ) : (
              <div className="c24-stack">{Array.from(new Set(orders.map(tableLabel))).map(label => <section key={label} className="c24-table-orders"><h3>میز {label} · {orders.filter(o => tableLabel(o) === label).length.toLocaleString("fa-IR")} سفارش</h3><ul className="c24-cart-list">{orders.filter(o => tableLabel(o) === label).map(o => renderOrderCard(o, true))}</ul></section>)}</div>
            )}
          </section>}
        </div>
      ) : null}

      {tab === "create" && can("c24_update_orders") && can("c24_view_orders") && <TableOrder onCreated={() => loadSnapshot({ quiet: true })} />}
      {tab === "history" ? (
        <section className="c24-stack">
          <h2 className="c24-section-title">{locale === "fa" ? "تاریخچه" : "History"}</h2>
          <Button variant="secondary" onClick={() => setFiltersOpen(true)}>فیلتر تاریخچه</Button>
          <Dialog open={filtersOpen} variant="sheet" title="فیلتر تاریخچه" closeLabel={t("close")} onClose={() => setFiltersOpen(false)}>
            <div className="c24-row">
              <Input
                label={locale === "fa" ? "شناسه میز" : "Table id"}
                value={filterTable}
                onChange={(e) => {
                  setFilterTable(e.target.value);
                  setHistoryPage(1);
                }}
              />
              <label className="c24-field">
                <span className="c24-field__label">{locale === "fa" ? "وضعیت" : "Status"}</span>
                <select
                  className="c24-input"
                  value={filterStatus}
                  onChange={(e) => {
                    setFilterStatus(e.target.value);
                    setHistoryPage(1);
                  }}
                >
                  <option value="">{locale === "fa" ? "همه" : "All"}</option>
                  {["submitted", "accepted", "preparing", "served", "cancelled"].map((s) => (
                    <option key={s} value={s}>
                      {stateLabel(locale, s)}
                    </option>
                  ))}
                </select>
              </label>
              <PersianDateInput  label={locale === "fa" ? "از (شمسی، تهران)" : "From (Persian, Tehran)"} value={filterFrom} onChange={value => { setFilterFrom(value); setHistoryPage(1); }} />
              <PersianDateInput  label={locale === "fa" ? "تا (شمسی، تهران)" : "To (Persian, Tehran)"} value={filterTo} onChange={value => { setFilterTo(value); setHistoryPage(1); }} />
              <Button variant="secondary" onClick={() => void loadHistory()}>
                {t("retry")}
              </Button>
            </div>
            <Button onClick={() => setFiltersOpen(false)}>نمایش نتایج</Button>
          </Dialog>
          {historyLoading && !history.length ? <div role="status" aria-busy="true"><Skeleton lines={4} block /></div> : null}
          {!historyLoading && history.length === 0 ? (
            <EmptyState
              title={locale === "fa" ? "خالی" : "Empty"}
              body={locale === "fa" ? "سفارشی در فهرست نیست" : "No orders in list"}
            />
          ) : (
            <ul className="c24-cart-list">{history.map((o) => renderOrderCard(o, false))}</ul>
          )}
          {historyTotalPages > 1 ? (
            <div className="c24-cta-row">
              <Button
                variant="secondary"
                disabled={historyPage <= 1}
                onClick={() => setHistoryPage((p) => Math.max(1, p - 1))}
              >
                {locale === "fa" ? "قبلی" : "Prev"}
              </Button>
              <span className="c24-muted">
                {historyPage}/{historyTotalPages}
              </span>
              <Button
                variant="secondary"
                disabled={historyPage >= historyTotalPages}
                onClick={() => setHistoryPage((p) => p + 1)}
              >
                {locale === "fa" ? "بعدی" : "Next"}
              </Button>
            </div>
          ) : null}
        </section>
      ) : null}
    </>
  );
  return embedded
    ? <section aria-label={locale === "fa" ? "سالن زنده" : "Live hall"} className="c24-stack">{content}</section>
    : <AppChrome bare title={t("entryStaff")}>{content}</AppChrome>;
}
