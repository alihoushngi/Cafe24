import { useEffect, useRef, useState } from "react";
import { apiFetch, fetchCategories, fetchProducts, staffGet, type ApiError, type Envelope } from "@/api/client";
import { useLocale } from "@/locale/LocaleContext";
import { formatNumber, formatPriceToman } from "@/locale/format";
import { Button } from "@/ui/Button";
import { Dialog } from "@/ui/Dialog";
import { ProductCard } from "@/menu/ProductCard";
import { menuCategories } from "@/menu/menuFeed";
import type { PublicCategory } from "@/types/catalog";
import "@/menu/menu.css";
import { Input } from "@/ui/Input";
import { QuantityControl } from "@/ui/QuantityControl";
import { Skeleton } from "@/ui/Skeleton";
import type { PublicProduct } from "@/types/catalog";

type Line = { product_id: number; quantity: number; expected_unit_price_toman: number; name: string; note: string };
type Intent = { key: string; table_id: number; items: Line[]; note: string };
type Table = { id: number; label: string };
type PriceChange = {
  product_id: number;
  expected?: number;
  current_price?: number;
  reason?: string;
};

function isDefinitiveRejection(err: ApiError): boolean {
  const status = err.data?.status;
  if (typeof status !== "number") return false;
  if (status >= 500 || status === 408 || status === 429) return false;
  return status >= 400 && status < 500;
}

function reconcileLines(lines: Line[], changes: PriceChange[]): Line[] {
  return lines.flatMap((line) => {
    const hit = changes.find((c) => c.product_id === line.product_id);
    if (!hit) return [line];
    if (hit.reason === "missing" || hit.reason === "unavailable") return [];
    if (typeof hit.current_price === "number") {
      return [{ ...line, expected_unit_price_toman: hit.current_price }];
    }
    return [line];
  });
}

