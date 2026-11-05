import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useLocale } from "@/locale/LocaleContext";
import { formatPriceToman, formatDateTime, formatNumber } from "@/locale/format";
import { AppChrome } from "@/app/AppChrome";
import { Button } from "@/ui/Button";
import { QrScanner } from "./QrScanner";
import { OrderItems, type OrderItem } from "@/ui/OrderItems";
import { fetchProducts } from "@/api/client";
import { ProductCard } from "./ProductCard";
import { Search } from "@/ui/Search";
import { categoryImage } from "./categoryImage";
import { QuantityControl } from "@/ui/QuantityControl";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { Skeleton } from "@/ui/Skeleton";
import { Dialog } from "@/ui/Dialog";
import { useToast } from "@/ui/Toast";
import type { PublicCategory, PublicProduct } from "@/types/catalog";
import { apiFetch, createOrder, exchangeSession, fetchMyOrders, fetchOrderByKey, fetchProduct, fetchSession, type ApiError, type Envelope } from "@/api/client";
import { acceptPriceUpdates, addLine, applyPriceChanges, cartTotal, clearCart, loadCart, saveCart, setProductQuantity, setLineQuantity, type CartLine } from "./cartStore";
import { archiveUnresolvedIntent, buildIntent, clearIntent, intentMatchesSession, loadIntent, saveIntent, type OrderIntent } from "./orderIntent";
import { MenuIcon } from "./MenuIcons";
import { menuRoute, type View } from "./menuRoute";
import { useMenuFeed } from "./useMenuFeed";
import { FoodImage } from "@/ui/FoodImage";
import "./menu.css";

