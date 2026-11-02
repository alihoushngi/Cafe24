import { useCallback, useEffect, useState } from "react";
import { AppChrome } from "@/app/AppChrome";
import { useLocale } from "@/locale/LocaleContext";
import { formatPriceToman } from "@/locale/format";
import { Button } from "@/ui/Button";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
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
  status: string;
  payment_status: string;
  total_toman: number | string;
  version: number | string;
};

type FeedCall = {
  id: number | string;
  table_id: number | string;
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

export function StaffApp() {
  const { locale, t } = useLocale();
  const { pushToast } = useToast();
  const [tab, setTab] = useState<Tab>("live");
  const [orders, setOrders] = useState<FeedOrder[]>([]);
  const [calls, setCalls] = useState<FeedCall[]>([]);
  const [history, setHistory] = useState<FeedOrder[]>([]);
  const [cursor, setCursor] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const [pushState, setPushState] = useState(pushPermissionState);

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
      }>("staff/feed?after_event_id=0");
      setOrders(res.data.snapshot?.orders ?? []);
      setCalls(res.data.snapshot?.calls ?? []);
      setCursor(res.data.cursor ?? 0);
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
    const poll = async () => {
      try {
        const res = await staffGet<{
          events: Array<{ id: number; type: string }>;
          cursor: number;
          snapshot?: { orders: FeedOrder[]; calls: FeedCall[] };
        }>(`staff/feed?after_event_id=${cursor}`);
        if (cancelled) return;
        if (res.data.snapshot) {
          setOrders(res.data.snapshot.orders ?? []);
          setCalls(res.data.snapshot.calls ?? []);
        } else if ((res.data.events?.length ?? 0) > 0) {
          await loadSnapshot();
          return;
        }
        setCursor(res.data.cursor ?? cursor);
      } catch (e) {
        const err = e as ApiError;
        if (err.code === "requires_full_refresh") {
          await loadSnapshot();
        }
      }
    };
    const id = window.setInterval(() => void poll(), 3000);
    return () => {
      cancelled = true;
      window.clearInterval(id);
    };
  }, [tab, cursor, loadSnapshot]);

  useEffect(() => {
    if (tab !== "history") return;
    let cancelled = false;
    (async () => {
      try {
        const res = await staffGet<FeedOrder[]>("staff/orders?per_page=50");
        if (!cancelled) setHistory(Array.isArray(res.data) ? res.data : []);
      } catch (e) {
        const err = e as ApiError;
        if (!cancelled) pushToast(err.message || err.code, "danger");
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [tab, pushToast]);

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
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
      if (err.code === "version_conflict") await loadSnapshot();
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
      await staffMutate(`staff/calls/${id}`, "PATCH", { status: "closed" });
      await loadSnapshot();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusyId(null);
    }
  }

  return (
    <AppChrome
      title={t("entryStaff")}
      subtitle={locale === "fa" ? "سفارش‌ها و فراخوان‌های زنده" : "Live orders and calls"}
    >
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
              } else if (result === "denied") {
                pushToast(
                  locale === "fa" ? "مجوز اعلان رد شد؛ feed فعال است" : "Permission denied; feed still works",
                  "danger",
                );
              } else if (result === "unsupported") {
                pushToast(
                  locale === "fa"
                    ? "Push در این مرورگر/پیکربندی پشتیبانی نمی‌شود"
                    : "Push unsupported in this browser/config",
                  "danger",
                );
              } else {
                pushToast(
                  locale === "fa" ? "فعال‌سازی Push ناموفق" : "Push enable failed",
                  "danger",
                );
              }
            })();
          }}
        >
          {locale === "fa" ? `اعلان (${pushState})` : `Notify (${pushState})`}
        </Button>
      </nav>

      {loading ? <Skeleton lines={4} block /> : null}
      {error ? (
        <ErrorState
          title={t("errorTitle")}
          body={error}
          action={<Button onClick={() => void loadSnapshot()}>{t("retry")}</Button>}
        />
      ) : null}

      {tab === "live" && !loading && !error ? (
        <>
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
                        {locale === "fa" ? "میز" : "Table"} {String(c.table_id)}
                      </strong>
                      <p className="c24-muted">{c.status}</p>
                    </div>
                    <div className="c24-row">
                      {c.status === "open" ? (
                        <Button
                          loading={busyId === Number(c.id)}
                          onClick={() => void ackCall(c)}
                        >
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
            <h2 className="c24-section-title">{locale === "fa" ? "سفارش‌های فعال" : "Active orders"}</h2>
            {orders.length === 0 ? (
              <EmptyState
                title={locale === "fa" ? "سفارشی نیست" : "No active orders"}
                body={locale === "fa" ? "سفارش‌های باز اینجا هستند" : "Open orders show here"}
              />
            ) : (
              <ul className="c24-cart-list">
                {orders.map((o) => {
                  const next = NEXT[o.status];
                  return (
                    <li key={String(o.id)} className="c24-cart-row">
                      <div>
                        <strong>{o.public_code}</strong>
                        <p className="c24-muted">
                          {o.table_label_snapshot
                            ? `${locale === "fa" ? "میز" : "Table"} ${o.table_label_snapshot}`
                            : ""}{" "}
                          · {o.status} · {o.payment_status}
                        </p>
                        <p>{formatPriceToman(locale, Number(o.total_toman) || 0)}</p>
                      </div>
                      <div className="c24-row">
                        {next ? (
                          <Button
                            loading={busyId === Number(o.id)}
                            onClick={() => void advanceOrder(o)}
                          >
                            {next}
                          </Button>
                        ) : null}
                        {o.status !== "cancelled" && o.status !== "served" ? (
                          <Button
                            variant="danger"
                            loading={busyId === Number(o.id)}
                            onClick={() => void cancelOrder(o)}
                          >
                            {locale === "fa" ? "لغو" : "Cancel"}
                          </Button>
                        ) : null}
                      </div>
                    </li>
                  );
                })}
              </ul>
            )}
          </section>
        </>
      ) : null}

      {tab === "history" ? (
        <section className="c24-stack">
          <h2 className="c24-section-title">{locale === "fa" ? "تاریخچه" : "History"}</h2>
          {history.length === 0 ? (
            <EmptyState
              title={locale === "fa" ? "خالی" : "Empty"}
              body={locale === "fa" ? "سفارشی در فهرست نیست" : "No orders in list"}
            />
          ) : (
            <div className="c24-table-wrap">
              <table className="c24-table">
                <thead>
                  <tr>
                    <th>{locale === "fa" ? "کد" : "Code"}</th>
                    <th>{locale === "fa" ? "وضعیت" : "Status"}</th>
                    <th>{locale === "fa" ? "مبلغ" : "Total"}</th>
                  </tr>
                </thead>
                <tbody>
                  {history.map((o) => (
                    <tr key={String(o.id)}>
                      <td>{o.public_code}</td>
                      <td>
                        {o.status} / {o.payment_status}
                      </td>
                      <td>{formatPriceToman(locale, Number(o.total_toman) || 0)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      ) : null}
    </AppChrome>
  );
}
