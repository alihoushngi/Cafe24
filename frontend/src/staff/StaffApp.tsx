import { useCallback, useEffect, useRef, useState } from "react";
import { AppChrome } from "@/app/AppChrome";
import { useLocale } from "@/locale/LocaleContext";
import { formatPriceToman, formatDateTime, stateLabel, tehranInputToUtc } from "@/locale/format";
import { Button } from "@/ui/Button";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { Input } from "@/ui/Input";
import { Skeleton } from "@/ui/Skeleton";
import { useToast } from "@/ui/Toast";
import { staffGet, staffMutate, type ApiError } from "@/api/client";
import {
  pushPermissionState,
  registerCafe24ServiceWorker,
  subscribeStaffPush,
} from "@/pwa/register";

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
};

type FeedCall = {
  id: number | string;
  table_id: number | string;
  table_label?: string;
  status: string;
  created_at: string;
};

type Tab = "live" | "history";

const NEXT: Record<string, string | null> = {
  submitted: "accepted",
  accepted: "preparing",
  preparing: "served",
  served: null,
  cancelled: null,
};

function tableLabel(o: FeedOrder): string {
  return o.table_label_snapshot || o.table_label || "—";
}

export function StaffApp() {
  const { locale, t } = useLocale();
  const { pushToast } = useToast();
  const [tab, setTab] = useState<Tab>("live");
  const [orders, setOrders] = useState<FeedOrder[]>([]);
  const [calls, setCalls] = useState<FeedCall[]>([]);
  const [history, setHistory] = useState<FeedOrder[]>([]);
  const [historyPage, setHistoryPage] = useState(1);
  const [historyTotalPages, setHistoryTotalPages] = useState(1);
  const [filterTable, setFilterTable] = useState("");
  const [filterStatus, setFilterStatus] = useState("");
  const [filterFrom, setFilterFrom] = useState("");
  const [filterTo, setFilterTo] = useState("");
  const [lastSync, setLastSync] = useState<Date | null>(null);
  const polling = useRef(false);
  const [truncated, setTruncated] = useState<{ orders: boolean; calls: boolean }>({
    orders: false,
    calls: false,
  });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [pushState, setPushState] = useState(pushPermissionState);
  const [expandedId, setExpandedId] = useState<number | null>(null);
  const [detail, setDetail] = useState<OrderDetail | null>(null);
  const [detailLoading, setDetailLoading] = useState(false);

  useEffect(() => {
    void registerCafe24ServiceWorker();
    setPushState(pushPermissionState());
  }, []);

  const loadSnapshot = useCallback(async () => {
    setLoading(true);
    setError(null);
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
    } catch (e) {
      const err = e as ApiError;
      setError(err.message || err.code);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadSnapshot();
  }, [loadSnapshot]);

  useEffect(() => {
    if (tab !== "live") return;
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
  }, [tab]);

  const loadHistory = useCallback(async () => {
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
    }
  }, [historyPage, filterStatus, filterTable, filterFrom, filterTo, pushToast]);

  useEffect(() => {
    if (tab !== "history") return;
    void loadHistory();
  }, [tab, loadHistory]);

  async function loadDetail(orderId: number) {
    setDetailLoading(true);
    try {
      const res = await staffGet<OrderDetail>(`staff/orders/${orderId}`);
      setDetail(res.data);
      setExpandedId(orderId);
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
      setExpandedId(null);
      setDetail(null);
    } finally {
      setDetailLoading(false);
    }
  }

  async function toggleDetail(orderId: number) {
    if (expandedId === orderId) {
      setExpandedId(null);
      setDetail(null);
      return;
    }
    await loadDetail(orderId);
  }

  async function advanceOrder(order: FeedOrder) {
    const next = NEXT[order.status];
    if (!next) return;
    const id = Number(order.id);
    setBusyId(id);
    try {
      await staffMutate(`staff/orders/${id}/status`, "PATCH", {
        status: next,
        version: Number(order.version),
      });
      pushToast(locale === "fa" ? "وضعیت به‌روز شد" : "Status updated", "success");
      await loadSnapshot();
      if (expandedId === id) await loadDetail(id);
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
      if (err.code === "version_conflict") {
        const current = (err.data?.current as OrderDetail | undefined) ?? null;
        if (current) {
          setDetail(current);
          setExpandedId(id);
        }
        await loadSnapshot();
      }
    } finally {
      setBusyId(null);
    }
  }

  async function cancelOrder(order: FeedOrder) {
    const id = Number(order.id);
    setBusyId(id);
    try {
      await staffMutate(`staff/orders/${id}/status`, "PATCH", {
        status: "cancelled",
        version: Number(order.version),
      });
      pushToast(locale === "fa" ? "سفارش لغو شد" : "Order cancelled", "success");
      await loadSnapshot();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
      if (err.code === "version_conflict") await loadSnapshot();
    } finally {
      setBusyId(null);
    }
  }

  async function ackCall(call: FeedCall) {
    const id = Number(call.id);
    setBusyId(id);
    try {
      await staffMutate(`staff/calls/${id}`, "PATCH", { status: "acknowledged" });
      await loadSnapshot();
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
      await loadSnapshot();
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
    const open = expandedId === id;
    return (
      <li key={String(o.id)} className="c24-cart-row" style={{ flexDirection: "column", alignItems: "stretch" }}>
        <div className="c24-row" style={{ justifyContent: "space-between" }}>
          <div>
            <strong>{o.public_code}</strong>
            <p className="c24-muted">
              {locale === "fa" ? "میز" : "Table"} {tableLabel(o)} · {stateLabel(locale, o.status)} · {stateLabel(locale, o.payment_status)}
            </p>
            <p>{formatPriceToman(locale, Number(o.total_toman) || 0)}</p>
            {o.created_at ? (
              <p className="c24-muted">{formatDateTime(locale, new Date(o.created_at))}</p>
            ) : null}
          </div>
          <div className="c24-row">
            <Button variant="secondary" onClick={() => void toggleDetail(id)}>
              {open
                ? locale === "fa"
                  ? "بستن"
                  : "Hide"
                : locale === "fa"
                  ? "جزئیات"
                  : "Details"}
            </Button>
            {live && next ? (
              <Button loading={busyId === id} onClick={() => void advanceOrder(o)}>
                {stateLabel(locale, next)}
              </Button>
            ) : null}
            {live && o.status !== "cancelled" && o.status !== "served" ? (
              <Button variant="danger" loading={busyId === id} onClick={() => void cancelOrder(o)}>
                {locale === "fa" ? "لغو" : "Cancel"}
              </Button>
            ) : null}
          </div>
        </div>
        {open ? (
          <div className="c24-lab-note">
            {detailLoading ? <Skeleton lines={3} /> : null}
            {detail && Number(detail.id) === id ? (
              <>
                {detail.note ? (
                  <p>
                    <strong>{locale === "fa" ? "یادداشت سفارش" : "Order note"}:</strong> {detail.note}
                  </p>
                ) : null}
                <ul className="c24-cart-list">
                  {detail.items.map((it, idx) => (
                    <li key={idx}>
                      <strong>
                        {locale === "en" ? it.name_en || it.name_fa : it.name_fa} × {it.quantity}
                      </strong>
                      <span className="c24-muted">
                        {" "}
                        {formatPriceToman(locale, it.unit_price_toman * it.quantity)}
                      </span>
                      {it.note ? <p className="c24-muted">{it.note}</p> : null}
                    </li>
                  ))}
                </ul>
                <h3 className="c24-section-title">{locale === "fa" ? "زمان‌خط" : "Timeline"}</h3>
                <ol className="c24-status-steps">
                  {detail.events.map((ev) => (
                    <li key={ev.id} className="is-done">
                      {stateLabel(locale, ev.type)}: {stateLabel(locale, ev.from_state ?? "—")} → {stateLabel(locale, ev.to_state ?? "—")}{" "}
                      <span className="c24-muted">{formatDateTime(locale, new Date(ev.created_at))}</span>
                    </li>
                  ))}
                </ol>
              </>
            ) : null}
          </div>
        ) : null}
      </li>
    );
  }

  return (
    <AppChrome
      title={t("entryStaff")}
      subtitle={locale === "fa" ? "سفارش‌ها و فراخوان‌های زنده" : "Live orders and calls"}
    >
      {window.cafe24Bootstrap?.logoutUrl && <a className="c24-linkish" href={window.cafe24Bootstrap.logoutUrl}>{locale === "fa" ? "خروج از حساب" : "Sign out"}</a>}
      <nav className="c24-panel-nav" aria-label={locale === "fa" ? "بخش‌ها" : "Sections"}>
        <Button variant={tab === "live" ? "primary" : "secondary"} onClick={() => setTab("live")}>
          {locale === "fa" ? "زنده" : "Live"}
        </Button>
        <Button
          variant={tab === "history" ? "primary" : "secondary"}
          onClick={() => setTab("history")}
        >
          {locale === "fa" ? "تاریخچه" : "History"}
        </Button>
        <Button variant="ghost" onClick={() => void loadSnapshot()}>
          {t("retry")}
        </Button>
        <Button
          variant="secondary"
          onClick={() => {
            void (async () => {
              const result = await subscribeStaffPush();
              setPushState(pushPermissionState());
              if (result === "subscribed") {
                pushToast(
                  locale === "fa" ? "اعلان فعال شد" : "Notifications enabled",
                  "success",
                );
              } else {
                pushToast(
                  locale === "fa"
                    ? `Push: ${result} — feed همچنان کار می‌کند`
                    : `Push: ${result} — feed still works`,
                  "danger",
                );
              }
            })();
          }}
        >
          {locale === "fa" ? `اعلان (${pushState})` : `Notify (${pushState})`}
        </Button>
      </nav>

      <p className="c24-sync" role="status">{lastSync ? `${locale === "fa" ? "آخرین همگام‌سازی" : "Last synced"}: ${formatDateTime(locale, lastSync)}` : locale === "fa" ? "در حال اتصال…" : "Connecting…"}</p>
      {loading ? <Skeleton lines={4} block /> : null}
      {error ? (
        <ErrorState
          title={t("errorTitle")}
          body={error}
          action={<Button onClick={() => void loadSnapshot()}>{t("retry")}</Button>}
        />
      ) : null}

      {tab === "live" && !loading ? (
        <>
          {truncated.orders || truncated.calls ? (
            <p className="c24-lab-note" role="status">
              {locale === "fa"
                ? "فهرست زنده کوتاه شده؛ برای بقیه به تاریخچه بروید."
                : "Live list truncated; use History for the rest."}
            </p>
          ) : null}
          <section className="c24-stack">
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
                      <strong>
                        {locale === "fa" ? "میز" : "Table"} {c.table_label || String(c.table_id)}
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
          </section>

          <section className="c24-stack">
            <h2 className="c24-section-title">
              {locale === "fa" ? "سفارش‌های فعال" : "Active orders"}
            </h2>
            {orders.length === 0 ? (
              <EmptyState
                title={locale === "fa" ? "سفارشی نیست" : "No active orders"}
                body={locale === "fa" ? "سفارش‌های باز اینجا هستند" : "Open orders show here"}
              />
            ) : (
              <ul className="c24-cart-list">{orders.map((o) => renderOrderCard(o, true))}</ul>
            )}
          </section>
        </>
      ) : null}

      {tab === "history" ? (
        <section className="c24-stack">
          <h2 className="c24-section-title">{locale === "fa" ? "تاریخچه" : "History"}</h2>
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
            <Input type="datetime-local" label={locale === "fa" ? "از (میلادی، تهران)" : "From (Gregorian, Tehran)"} value={filterFrom} onChange={e => { setFilterFrom(e.target.value); setHistoryPage(1); }} />
            <Input type="datetime-local" label={locale === "fa" ? "تا (میلادی، تهران)" : "To (Gregorian, Tehran)"} value={filterTo} onChange={e => { setFilterTo(e.target.value); setHistoryPage(1); }} />
            <Button variant="secondary" onClick={() => void loadHistory()}>
              {t("retry")}
            </Button>
          </div>
          {history.length === 0 ? (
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
    </AppChrome>
  );
}