type Session = { session_ref: string; table: { id: number; label: string }; csrf_token: string };
type Order = { id: number; version: number; public_code: string; table_label: string; status: string; payment_status: string; total_toman: number; note?: string; created_at: string; items?: (OrderItem & { product_id: number; name_en: string | null })[] };
function categoryPath(categories: PublicCategory[], selected: PublicCategory | undefined): PublicCategory[] {
  const path: PublicCategory[] = [];
  let current = selected;
  while (current && !path.some(c => c.id === current?.id)) {
    path.unshift(current);
    const parent = current.parent_id;
    current = categories.find(c => c.id === parent);
  }
  return path;
}
export function MenuApp() {
  const { locale, t } = useLocale();
  const { pushToast } = useToast();
  const fa = locale === "fa";
  const text = (f: string, e: string) => fa ? f : e;
  const [url, setUrl] = useState(() => menuRoute(location.search));
  const [refresh, setRefresh] = useState(0);
  const [search, setSearch] = useState("");
  const [query, setQuery] = useState("");
  const { categories, groups, loading, loadingMore, error, hasMore, loadMore } = useMenuFeed(url.category, query, refresh);
  const [ordersLoading, setOrdersLoading] = useState(false);
  const [sessionLoading, setSessionLoading] = useState(true);
  const sentinel = useRef<HTMLDivElement>(null);
  const products = groups.flatMap(g => g.products);
  const [product, setProduct] = useState<PublicProduct | null>(null);
  const [productLoading, setProductLoading] = useState(false);
  const [galleryIndex, setGalleryIndex] = useState(0);
  const [qty, setQty] = useState(1);
  const [note, setNote] = useState("");
  const [orderNote, setOrderNote] = useState("");
  const [cart, setCart] = useState<CartLine[]>(loadCart);
  const [persistWarn, setPersistWarn] = useState(false);
  const [session, setSession] = useState<Session | null>(null);
  const [sessionMessage, setSessionMessage] = useState("");
  const [confirmTable, setConfirmTable] = useState<string | null>(null);
  const [intent, setIntent] = useState<OrderIntent | null>(loadIntent);
  const [busy, setBusy] = useState(false);
  const requestLock = useRef(false);
  const [confirmSubmit, setConfirmSubmit] = useState(false);
  const [priceOpen, setPriceOpen] = useState(false);
  const [newSessionOpen, setNewSessionOpen] = useState(false);
  const [order, setOrder] = useState<Order | null>(null);
  const [orderError, setOrderError] = useState("");
  const [orders, setOrders] = useState<Order[]>([]);
  const [orderPage, setOrderPage] = useState(1);
  const [orderPages, setOrderPages] = useState(1);
  const [rating, setRating] = useState(5);
  const [review, setReview] = useState("");
  const [reviewDone, setReviewDone] = useState(false);
  const [scannerOpen, setScannerOpen] = useState(false);
  const [editing, setEditing] = useState<Order | null>(null);
  const [editOpen, setEditOpen] = useState(false);
  const [editLoading, setEditLoading] = useState(false);
  const [editProducts, setEditProducts] = useState<PublicProduct[]>([]);
  const [editLines, setEditLines] = useState<NonNullable<Order["items"]>>([]);
  const [editNote, setEditNote] = useState("");
  const [callOpen, setCallOpen] = useState(false);
  const [call, setCall] = useState<{ status: string } | null>(null);
  const name = (p: { name_fa: string; name_en: string | null }) => !fa && p.name_en ? p.name_en : p.name_fa;
  const total = useMemo(() => cartTotal(cart), [cart]);
  const pending = !!intent && intent.status !== "confirmed";
  const locked = busy || pending;
  const mismatch = !!intent && !!session && !intentMatchesSession(intent, session);
  const hasConflicts = cart.some(l => l.priceConflict || l.unavailableReason);
  const brand = fa ? window.cafe24Bootstrap?.brandNameFa || "کافه ۲۴" : window.cafe24Bootstrap?.brandNameEn || "Cafe 24";

  const navigate = useCallback((view: View, extra: { product?: number; category?: number | null; track?: string } = {}) => {
    const u = new URL(location.href);
    ["view", "product", "track", "orders"].forEach(k => u.searchParams.delete(k));
    if (view !== "menu" && view !== "status") u.searchParams.set("view", view);
    if (extra.product) u.searchParams.set("product", String(extra.product));
    if (extra.track) u.searchParams.set("track", extra.track);
    if (extra.category !== undefined) { if (extra.category) u.searchParams.set("category", String(extra.category)); else u.searchParams.delete("category"); }
    const changedPage = view !== menuRoute(location.search).view || extra.category !== undefined;
    history.pushState({}, "", u); setUrl(menuRoute(location.search));
    if (changedPage) {
      window.scrollTo({ top: 0, behavior: "instant" });
      requestAnimationFrame(() => document.getElementById("c24-main-content")?.focus({ preventScroll: true }));
    }
  }, []);
  useEffect(() => { const pop = () => setUrl(menuRoute(location.search)); addEventListener("popstate", pop); return () => removeEventListener("popstate", pop); }, []);
  useEffect(() => { const id = setTimeout(() => { setQuery(search.trim()); }, 250); return () => clearTimeout(id); }, [search]);
  useEffect(() => { setPersistWarn(!saveCart(cart).ok); }, [cart]);
  useEffect(() => {
    const invalidate = () => {
      setSession(null); setCall(null); setOrder(null); setOrders([]);
      setEditing(null); setEditOpen(false); setConfirmSubmit(false);
      setSessionMessage("نشست میز پایان یافته؛ دوباره QR میز را اسکن کنید. سبد شما حفظ شده است.");
      // Preserve cart, notes and unresolved intent: expiry does not prove an order failed.
    };
    window.addEventListener("cafe24:session-invalid", invalidate);
    return () => window.removeEventListener("cafe24:session-invalid", invalidate);
  }, []);
  useEffect(() => {
    let active = true;
    setSessionLoading(true);
    const token = new URLSearchParams(location.search).get("t");
    const load = token ? exchangeSession({ table_token: token }) : fetchSession();
    void load.then(res => {
      if (!active) return;
      setSession(res.data);
      if (token) { const u = new URL(location.href); u.searchParams.delete("t"); history.replaceState({}, "", u); }
    }).catch((e: ApiError) => {
      if (!active) return;
      if (e.code === "table_change_requires_confirmation" && token) setConfirmTable(token);
      else setSessionMessage(e.code === "auth_required" ? "" : e.message || e.code);
    }).finally(() => { if (active) setSessionLoading(false); });
    return () => { active = false; };
  }, []);
  useEffect(() => {
    if (url.view !== "menu" || loading || error || !hasMore || !sentinel.current || !("IntersectionObserver" in window)) return;
    const observer = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) loadMore();
    }, { rootMargin: "350px" });
    observer.observe(sentinel.current);
    return () => observer.disconnect();
  }, [url.view, loading, error, hasMore, loadMore, groups]);
  useEffect(() => {
    let active = true; setProduct(null); setQty(1); setNote(""); setGalleryIndex(0);
    if (!url.product) return;
    setProductLoading(true);
    void fetchProduct(url.product).then(res => { if (active) setProduct(res.data); }).catch(() => { if (active) setOrderError("product"); }).finally(() => { if (active) setProductLoading(false); });
    return () => { active = false; };
  }, [url.product]);
  // GET-only recovery on mount: a new session can never re-submit an old payload.
  useEffect(() => {
    if (!session || !intent || intent.status === "confirmed" || !intentMatchesSession(intent, session)) return;
    let active = true;
    void fetchOrderByKey(intent.idempotencyKey).then(res => {
      if (!active) return;
      saveIntent({ ...intent, status: "confirmed" }); clearIntent(); setIntent(null); clearCart(); setCart([]);
      navigate("status", { track: String(res.data.public_code) });
    }).catch(() => { /* preserve the original intent; retry is an explicit action */ });
    return () => { active = false; };
  }, [session, intent, navigate]);
  useEffect(() => {
    if (!session || url.view !== "orders") return;
    let active = true; setOrderError(""); setOrdersLoading(true);
    void fetchMyOrders(new URLSearchParams({ page: String(orderPage), per_page: "20" })).then(res => {
      if (active) { setOrders(res.data as unknown as Order[]); setOrderPages(res.meta?.total_pages || 1); }
    }).catch((e: ApiError) => { if (active) setOrderError(e.message || e.code); })
      .finally(() => { if (active) setOrdersLoading(false); });
    return () => { active = false; };
  }, [session, url.view, orderPage, refresh]);
  useEffect(() => {
    if (!session || !url.track) return;
    let active = true; let polling = false; let timer: ReturnType<typeof setTimeout>; let delay = 5000;
    setOrder(null); setOrderError("");
    const poll = async () => {
      if (!active || polling || document.hidden) return;
      polling = true;
      try {
        const res = await apiFetch<Envelope<Order>>(`orders/${encodeURIComponent(url.track)}`);
        if (active) { setOrder(res.data); setOrderError(""); delay = 5000; }
      } catch (e) { if (active) { setOrderError((e as ApiError).message || "Unavailable"); delay = Math.min(delay * 2, 30000); } }
      polling = false;
      if (active && !document.hidden) timer = setTimeout(poll, delay);
    };
    const visible = () => { if (!document.hidden) { clearTimeout(timer); void poll(); } };
    void poll(); document.addEventListener("visibilitychange", visible);
    return () => { active = false; clearTimeout(timer); document.removeEventListener("visibilitychange", visible); };
  }, [session, url.track, refresh]);
  useEffect(() => {
    if (!session) return;
    let active = true;
    const id = setInterval(() => { void apiFetch<Envelope<{ status: string } | null>>("calls/current").then(r => { if (active) setCall(r.data); }).catch(() => {}); }, 5000);
    return () => { active = false; clearInterval(id); };
  }, [session]);

  function failure(e: unknown) { const err = e as ApiError; pushToast(err.message || text("ارتباط برقرار نشد؛ دوباره تلاش کنید", "Connection failed; please retry"), "danger"); }
  async function sendOrder() {
    if (!session || requestLock.current || !navigator.onLine) return;
    let active = loadIntent();
    if (active?.status === "confirmed") active = null;
    if (active && !intentMatchesSession(active, session)) { setNewSessionOpen(true); return; }
    if (!active) {
      if (!cart.length) return;
      if (hasConflicts) { setPriceOpen(true); return; }
      active = buildIntent(cart.map(l => ({ product_id: l.productId, quantity: l.quantity, expected_unit_price_toman: l.unitPrice, ...(l.note ? { note: l.note } : {}) })), session.table.id, session.session_ref, orderNote);
      if (!saveIntent(active)) { pushToast(text("ذخیره امن سفارش ممکن نیست؛ تنظیمات مرورگر را بررسی کنید", "Cannot safely save this order. Check browser storage."), "danger"); return; }
      setIntent(active);
    }
    requestLock.current = true; setBusy(true); setConfirmSubmit(false);
    try {
      let res: Envelope<Record<string, unknown>>;
      try { res = await fetchOrderByKey(active.idempotencyKey); }
      catch (e) { if ((e as ApiError).data?.status !== 404) throw e; res = await createOrder(active.payload, active.idempotencyKey, session.csrf_token); }
      saveIntent({ ...active, status: "confirmed" }); clearIntent(); setIntent(null); clearCart(); setCart([]); setOrderNote("");
      navigate("status", { track: String(res.data.public_code) }); pushToast(text("سفارش شما ثبت شد", "Your order is placed"), "success");
    } catch (e) {
      const err = e as ApiError;
      if (["price_changed", "product_unavailable"].includes(err.code)) {
        const changes = (err.data?.changes || []) as Parameters<typeof applyPriceChanges>[1];
        setCart(prev => applyPriceChanges(prev, changes)); clearIntent(); setIntent(null); setPriceOpen(true);
      } else if (err.data?.status && err.data.status < 500 && ![408, 429].includes(err.data.status)) {
        // Definitive rejection; no order was accepted for this intent.
        clearIntent(); setIntent(null); failure(e);
      } else {
        const unknown = { ...active, status: "unknown" as const }; saveIntent(unknown); setIntent(unknown);
        pushToast(text("نتیجه هنوز مشخص نیست؛ فقط همین سفارش را بازیابی کنید", "Outcome unknown. Recover this same order before starting another."), "danger");
      }
    } finally { requestLock.current = false; setBusy(false); }
  }
  const scanned = useCallback((value: string) => {
    void (async () => {
      try {
        const url = new URL(value);
        const token = url.searchParams.get("t");
        if (url.origin !== location.origin || !token) throw new Error("QR متعلق به میزهای این کافه نیست.");
        setScannerOpen(false);
        const result = await exchangeSession({ table_token: token });
        setSession(result.data); setSessionMessage("");
        pushToast("میز شناسایی شد؛ سبد شما حفظ شد", "success");
      } catch (e) {
        const err = e as ApiError;
        if (err.code === "table_change_requires_confirmation") { setConfirmTable(new URL(value).searchParams.get("t")); setScannerOpen(false); }
        else pushToast(err.message || "اسکن میز ناموفق بود", "danger");
      }
    })();
  }, [pushToast]);
  async function startEditing() {
    if (!order) return;
    setEditOpen(true);
    setEditLoading(true);
    setBusy(true);
    try {
      const [current, first] = await Promise.all([apiFetch<Envelope<Order>>(`orders/${order.public_code}`), fetchProducts(new URLSearchParams({ per_page: "100" }))]);
      const all = [...first.data];
      for (let page = 2; page <= (first.meta?.total_pages ?? 1); page++) all.push(...(await fetchProducts(new URLSearchParams({ per_page: "100", page: String(page) }))).data);
      setOrder(current.data); setEditing(current.data); setEditLines(current.data.items ?? []); setEditNote(current.data.note ?? ""); setEditProducts(all);
    } catch (e) { failure(e); setEditOpen(false); setEditing(null); } finally { setEditLoading(false); setBusy(false); }
  }
  async function saveEditing() {
    if (!editing || !session || busy) return;
    setBusy(true);
    try {
      const result = await apiFetch<Envelope<Order>>(`orders/${editing.public_code}/items`, { method: "PATCH", body: JSON.stringify({ version: editing.version, note: editNote, items: editLines.map(l => ({ product_id: l.product_id, quantity: l.quantity, note: l.note, expected_unit_price_toman: l.unit_price_toman })) }) }, { csrf: session.csrf_token });
      setOrder(result.data); setEditing(null); setEditOpen(false); setRefresh(n => n + 1); pushToast("تغییرات سفارش ذخیره شد", "success");
    } catch (e) { failure(e); } finally { setBusy(false); }
  }
  async function changeTable() {
    if (!confirmTable || pending) return;
    setBusy(true);
    try {
      const r = await exchangeSession({ table_token: confirmTable, confirm_table_change: true });
      setOrder(null); setSession(r.data); setConfirmTable(null);
      const u = new URL(location.href); u.searchParams.delete("t"); u.searchParams.delete("track"); history.replaceState({}, "", u); setUrl(menuRoute(location.search));
    } catch (e) { failure(e); } finally { setBusy(false); }
  }
  async function callWaiter() {
    if (!session || busy) return; setBusy(true);
    try { const r = await apiFetch<Envelope<{ call: { status: string } }>>("calls", { method: "POST", body: "{}" }, { csrf: session.csrf_token }); setCall(r.data.call); setCallOpen(false); pushToast(text("گارسون خبر شد", "The waiter has been notified"), "success"); }
    catch (e) { failure(e); } finally { setBusy(false); }
  }
  async function submitReview() {
    if (!session || busy) return; setBusy(true);
    try { await apiFetch("reviews", { method: "POST", body: JSON.stringify({ rating, body: review }) }, { csrf: session.csrf_token }); setReviewDone(true); }
    catch (e) { failure(e); } finally { setBusy(false); }
  }
  function openCategory(id: number) {
    setSearch(""); setQuery("");
    navigate("menu", { category: id });
  }
  const categoryTile = (c: PublicCategory) => <button className="c24-category-tile" key={c.id} aria-pressed={url.view === "menu" && url.category === c.id} onClick={() => openCategory(c.id)}><FoodImage src={categoryImage(c)} name={name(c)} /><span>{name(c)}</span></button>;
  useEffect(() => {
    if (session) setScannerOpen(false);
  }, [session]);
  const selectedCategory = categories.find(c => c.id === url.category);
  const siblings = categories.filter(c => (c.parent_id || null) === (selectedCategory?.parent_id || null));
  const children = categories.filter(c => c.parent_id === url.category);
  const crumbs = categoryPath(categories, selectedCategory);
  const statuses = ["submitted", "accepted", "preparing", "served"];
  const statusName = (s: string) => ({ submitted: text("ثبت سفارش", "Order placed"), accepted: text("پذیرش سفارش", "Order accepted"), preparing: text("در حال آماده‌سازی", "Preparing your order"), served: text("سرو شده؛ نوش جان", "Served. Enjoy!"), cancelled: text("لغو شده", "Cancelled") }[s] || s);
  const pages = (p: number, max: number, set: (p: number) => void) => max > 1 ? <div className="c24-pagination"><Button variant="secondary" disabled={p <= 1} onClick={() => set(p - 1)}>{text("قبلی", "Previous")}</Button><span>{formatNumber(locale, p)} / {formatNumber(locale, max)}</span><Button variant="secondary" disabled={p >= max} onClick={() => set(p + 1)}>{text("بعدی", "Next")}</Button></div> : null;
  const photos = product ? [product.image, ...product.gallery].filter((v): v is NonNullable<typeof v> => !!v).filter((v, i, a) => a.findIndex(x => x.url === v.url) === i) : [];
  /** Authoritative table session only — not a local flag or bare label string. */
  const hasValidTable = !!session;
  const showScannerEntry = !sessionLoading && !hasValidTable;
  const tableBadge = hasValidTable ? session.table.label.replace(/^میز\s+/, "") : null;

  const dockItems = ([
    { view: "menu" as const, icon: "menu" as const, label: text("منو", "Menu") },
    { view: "categories" as const, icon: "categories" as const, label: "دسته‌بندی‌ها" },
    { view: "cart" as const, icon: "bag" as const, label: text("سبد", "Cart") },
    { view: "review" as const, icon: "star" as const, label: text("نظر شما", "Feedback") },
  ]);

  return <div className="c24-customer"><AppChrome compact title={brand} installRole="customer" tableBadge={tableBadge} tableBadgeLoading={sessionLoading}>
    {sessionMessage && <p className="c24-lab-note" role="status">{sessionMessage}</p>}
    {persistWarn && <p className="c24-lab-note" role="status">{text("ذخیره سبد در این مرورگر ممکن نیست؛ با بستن صفحه از دست می‌رود", "Browser storage is unavailable; closing the page loses this cart.")}</p>}
    {pending && <aside className="c24-intent-banner" role="status"><MenuIcon name="clock" /><div><strong>{text("یک سفارش در انتظار تعیین نتیجه است", "An order is awaiting confirmation")}</strong><p>{mismatch ? text("این سفارش متعلق به نشست قبلی است و اینجا دوباره ارسال نمی‌شود", "This belongs to a previous session and will not be resent here.") : text("سبد تا بازیابی همین سفارش قفل است", "Your cart stays locked until this order is recovered.")}</p></div><Button loading={busy} onClick={() => mismatch ? setNewSessionOpen(true) : void sendOrder()}>{mismatch ? text("بررسی", "Review") : text("بازیابی سفارش", "Recover order")}</Button></aside>}

    {url.view === "menu" && <section className="c24-menu-section">

      <Search value={search} onChange={e => setSearch(e.target.value)} placeholder={text("قهوه، نوشیدنی، یک طعم تازه…", "Coffee, a bite, something new…")} label={t("search")} clearLabel={t("searchClear")} onClear={() => setSearch("")} />
      {url.category && <div className="c24-category-path"><button onClick={() => { navigate("menu", { category: null }); }}>{text("همه منو", "Full menu")}</button>{crumbs.map(c => <span key={c.id}> / <button onClick={() => { navigate("menu", { category: c.id }); }}>{name(c)}</button></span>)}</div>}
      <div className="c24-section-heading"><h2>دسته‌بندی‌ها</h2><Button variant="ghost" onClick={() => navigate("categories", { category: null })}>مشاهده همه</Button></div>
      {loading && !categories.length ? <div role="status" aria-busy="true"><Skeleton lines={2} block /></div> : (
        <div className="c24-category-grid" aria-label="دسته‌بندی‌های منو">{(children.length ? children : siblings.length ? siblings : categories.filter(c => !c.parent_id)).map(categoryTile)}</div>
      )}
      <div className="c24-section-heading"><h2>{text("منوی کافه", "On the menu")}</h2><span className="c24-muted">{text("یک انتخاب خوش‌طعم", "Find something you love")}</span></div>
      {error && !products.length && <ErrorState title={t("errorTitle")} body="دریافت ادامهٔ منو ممکن نشد" action={<Button onClick={loadMore}>{t("retry")}</Button>} />}
      {loading && !products.length ? <div role="status" aria-busy="true" className="c24-menu-skeleton"><Skeleton lines={4} block /><Skeleton lines={4} block /></div> : null}
      {!loading && !error && !products.length && <EmptyState title={text("چیزی پیدا نشد", "Nothing here yet")} body={text("جست‌وجو یا دسته دیگری را امتحان کنید", "Try another search or category.")} />}
      {groups.map(group => <section key={group.category.id} className="c24-menu-group" aria-labelledby={`category-${group.category.id}`}><div className="c24-section-heading"><h2 id={`category-${group.category.id}`}>{name(group.category)}</h2></div><ul className="c24-product-grid">{group.products.map(p => {
        const quantity = cart.filter(l => l.productId === p.id).reduce((sum, l) => sum + l.quantity, 0);
        return <li key={p.id}><ProductCard product={p} onDetails={() => navigate("menu", { product: p.id })}>{quantity ? <QuantityControl value={quantity} min={0} max={p.quantity_limit ?? 5} disabled={locked || !p.available} label={`تعداد ${name(p)}`} decreaseLabel={`کم کردن ${name(p)}`} increaseLabel={`افزودن ${name(p)}`} onChange={q => setCart(prev => setProductQuantity(prev, p, q))} /> : <Button className="c24-card-add" disabled={!p.available || locked} onClick={() => setCart(prev => addLine(prev, p, 1, ""))}>{p.available ? "افزودن به سفارش" : "فعلاً ناموجود"}</Button>}</ProductCard></li>;
      })}</ul></section>)}
      <div ref={sentinel} className="c24-menu-sentinel" aria-live="polite" aria-busy={loadingMore}>
        {loadingMore ? <><span className="c24-muted">در حال دریافت منو…</span><Skeleton lines={2} block /></> : error && products.length ? <ErrorState title={t("errorTitle")} body="دریافت ادامهٔ منو ممکن نشد" action={<Button onClick={loadMore}>{t("retry")}</Button>} /> : !error && hasMore ? <Button variant="ghost" onClick={loadMore}>نمایش ادامهٔ منو</Button> : !error && products.length > 0 ? <p className="c24-muted">به انتهای منو رسیدید</p> : null}
      </div>
    </section>}

    {url.view === "categories" && <section className="c24-categories-page" aria-labelledby="c24-categories-title">
      <div className="c24-section-heading"><h2 id="c24-categories-title">دسته‌بندی‌ها</h2><Button variant="ghost" onClick={() => { setSearch(""); setQuery(""); navigate("menu", { category: null }); }}>بازگشت به منو</Button></div>
      {loading && !categories.length ? <div role="status" aria-busy="true"><Skeleton lines={4} block /></div> : null}
      {error && !categories.length ? <ErrorState title={t("errorTitle")} body="دریافت دسته‌بندی‌ها ممکن نشد" action={<Button onClick={() => setRefresh(n => n + 1)}>{t("retry")}</Button>} /> : null}
      {categories.length ? <div className="c24-category-grid c24-category-grid--all" aria-label="همه دسته‌بندی‌ها" aria-busy={loading || undefined}>{categories.map(categoryTile)}</div> : (!loading && !error ? <EmptyState title="هنوز دسته‌بندی‌ای ثبت نشده" body="دسته‌بندی‌های منو به‌زودی اینجا نمایش داده می‌شوند" /> : null)}
    </section>}

    {url.view === "cart" && <section className="c24-cart"><Button variant="ghost" onClick={() => navigate("orders")}>پیگیری سفارش‌های ثبت‌شده</Button><div className="c24-cart-heading"><h2>{text("سبد سفارش شما", "Your order")}</h2>{showScannerEntry ? <button type="button" className="c24-qr-scan" onClick={() => setScannerOpen(true)} aria-label="اسکن QR میز"><MenuIcon name="qr" /><span>اسکن</span></button> : null}</div>{hasValidTable ? <p className="c24-muted">{`${text("برای میز", "For table")} ${session.table.label.replace(/^میز\s+/, "")}`}</p> : <p className="c24-muted">{text("برای ارسال، QR روی میز را اسکن کنید", "Scan your table QR to place an order")}</p>}{!cart.length ? <EmptyState title={text("هنوز چیزی انتخاب نکردید", "Your cart is waiting")} body={text("یک نوشیدنی یا غذای دل‌چسب از منو انتخاب کنید", "Pick something delicious from the menu.")} /> : <><ul className="c24-cart-list">{cart.map(l => <li key={`${l.productId}-${l.note}`} className="c24-cart-row"><FoodImage src={l.imageUrl} name={!fa && l.nameEn ? l.nameEn : l.nameFa} /><div className="c24-cart-info"><strong className="c24-cart-name">{!fa && l.nameEn ? l.nameEn : l.nameFa}</strong>{l.note && <p className="c24-muted">{l.note}</p>}<QuantityControl value={l.quantity} onChange={q => setCart(prev => setLineQuantity(prev, l.productId, l.note, q))} min={0} max={Math.max(l.quantity, (l.quantityLimit ?? 5) - cart.filter(x => x.productId === l.productId && x !== l).reduce((n,x) => n + x.quantity, 0))} disabled={locked} label={t("quantityLabel")} decreaseLabel={t("decrease")} increaseLabel={t("increase")} />{l.priceConflict && <p className="c24-field__error">{text("قیمت جدید", "New price")}: {formatPriceToman(locale, l.priceConflict.current)}</p>}{l.unavailableReason && <p className="c24-field__error">{t("badgeUnavailable")}</p>}</div><div className="c24-cart-line-total"><strong>{formatPriceToman(locale, l.unitPrice * l.quantity)}</strong><button className="c24-delete" disabled={locked} aria-label={text(`حذف ${l.nameFa}`, `Remove ${l.nameEn || l.nameFa}`)} onClick={() => setCart(prev => setLineQuantity(prev, l.productId, l.note, 0))}><MenuIcon name="trash" /></button></div></li>)}</ul><label className="c24-field"><span>{text("یادداشت برای کافه", "A note for the cafe")}</span><textarea className="c24-textarea" rows={2} value={orderNote} disabled={locked} maxLength={1000} onChange={e => setOrderNote(e.target.value)} placeholder={text("اگر نکته‌ای درباره سفارشتان دارید…", "Anything we should know about your order?")} /></label><div className="c24-cart-summary"><span>{text("جمع سفارش", "Order total")}</span><strong>{formatPriceToman(locale, total)}</strong></div><p className="c24-muted">{text("تسویه حضوری در کافه انجام می‌شود", "Payment is made in person at the cafe.")}</p><Button className="c24-cta-full" loading={busy} disabled={!session || mismatch || cart.every(l => l.unavailableReason)} onClick={() => pending ? void sendOrder() : hasConflicts ? setPriceOpen(true) : setConfirmSubmit(true)}>{pending ? text("بازیابی همین سفارش", "Recover this order") : text("ادامه و ثبت سفارش", "Review & place order")}</Button></>}</section>}

    {url.view === "orders" && <section className="c24-orders"><div className="c24-page-title"><MenuIcon name="orders" /><h2>{text("سفارش‌های شما", "Your orders")}</h2><p className="c24-muted">{text("سفارش‌های ثبت‌شده در همین نشست", "Orders placed in this session")}</p></div>{orderError && <p role="alert">{orderError}</p>}{ordersLoading && !orders.length ? <div role="status" aria-busy="true"><Skeleton lines={3} block /></div> : null}{!ordersLoading && !orders.length ? <EmptyState title={text("هنوز سفارشی ثبت نشده", "No orders yet")} body={text("بعد از ثبت، سفارش شما اینجا دیده می‌شود", "Your placed orders will appear here.")} /> : <ul className="c24-orders-list">{orders.map(o => <li key={o.id}><div><strong><bdi>#{o.public_code}</bdi></strong><p className="c24-muted">{formatDateTime(locale, new Date(o.created_at))}</p><span>{statusName(o.status)}</span></div><div><strong>{formatPriceToman(locale, o.total_toman)}</strong><Button variant="secondary" onClick={() => navigate("status", { track: o.public_code })}>{text("پیگیری", "Track order")}</Button></div></li>)}</ul>}{pages(orderPage, orderPages, setOrderPage)}</section>}

    {url.view === "status" && <section className="c24-status"><div className="c24-status-art"><MenuIcon name={order?.status === "served" ? "check" : "clock"} /></div><div className="c24-page-title"><h2>{order ? statusName(order.status) : text("در حال دریافت سفارش…", "Finding your order…")}</h2><p className="c24-muted">{order ? `${text("سفارش", "Order")} #${order.public_code} · ${text("میز", "Table")} ${order.table_label}` : ""}</p></div>{showScannerEntry && <p role="status">{text("نشست میز معتبر لازم است؛ QR میز را اسکن کنید", "Scan your table QR to restore a valid session.")}</p>}{showScannerEntry && <Button className="c24-cta-full" onClick={() => setScannerOpen(true)}>اسکن QR میز با دوربین</Button>}{!order && !orderError && session ? <div role="status" aria-busy="true"><Skeleton lines={4} block /></div> : null}{orderError && <ErrorState title={t("errorTitle")} body={orderError} action={<Button onClick={() => setRefresh(n => n + 1)}>{t("retry")}</Button>} />}{order && <><ol className="c24-tracking-steps">{order.status === "cancelled" ? <li>{statusName("cancelled")}</li> : statuses.map((s, i) => <li key={s} className={statuses.indexOf(order.status) >= i ? "is-done" : ""} aria-current={s === order.status ? "step" : undefined}><span className="c24-step-icon"><MenuIcon name={statuses.indexOf(order.status) > i ? "check" : i === 2 ? "coffee" : "clock"} /></span><div><strong>{statusName(s)}</strong><p className="c24-muted">{[text("سفارش شما به کافه رسید", "Your order has reached the cafe"), text("سفارش توسط کافه تأیید شد", "The cafe has confirmed your order"), text("با دقت در حال آماده‌سازی است", "A little care goes into every order"), text("از لحظه‌تان لذت ببرید", "Enjoy your cafe moment")][i]}</p></div></li>)}</ol><OrderItems items={order.items ?? []} />{["submitted", "accepted"].includes(order.status) && order.payment_status === "unpaid" && <Button loading={busy} variant="secondary" onClick={() => void startEditing()}>ویرایش سفارش پیش از آماده‌سازی</Button>}{order.note && <p>{order.note}</p>}<p className="c24-muted">{order.payment_status === "paid" ? text("تسویه شده", "Settled") : text("تسویه حضوری در کافه", "Pay in person at the cafe")}</p></>}<Button className="c24-cta-full" onClick={() => navigate("menu")}>{text("بازگشت به منو", "Back to the menu")}</Button></section>}

    {url.view === "review" && <section className="c24-review"><div className="c24-page-title"><MenuIcon name="star" /><h2>{text("لحظه‌تان چطور بود؟", "How was your cafe moment?")}</h2><p className="c24-muted">{text("نظر شما به بهتر شدن کافه کمک می‌کند", "Your feedback helps us make every visit better.")}</p></div>{reviewDone ? <div className="c24-success-card"><MenuIcon name="check" /><h3>{text("ممنون از همراهی شما", "Thank you for sharing")}</h3><p>{text("نظر شما پس از بررسی منتشر می‌شود", "Your review will be published after moderation.")}</p></div> : <form onSubmit={e => { e.preventDefault(); void submitReview(); }}><fieldset className="c24-rating"><legend>{text("امتیاز شما از ۵", "Your rating out of 5")}</legend><div>{[1,2,3,4,5].map(n => <label key={n} className={n <= rating ? "is-selected" : ""}><input type="radio" name="rating" value={n} checked={rating === n} onChange={() => setRating(n)} aria-label={text(`${n} از ۵`, `${n} out of 5`)} /><MenuIcon name="star" /></label>)}</div></fieldset><label className="c24-field"><span>{text("تجربه شما (اختیاری)", "Your experience (optional)")}</span><textarea className="c24-textarea" value={review} onChange={e => setReview(e.target.value)} maxLength={1000} rows={5} /></label><Button className="c24-cta-full" loading={busy} disabled={!session} type="submit">{text("ثبت نظر", "Send feedback")}</Button></form>}</section>}

    <div className="c24-bottom-wrap">{cart.length > 0 && url.view === "menu" && !url.product && <button className="c24-cart-float" onClick={() => navigate("cart")}><span><MenuIcon name="bag" />{text("مشاهده سبد", "View your order")} <b>{formatNumber(locale, cart.reduce((n,l) => n + l.quantity, 0))}</b></span><strong>{formatPriceToman(locale, total)}</strong></button>}<nav className="c24-bottom-nav" aria-label={text("دسترسی سریع", "Quick navigation")}>{dockItems.map(item => {
      const active = url.view === item.view;
      return <button key={item.view} className={active ? "is-active" : undefined} aria-current={active ? "page" : undefined} aria-label={item.label} onClick={() => { if (item.view === "menu") { setSearch(""); setQuery(""); } navigate(item.view, { category: null }); }}><MenuIcon name={item.icon} />{active ? <span>{item.label}</span> : <span className="c24-sr-only">{item.label}</span>}</button>;
    })}<button className={`c24-waiter-button${url.view === "status" ? "" : ""}`} aria-label={text("گارسون", "Waiter")} aria-pressed={call?.status === "open" || call?.status === "acknowledged"} onClick={() => setCallOpen(true)}><MenuIcon name="bell" />{(call?.status === "open" || call?.status === "acknowledged") ? <span>{text("گارسون", "Waiter")}</span> : <span className="c24-sr-only">{text("گارسون", "Waiter")}</span>}</button></nav></div>

    <Dialog open={scannerOpen && showScannerEntry} variant="sheet" title="اسکن QR میز" closeLabel={t("close")} onClose={() => setScannerOpen(false)}>{scannerOpen && showScannerEntry && <QrScanner onScan={scanned} />}</Dialog>
    <Dialog open={editOpen} variant="sheet" title="ویرایش سفارش" closeLabel={t("close")} onClose={() => { if (!busy && !editLoading) { setEditOpen(false); setEditing(null); } }}>
      {editLoading ? <div role="status" aria-busy="true"><span className="c24-sr-only">در حال دریافت سفارش</span><Skeleton lines={4} block /></div> : null}
      {editing && !editLoading ? <>
        <p>تا پیش از شروع آماده‌سازی می‌توانید اقلام و یادداشت را تغییر دهید.</p>
        <ul className="c24-cart-list">{editLines.map((line, i) => <li key={i} className="c24-stack c24-lab-note"><strong>{line.name_fa}</strong><QuantityControl min={0} max={Math.max(line.quantity, (editProducts.find(p => p.id === line.product_id)?.quantity_limit ?? 5) - editLines.filter((l,j) => l.product_id === line.product_id && j !== i).reduce((n,l) => n + l.quantity, 0))} value={line.quantity} disabled={busy} label={`تعداد ${line.name_fa}`} decreaseLabel="کم کردن" increaseLabel="افزودن" onChange={quantity => setEditLines(lines => lines.map((l,j) => i === j ? { ...l, quantity } : l).filter(l => l.quantity > 0))} /><input className="c24-input" aria-label={`یادداشت ${line.name_fa}`} value={line.note ?? ""} maxLength={300} disabled={busy} onChange={e => setEditLines(lines => lines.map((l,j) => i === j ? { ...l, note: e.target.value } : l))} /><strong>{formatPriceToman(locale, line.unit_price_toman * line.quantity)}</strong></li>)}</ul>
        <label className="c24-field"><span>افزودن محصول</span><select className="c24-input" value="" disabled={busy} onChange={e => { const p = editProducts.find(p => p.id === Number(e.target.value)); if (p) setEditLines(lines => [...lines, { product_id: p.id, image_url: p.image?.url ?? null, name_fa: p.name_fa, name_en: p.name_en, quantity: 1, unit_price_toman: p.price_toman, note: "" }]); }}><option value="">انتخاب از منو</option>{editProducts.filter(p => p.available && !editLines.some(l => l.product_id === p.id)).map(p => <option key={p.id} value={p.id}>{p.name_fa} · {formatPriceToman(locale,p.price_toman)}</option>)}</select></label>
        <label className="c24-field"><span>یادداشت سفارش</span><textarea className="c24-textarea" maxLength={1000} value={editNote} disabled={busy} onChange={e => setEditNote(e.target.value)} /></label>
        <strong>{formatPriceToman(locale, editLines.reduce((n,l) => n + l.quantity * l.unit_price_toman,0))}</strong><Button disabled={!editLines.length} loading={busy} onClick={() => void saveEditing()}>ذخیره تغییرات سفارش</Button>
      </> : null}
    </Dialog>
    <Dialog open={!!url.product} variant="sheet" title={product ? name(product) : text("جزئیات محصول", "Product details")} closeLabel={t("close")} onClose={() => navigate(url.view)}>{productLoading ? <Skeleton lines={3} block /> : product ? <div className="c24-product-detail" data-tone={product.id % 6}><div className="c24-detail-hero"><FoodImage className="c24-detail-photo" src={photos[galleryIndex]?.url} name={name(product)} /></div>{photos.length > 1 && <div className="c24-gallery">{photos.map((photo,i) => <button key={photo.url} aria-label={text(`تصویر ${i + 1}`, `Image ${i + 1}`)} aria-pressed={i === galleryIndex} onClick={() => setGalleryIndex(i)}><FoodImage src={photo.url} name={text(`تصویر ${i + 1}`, `Image ${i + 1}`)} /></button>)}</div>}<div className="c24-detail-heading"><span>{selectedCategory ? name(selectedCategory) : text("از منوی کافه", "From our menu")}</span><strong>{formatPriceToman(locale, product.price_toman)}</strong></div><p lang={!fa && !product.description_en ? "fa" : locale} dir={!fa && !product.description_en ? "rtl" : undefined}>{!fa ? product.description_en || product.description_fa : product.description_fa}</p><label className="c24-field"><span>{text("یادداشت این محصول", "A note for this item")}</span><textarea className="c24-textarea" rows={2} value={note} maxLength={300} onChange={e => setNote(e.target.value)} /></label><div className="c24-detail-actions"><QuantityControl value={qty} onChange={setQty} min={1} max={product.quantity_limit ?? 5} label={t("quantityLabel")} decreaseLabel={t("decrease")} increaseLabel={t("increase")} /><Button disabled={!product.available || locked} onClick={() => { setCart(prev => addLine(prev, product, qty, note)); navigate(url.view); pushToast(text("به سبد اضافه شد", "Added to your cart"), "success"); }}>{product.available ? text("افزودن به سبد", "Add to order") : text("فعلاً ناموجود", "Unavailable")}</Button></div></div> : <p>{text("دریافت محصول ممکن نشد", "Could not load this item")}</p>}</Dialog>
    <Dialog open={confirmSubmit} variant="sheet" title={text("تأیید سفارش", "Confirm your order")} closeLabel={t("close")} onClose={() => setConfirmSubmit(false)}><div className="c24-confirm-table"><MenuIcon name="coffee" /><span>{text("سفارش برای میز", "Order for table")}</span><strong>{session?.table.label}</strong></div><div className="c24-cart-summary"><span>{text("مبلغ سفارش", "Order total")}</span><strong>{formatPriceToman(locale, total)}</strong></div><p className="c24-muted">{text("پرداخت در کافه انجام می‌شود؛ با ثبت سفارش، گارسون مطلع خواهد شد", "Payment is made at the cafe. Placing this order notifies your waiter.")}</p><Button className="c24-cta-full" loading={busy} onClick={() => void sendOrder()}>{text("ثبت نهایی سفارش", "Place order")}</Button></Dialog>
    <Dialog open={priceOpen} title={text("قیمت یا موجودی تغییر کرده", "Price or availability changed")} closeLabel={t("close")} onClose={() => setPriceOpen(false)}><ul>{cart.filter(l => l.priceConflict || l.unavailableReason).map(l => <li key={`${l.productId}-${l.note}`}>{!fa && l.nameEn ? l.nameEn : l.nameFa}: {l.priceConflict ? formatPriceToman(locale,l.priceConflict.current) : text("ناموجود؛ از سبد حذف می‌شود", "Unavailable; will be removed")}</li>)}</ul><Button onClick={() => { setCart(acceptPriceUpdates(cart)); setPriceOpen(false); }}>{text("تأیید تغییرات و بازبینی سبد", "Accept changes & review cart")}</Button></Dialog>
    <Dialog open={!!confirmTable} title={text("تغییر میز", "Change table")} closeLabel={t("close")} onClose={() => setConfirmTable(null)}><p>{pending ? text("ابتدا سفارش ناتمام را بازیابی کنید؛ میز آن سفارش تغییر نمی‌کند", "Recover the unfinished order first; its table cannot change.") : text("با تأیید، میز تغییر می‌کند؛ سبد فعلی حفظ می‌شود", "This changes your table session and keeps your cart.")}</p><Button disabled={pending} loading={busy} onClick={() => void changeTable()}>{text("تأیید تغییر میز", "Confirm table change")}</Button></Dialog>
    <Dialog open={newSessionOpen} title={text("سفارش متعلق به نشست قبلی است", "Order belongs to a previous session")} closeLabel={t("close")} onClose={() => setNewSessionOpen(false)}><p>{text("سفارش قبلی ممکن است ثبت شده باشد. از گارسون درباره آن بپرسید. شروع سبد جدید، سفارش قبلی را لغو یا دوباره ارسال نمی‌کند؛ فقط سبد این نشست پاک می‌شود.", "The previous order may already be placed. Ask your waiter about it. Starting a new cart neither cancels nor resends it; it clears this session’s cart.")}</p><Button onClick={() => { if (intent && archiveUnresolvedIntent(intent)) { setIntent(null); setCart([]); clearCart(); setOrderNote(""); setNewSessionOpen(false); } }}>{text("نگه‌داشتن سابقه و شروع سبد خالی", "Keep record & start an empty cart")}</Button></Dialog>
    <Dialog open={callOpen} variant="sheet" title={text("کمکی از دست ما برمی‌آید؟", "Need a hand?")} closeLabel={t("close")} onClose={() => setCallOpen(false)}><div className="c24-call-art"><MenuIcon name="bell" /></div><p>{!hasValidTable ? text("برای فراخوان گارسون QR روی میز را اسکن کنید", "Scan your table QR to call a waiter.") : call && ["open", "acknowledged"].includes(call.status) ? text("فراخوان شما ثبت شده؛ گارسون به میزتان می‌آید", "Your call is registered. A waiter will come to your table.") : `${text("گارسون برای میز", "Call a waiter for table")} ${session!.table.label.replace(/^میز\s+/, "")}`}</p>{showScannerEntry && <Button className="c24-cta-full" onClick={() => { setCallOpen(false); setScannerOpen(true); }}>اسکن QR میز با دوربین</Button>}<Button className="c24-cta-full" loading={busy} disabled={!hasValidTable || call?.status === "open" || call?.status === "acknowledged"} onClick={() => void callWaiter()}>{text("فراخوان گارسون", "Call waiter")}</Button></Dialog>
  </AppChrome></div>;
}
