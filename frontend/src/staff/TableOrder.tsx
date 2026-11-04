import { useEffect, useRef, useState } from "react";
import { apiFetch, fetchCategories, fetchProducts, staffGet, type ApiError, type Envelope } from "@/api/client";
import { useLocale } from "@/locale/LocaleContext";
import { formatPriceToman } from "@/locale/format";
import { Button } from "@/ui/Button";
import { ProductCard } from "@/menu/ProductCard";
import { menuCategories } from "@/menu/menuFeed";
import type { PublicCategory } from "@/types/catalog";
import "@/menu/menu.css";
import { Input } from "@/ui/Input";
import { Skeleton } from "@/ui/Skeleton";
import type { PublicProduct } from "@/types/catalog";

type Line = { product_id: number; quantity: number; expected_unit_price_toman: number; name: string; note: string };
type Intent = { key: string; table_id: number; items: Line[]; note: string };
type Table = { id: number; label: string };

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

  function add(p: PublicProduct) {
    setSuccess("");
    setLines(prev => {
      const existing = prev.find(l => l.product_id === p.id);
      if (existing) return prev.map(l => l.product_id === p.id ? { ...l, quantity: Math.min(99, l.quantity + 1) } : l);
      return [...prev, { product_id: p.id, quantity: 1, expected_unit_price_toman: p.price_toman, name: fa ? p.name_fa : p.name_en || p.name_fa, note: "" }];
    });
  }

  async function submit() {
    if (submitting.current || (!pending && (!tableId || !lines.length))) return;
    submitting.current = true; setBusy(true); setError(""); setSuccess("");
    const intent = pending ?? { key: crypto.randomUUID(), table_id: Number(tableId), items: lines, note };
    try {
      // Persist before transmission; retries after a lost response reuse the exact key/body.
      localStorage.setItem(storage, JSON.stringify(intent));
      setPending(intent);
      const res = await apiFetch<Envelope<{ public_code: string; table_label: string }>>("staff/orders", {
        method: "POST", headers: { "Idempotency-Key": intent.key }, body: JSON.stringify(intent),
      }, { staff: true });
      localStorage.removeItem(storage); setPending(null); setLines([]); setNote("");
      setSuccess(fa ? `سفارش ${res.data.public_code} برای میز ${res.data.table_label} ثبت شد` : `Order ${res.data.public_code} placed for table ${res.data.table_label}`);
      await onCreated();
    } catch (e) {
      const err = e as ApiError;
      if (err.data?.status && err.data.status < 500 && err.code !== "idempotency_conflict") {
        localStorage.removeItem(storage); setPending(null);
      }
      setError(err.message || (fa ? "پاسخ قطعی نرسید؛ همان سفارش را دوباره پیگیری کنید." : "No confirmed response. Retry this same order."));
    } finally { submitting.current = false; setBusy(false); }
  }

  const total = lines.reduce((sum, l) => sum + l.quantity * l.expected_unit_price_toman, 0);
  const query = search.trim().toLocaleLowerCase().replace(/[يى]/g, "ی").replace(/ك/g, "ک");
  const visible = products.filter(p => `${p.name_fa} ${p.name_en ?? ""}`.toLocaleLowerCase().replace(/[يى]/g, "ی").replace(/ك/g, "ک").includes(query));
  return <section className="c24-stack" aria-label={fa ? "ثبت سفارش میز" : "Place table order"}>
    <h2 className="c24-section-title">{fa ? "سفارش جدید برای میز" : "New table order"}</h2>
    {success && <p role="status" className="c24-lab-note">{success}</p>}
    {error && <p role="alert">{error}</p>}
    {pending && <p role="status">{fa ? "یک سفارش در انتظار تأیید است. برای جلوگیری از سفارش تکراری، ابتدا ثبت همین سفارش را پیگیری کنید." : "An order is awaiting confirmation. Retry this order before starting another."}</p>}
    <Button variant="ghost" disabled={busy || (loading && !products.length)} onClick={() => void load()}>{fa ? "تازه‌سازی میزها و منو" : "Refresh tables and menu"}</Button>
    <label className="c24-field"><span className="c24-field__label">{fa ? "میز سفارش" : "Order table"}</span>
      <select className="c24-input" value={tableId} disabled={busy || !!pending} onChange={e => setTableId(e.target.value)}>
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
        return items.length ? <section key={category.id} className="c24-menu-group"><h3>{category.name_fa}</h3><ul className="c24-product-grid">{items.map(p => <li key={p.id}><ProductCard product={p}><Button className="c24-card-add" disabled={!p.available || !tableId || busy || !!pending || (lines.length >= 50 && !lines.some(l => l.product_id === p.id))} onClick={() => add(p)}>{p.available ? `افزودن (${lines.filter(l => l.product_id === p.id).reduce((n,l) => n + l.quantity, 0).toLocaleString("fa-IR")})` : "ناموجود"}</Button></ProductCard></li>)}</ul></section> : null;
      })}</div>
    ) : null}
    <h3 className="c24-section-title">{fa ? "فهرست سفارش" : "Order summary"}</h3>
    <ul className="c24-cart-list">{lines.map(l => <li key={l.product_id} className="c24-stack c24-lab-note">
      <strong>{l.name}</strong>
      <div className="c24-row">
        <Input type="number" min={1} max={99} step={1} label={fa ? `تعداد ${l.name}` : `${l.name} quantity`} value={l.quantity} disabled={busy || !!pending} onChange={e => setLines(prev => prev.map(x => x.product_id === l.product_id ? { ...x, quantity: Math.max(1, Math.min(99, Math.trunc(Number(e.target.value) || 1))) } : x))} />
        <Button variant="ghost" disabled={busy || !!pending} onClick={() => setLines(prev => prev.filter(x => x.product_id !== l.product_id))}>{fa ? `حذف ${l.name}` : `Remove ${l.name}`}</Button>
      </div>
      <Input label={fa ? `یادداشت ${l.name}` : `${l.name} note`} maxLength={300} value={l.note} disabled={busy || !!pending} onChange={e => setLines(prev => prev.map(x => x.product_id === l.product_id ? { ...x, note: e.target.value } : x))} />
      <p>{formatPriceToman(locale, l.expected_unit_price_toman * l.quantity)}</p>
    </li>)}</ul>
    <Input label={fa ? "یادداشت سفارش" : "Order note"} maxLength={1000} value={note} disabled={busy || !!pending} onChange={e => setNote(e.target.value)} />
    <strong>{fa ? "مجموع" : "Total"}: {formatPriceToman(locale, total)}</strong>
    <Button loading={busy} disabled={!pending && (!lines.length || !tables.some(t => String(t.id) === tableId))} onClick={() => void submit()}>
      {pending ? (fa ? "پیگیری ثبت همین سفارش" : "Retry this order") : (fa ? `ثبت سفارش میز ${tables.find(t => String(t.id) === tableId)?.label ?? "—"}` : `Place order · table ${tables.find(t => String(t.id) === tableId)?.label ?? "—"}`)}
    </Button>
  </section>;
}