export function TableOrder({ onCreated }: { onCreated: () => Promise<void> }) {
  const { locale } = useLocale();
  const fa = locale === "fa";
  const storage = `cafe24.staff-order.${window.cafe24Bootstrap?.userId ?? 0}`;
  const [pending, setPending] = useState<Intent | null>(() => {
    try { return JSON.parse(localStorage.getItem(storage) || "null") as Intent | null; } catch { return null; }
  });
  const [tables, setTables] = useState<Table[]>([]);
  const [categories, setCategories] = useState<PublicCategory[]>([]);
  const [products, setProducts] = useState<PublicProduct[]>([]);
  const [tableId, setTableId] = useState(pending ? String(pending.table_id) : "");
  const [lines, setLines] = useState<Line[]>(pending?.items ?? []);
  const [note, setNote] = useState(pending?.note ?? "");
  const [search, setSearch] = useState("");
  const [busy, setBusy] = useState(false);
  const submitting = useRef(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [success, setSuccess] = useState("");
  const [reviewOpen, setReviewOpen] = useState(false);

  useEffect(() => {
    const dock = document.querySelector(".c24-ops-dock");
    if (!(dock instanceof HTMLElement)) return;
    const sync = () => {
      const height = Math.ceil(dock.getBoundingClientRect().height);
      document.documentElement.style.setProperty("--c24-dock-clearance", `${height + 12}px`);
    };
    sync();
    const observer = new ResizeObserver(sync);
    observer.observe(dock);
    window.addEventListener("resize", sync);
    return () => {
      observer.disconnect();
      window.removeEventListener("resize", sync);
    };
  }, []);

  async function load() {
    const soft = products.length > 0;
    if (!soft) setLoading(true);
    setError("");
    try {
      const [ts, first, cats] = await Promise.all([staffGet<Table[]>("staff/order-tables"), fetchProducts(new URLSearchParams({ per_page: "100" })), fetchCategories()]);
      setCategories(menuCategories(cats.data, null));
      const all = [...first.data];
      for (let page = 2; page <= (first.meta?.total_pages ?? 1); page++) {
        all.push(...(await fetchProducts(new URLSearchParams({ per_page: "100", page: String(page) }))).data);
      }
      setTables(ts.data); setProducts(all);
      if (!pending) setLines(prev => prev.map(line => {
        const p = all.find(p => p.id === line.product_id);
        return p ? { ...line, expected_unit_price_toman: p.price_toman } : line;
      }));
    } catch (e) { setError((e as ApiError).message || (fa ? "دریافت منو ناموفق بود" : "Could not load menu")); }
    finally { setLoading(false); }
  }
  // Locale changes preserve the current table and draft.
  // eslint-disable-next-line react-hooks/exhaustive-deps
  useEffect(() => { void load(); }, []);

  function qtyOf(productId: number): number {
    return lines.filter((l) => l.product_id === productId).reduce((n, l) => n + l.quantity, 0);
  }

  function setProductQuantity(p: PublicProduct, quantity: number) {
    setSuccess("");
    setLines((prev) => {
      const nextQty = Math.max(0, Math.min(99, Math.trunc(quantity)));
      if (nextQty <= 0) return prev.filter((l) => l.product_id !== p.id);
      const existing = prev.find((l) => l.product_id === p.id);
      if (existing) return prev.map((l) => (l.product_id === p.id ? { ...l, quantity: nextQty } : l));
      if (prev.length >= 50) return prev;
      return [...prev, {
        product_id: p.id,
        quantity: nextQty,
        expected_unit_price_toman: p.price_toman,
        name: fa ? p.name_fa : p.name_en || p.name_fa,
        note: "",
      }];
    });
  }

  function add(p: PublicProduct) {
    setProductQuantity(p, qtyOf(p.id) + 1);
  }

  function resetDraft() {
    localStorage.removeItem(storage);
    setPending(null);
    setLines([]);
    setNote("");
    setReviewOpen(false);
    setError("");
    setSuccess("");
  }

  async function submit() {
    if (submitting.current || (!pending && (!tableId || !lines.length))) return;
    submitting.current = true; setBusy(true); setError(""); setSuccess("");
    const intent = pending ?? { key: crypto.randomUUID(), table_id: Number(tableId), items: lines, note };
    try {
      // Persist before transmission; ambiguous failures reuse the exact key/body.
      localStorage.setItem(storage, JSON.stringify(intent));
      setPending(intent);
      const res = await apiFetch<Envelope<{ public_code: string; table_label: string }>>("staff/orders", {
        method: "POST", headers: { "Idempotency-Key": intent.key }, body: JSON.stringify(intent),
      }, { staff: true });
      localStorage.removeItem(storage); setPending(null); setLines([]); setNote(""); setReviewOpen(false);
      setSuccess(fa ? `سفارش ${res.data.public_code} برای میز ${res.data.table_label} ثبت شد` : `Order ${res.data.public_code} placed for table ${res.data.table_label}`);
      await onCreated();
    } catch (e) {
      const err = e as ApiError;
      if (["price_changed", "price_conflict", "product_unavailable"].includes(err.code)) {
        const changes = (err.data?.changes ?? []) as PriceChange[];
        setLines((prev) => reconcileLines(prev, changes));
        localStorage.removeItem(storage);
        setPending(null);
        setError(err.message || (fa ? "قیمت یا موجودی تغییر کرده؛ پیش‌نویس قابل ویرایش است." : "Price or availability changed; draft remains editable."));
      } else if (isDefinitiveRejection(err)) {
        localStorage.removeItem(storage);
        setPending(null);
        setError(err.message || (fa ? "سفارش رد شد؛ پیش‌نویس را اصلاح کنید." : "Order rejected; edit the draft and try again."));
      } else {
        setError(err.message || (fa ? "پاسخ قطعی نرسید؛ همان سفارش را دوباره پیگیری کنید." : "No confirmed response. Retry this same order."));
      }
    } finally { submitting.current = false; setBusy(false); }
  }

  const total = lines.reduce((sum, l) => sum + l.quantity * l.expected_unit_price_toman, 0);
  const totalQty = lines.reduce((sum, l) => sum + l.quantity, 0);
  const query = search.trim().toLocaleLowerCase().replace(/[يى]/g, "ی").replace(/ك/g, "ک");
  const visible = products.filter(p => `${p.name_fa} ${p.name_en ?? ""}`.toLocaleLowerCase().replace(/[يى]/g, "ی").replace(/ك/g, "ک").includes(query));
  const tableReady = tables.some((t) => String(t.id) === tableId);
  const locked = busy || !!pending;

  return <section className={`c24-stack c24-table-order${totalQty > 0 ? " c24-table-order--draft" : ""}`} aria-label={fa ? "ثبت سفارش میز" : "Place table order"}>
    <h2 className="c24-section-title">{fa ? "سفارش جدید برای میز" : "New table order"}</h2>
    {success && <p role="status" className="c24-lab-note">{success}</p>}
    {error && !reviewOpen ? <p role="alert">{error}</p> : null}
    {pending && <p role="status">{fa ? "یک سفارش در انتظار تأیید است. برای جلوگیری از سفارش تکراری، ابتدا ثبت همین سفارش را پیگیری کنید." : "An order is awaiting confirmation. Retry this order before starting another."}</p>}
    <Button variant="ghost" disabled={busy || (loading && !products.length)} onClick={() => void load()}>{fa ? "تازه‌سازی میزها و منو" : "Refresh tables and menu"}</Button>
    <label className="c24-field"><span className="c24-field__label">{fa ? "میز سفارش" : "Order table"}</span>
      <select className="c24-input" value={tableId} disabled={locked} onChange={e => setTableId(e.target.value)}>
        <option value="">{fa ? "میز را انتخاب کنید" : "Choose a table"}</option>
        {tables.map(t => <option key={t.id} value={t.id}>{fa ? "میز" : "Table"} {t.label.replace(/^میز\s+/, "")}</option>)}
      </select>
    </label>
    {!loading && !tables.length && <p>{fa ? "میز فعالی وجود ندارد." : "No active tables."}</p>}
    <Input type="search" label={fa ? "جست‌وجوی منو" : "Search menu"} value={search} onChange={e => setSearch(e.target.value)} />
    {loading && !products.length ? <div role="status" aria-busy="true"><span className="c24-sr-only">{fa ? "در حال دریافت منو" : "Loading menu"}</span><Skeleton lines={4} block /></div> : null}
    {!loading && !products.length ? <p>{fa ? "محصولی پیدا نشد." : "No products found."}</p> : null}
    {products.length && !visible.length ? <p>{fa ? "محصولی پیدا نشد." : "No products found."}</p> : null}
    {visible.length ? (
      <div className="c24-customer c24-staff-menu" aria-busy={loading || undefined}>{categories.map(category => {
        const items = visible.filter(p => (categories.find(c => c.id === p.primary_category_id && p.categories.includes(c.id)) || categories.find(c => p.categories.includes(c.id)))?.id === category.id);
        return items.length ? <section key={category.id} className="c24-menu-group"><h3>{category.name_fa}</h3><ul className="c24-product-grid">{items.map(p => {
          const qty = qtyOf(p.id);
          const disabledCard = !p.available || !tableId || locked || (lines.length >= 50 && qty === 0);
          return <li key={p.id}><ProductCard product={p}>{qty > 0 ? (
            <QuantityControl
              value={qty}
              min={0}
              max={99}
              disabled={disabledCard}
              label={fa ? `تعداد ${p.name_fa}` : `${p.name_fa} quantity`}
              decreaseLabel={fa ? `کم کردن ${p.name_fa}` : `Decrease ${p.name_fa}`}
              increaseLabel={fa ? `افزودن ${p.name_fa}` : `Increase ${p.name_fa}`}
              onChange={(next) => setProductQuantity(p, next)}
            />
          ) : (
            <Button className="c24-card-add" disabled={disabledCard || !p.available} onClick={() => add(p)}>{p.available ? (fa ? "افزودن" : "Add") : (fa ? "ناموجود" : "Unavailable")}</Button>
          )}</ProductCard></li>;
        })}</ul></section> : null;
      })}</div>
    ) : null}

    {totalQty > 0 ? (
      <div className="c24-order-sticky" role="region" aria-label={fa ? "خلاصه سفارش" : "Order summary"}>
        <div className="c24-order-sticky__meta">
          <strong>{fa ? `${formatNumber(locale, totalQty)} قلم` : `${formatNumber(locale, totalQty)} items`}</strong>
          <span>{formatPriceToman(locale, total)}</span>
        </div>
        <Button type="button" disabled={!pending && (!tableReady || !lines.length)} onClick={() => setReviewOpen(true)}>
          {fa ? "مشاهده جزئیات و ثبت سفارش" : "Review and place order"}
        </Button>
      </div>
    ) : null}

    <Dialog
      open={reviewOpen}
      variant="sheet"
      title={fa ? "بازبینی و ثبت سفارش" : "Review order"}
      closeLabel={fa ? "بستن" : "Close"}
      onClose={() => setReviewOpen(false)}
      actions={
        <div className="c24-stack">
          <Button loading={busy} disabled={!pending && (!lines.length || !tableReady)} onClick={() => void submit()}>
            {pending ? (fa ? "پیگیری ثبت همین سفارش" : "Retry this order") : (fa ? `ثبت سفارش میز ${tables.find(t => String(t.id) === tableId)?.label ?? "—"}` : `Place order · table ${tables.find(t => String(t.id) === tableId)?.label ?? "—"}`)}
          </Button>
          <Button variant="ghost" disabled={busy} onClick={resetDraft}>{fa ? "پاک‌کردن پیش‌نویس" : "Clear draft"}</Button>
        </div>
      }
    >
      <ul className="c24-cart-list">{lines.map(l => <li key={l.product_id} className="c24-stack c24-lab-note">
        <strong>{l.name}</strong>
        <div className="c24-row">
          <QuantityControl
            value={l.quantity}
            min={0}
            max={99}
            disabled={locked}
            label={fa ? `تعداد ${l.name}` : `${l.name} quantity`}
            decreaseLabel={fa ? `کم کردن ${l.name}` : `Decrease ${l.name}`}
            increaseLabel={fa ? `افزودن ${l.name}` : `Increase ${l.name}`}
            onChange={(q) => setLines((prev) => {
              if (q <= 0) return prev.filter((x) => x.product_id !== l.product_id);
              return prev.map((x) => x.product_id === l.product_id ? { ...x, quantity: q } : x);
            })}
          />
        </div>
        <Input label={fa ? `یادداشت ${l.name}` : `${l.name} note`} maxLength={300} value={l.note} disabled={locked} onChange={e => setLines(prev => prev.map(x => x.product_id === l.product_id ? { ...x, note: e.target.value } : x))} />
        <p>{formatPriceToman(locale, l.expected_unit_price_toman * l.quantity)}</p>
      </li>)}</ul>
      <Input label={fa ? "یادداشت سفارش" : "Order note"} maxLength={1000} value={note} disabled={locked} onChange={e => setNote(e.target.value)} />
      <strong>{fa ? "مجموع" : "Total"}: {formatPriceToman(locale, total)}</strong>
      {error && <p role="alert">{error}</p>}
    </Dialog>
  </section>;
}
