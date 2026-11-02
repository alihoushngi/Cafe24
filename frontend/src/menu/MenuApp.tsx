import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { useLocale } from "@/locale/LocaleContext";
import { formatPriceToman } from "@/locale/format";
import { AppChrome } from "@/app/AppChrome";
import { Button } from "@/ui/Button";
import { Search } from "@/ui/Search";
import { CategoryChip } from "@/ui/CategoryChip";
import { QuantityControl } from "@/ui/QuantityControl";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { Skeleton } from "@/ui/Skeleton";
import { Dialog } from "@/ui/Dialog";
import { useToast } from "@/ui/Toast";
import type { PublicCategory, PublicProduct } from "@/types/catalog";
import {
  apiFetch,
  createOrder,
  exchangeSession,
  fetchCategories,
  fetchMyOrders,
  fetchOrderByKey,
  fetchProduct,
  fetchProducts,
  fetchSession,
  type ApiError,
  type Envelope,
} from "@/api/client";
import {
  acceptPriceUpdates,
  addLine,
  applyPriceChanges,
  cartTotal,
  clearCart,
  loadCart,
  saveCart,
  setLineQuantity,
  type CartLine,
} from "./cartStore";
import {
  buildIntent,
  clearIntent,
  loadIntent,
  payloadFingerprint,
  saveIntent,
  type OrderIntent,
  type OrderItemPayload,
} from "./orderIntent";

type View = "menu" | "product" | "cart" | "status" | "orders" | "review";

type SessionState = {
  table: { id: number; label: string };
  csrf_token: string;
};

function productName(
  locale: "fa" | "en",
  p: { name_fa: string; name_en: string | null },
): string {
  return locale === "en" ? p.name_en || p.name_fa : p.name_fa;
}

function itemsFromCart(cart: CartLine[]): OrderItemPayload[] {
  return cart.map((l) => {
    const item: OrderItemPayload = {
      product_id: l.productId,
      quantity: l.quantity,
      expected_unit_price_toman: l.unitPrice,
    };
    if (l.note) item.note = l.note;
    return item;
  });
}

export function MenuApp() {
  const { locale, t } = useLocale();
  const { pushToast } = useToast();
  const brand =
    locale === "en"
      ? window.cafe24Bootstrap?.brandNameEn || t("brandFallbackEn")
      : window.cafe24Bootstrap?.brandNameFa || t("brandFallbackFa");

  const [view, setView] = useState<View>("menu");
  const [categories, setCategories] = useState<PublicCategory[]>([]);
  const [products, setProducts] = useState<PublicProduct[]>([]);
  const [page, setPage] = useState(1);
  const [totalPages, setTotalPages] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [search, setSearch] = useState("");
  const [debouncedSearch, setDebouncedSearch] = useState("");
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [product, setProduct] = useState<PublicProduct | null>(null);
  const [qty, setQty] = useState(1);
  const [note, setNote] = useState("");
  const [cart, setCart] = useState<CartLine[]>(() => loadCart());
  const [cartPersistWarn, setCartPersistWarn] = useState<string | null>(null);
  const [session, setSession] = useState<SessionState | null>(null);
  const [order, setOrder] = useState<Record<string, unknown> | null>(null);
  const [myOrders, setMyOrders] = useState<Record<string, unknown>[]>([]);
  const [confirmTable, setConfirmTable] = useState<{ token: string } | null>(null);
  const [priceConfirmOpen, setPriceConfirmOpen] = useState(false);
  const [rating, setRating] = useState(5);
  const [reviewBody, setReviewBody] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [intent, setIntent] = useState<OrderIntent | null>(() => loadIntent());
  const abortRef = useRef<AbortController | null>(null);
  const submittingLock = useRef(false);

  const persistCart = useCallback((lines: CartLine[]) => {
    const result = saveCart(lines);
    if (!result.ok) {
      setCartPersistWarn(
        locale === "fa"
          ? "ذخیره سبد ممکن نیست؛ با رفرش ممکن است از دست برود."
          : "Cart could not be saved; refresh may lose it.",
      );
    } else {
      setCartPersistWarn(null);
    }
  }, [locale]);

  useEffect(() => {
    persistCart(cart);
  }, [cart, persistCart]);

  useEffect(() => {
    const id = window.setTimeout(() => setDebouncedSearch(search.trim()), 250);
    return () => window.clearTimeout(id);
  }, [search]);

  useEffect(() => {
    setPage(1);
  }, [categoryId, debouncedSearch]);

  const syncViewFromUrl = useCallback(() => {
    const params = new URLSearchParams(window.location.search);
    const productParam = params.get("product");
    const track = params.get("track");
    const orders = params.get("orders");
    if (orders === "1") {
      setView("orders");
      return;
    }
    if (track) {
      setView("status");
      return;
    }
    if (productParam && /^\d+$/.test(productParam)) {
      void openProduct(Number(productParam), false);
      return;
    }
    setView("menu");
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    syncViewFromUrl();
    const onPop = () => syncViewFromUrl();
    window.addEventListener("popstate", onPop);
    return () => window.removeEventListener("popstate", onPop);
  }, [syncViewFromUrl]);

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        const params = new URLSearchParams(window.location.search);
        const token = params.get("t");
        if (token) {
          try {
            const ex = await exchangeSession({ table_token: token });
            if (cancelled) return;
            setSession({ table: ex.data.table, csrf_token: ex.data.csrf_token });
            const url = new URL(window.location.href);
            url.searchParams.delete("t");
            window.history.replaceState({}, "", url.toString());
          } catch (e) {
            const err = e as ApiError;
            if (err.code === "table_change_requires_confirmation") {
              if (!cancelled) setConfirmTable({ token });
            } else if (!cancelled) {
              pushToast(
                locale === "fa" ? "QR نامعتبر یا منقضی است" : "Invalid or expired QR",
                "danger",
              );
            }
          }
        } else {
          const s = await fetchSession();
          if (!cancelled && s.data) {
            setSession({ table: s.data.table, csrf_token: s.data.csrf_token });
          }
        }
      } catch {
        /* browsing without session */
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [locale, pushToast]);

  useEffect(() => {
    abortRef.current?.abort();
    const controller = new AbortController();
    abortRef.current = controller;
    setLoading(true);
    setError(null);
    (async () => {
      try {
        const cats = await fetchCategories();
        const params = new URLSearchParams();
        params.set("per_page", "20");
        params.set("page", String(page));
        if (categoryId) params.set("category_id", String(categoryId));
        if (debouncedSearch) params.set("search", debouncedSearch);
        const prods = await fetchProducts(params);
        if (controller.signal.aborted) return;
        setCategories(cats.data);
        setProducts(prods.data);
        setTotalPages(prods.meta?.total_pages ?? 1);
      } catch {
        if (!controller.signal.aborted) {
          setError(locale === "fa" ? "بارگذاری منو ناموفق بود" : "Failed to load menu");
        }
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    })();
    return () => controller.abort();
  }, [categoryId, debouncedSearch, locale, page]);

  const recoverIntent = useCallback(
    async (activeSession: SessionState) => {
      const stored = loadIntent();
      if (!stored || (stored.status !== "pending" && stored.status !== "unknown")) return;
      setIntent(stored);
      try {
        const found = await fetchOrderByKey(stored.idempotencyKey);
        clearIntent();
        setIntent(null);
        setOrder(found.data);
        clearCart();
        setCart([]);
        setView("status");
        const url = new URL(window.location.href);
        url.searchParams.set("track", String(found.data.public_code ?? ""));
        window.history.replaceState({}, "", url.toString());
        pushToast(
          locale === "fa" ? "سفارش قبلی بازیابی شد" : "Previous order recovered",
          "success",
        );
      } catch (e) {
        const err = e as ApiError;
        if (err.data?.status === 404) {
          // Still unknown — retry same key
          setSubmitting(true);
          submittingLock.current = true;
          try {
            const res = await createOrder(
              stored.payload,
              stored.idempotencyKey,
              activeSession.csrf_token,
            );
            clearIntent();
            setIntent(null);
            setOrder(res.data);
            clearCart();
            setCart([]);
            setView("status");
            pushToast(locale === "fa" ? "سفارش ثبت شد" : "Order placed", "success");
          } catch (e2) {
            const err2 = e2 as ApiError;
            const next = { ...stored, status: "unknown" as const };
            saveIntent(next);
            setIntent(next);
            pushToast(err2.message || err2.code, "danger");
          } finally {
            setSubmitting(false);
            submittingLock.current = false;
          }
        }
      }
    },
    [locale, pushToast],
  );

  useEffect(() => {
    if (!session) return;
    void recoverIntent(session);
  }, [session, recoverIntent]);

  useEffect(() => {
    if (!session || (view !== "orders" && view !== "status")) return;
    let cancelled = false;
    (async () => {
      try {
        const res = await fetchMyOrders(new URLSearchParams({ per_page: "20" }));
        if (!cancelled) setMyOrders(Array.isArray(res.data) ? res.data : []);
      } catch {
        /* ignore */
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [session, view]);

  useEffect(() => {
    if (view !== "status" || !order?.public_code || !session) return;
    const code = String(order.public_code);
    let cancelled = false;
    const tick = async () => {
      try {
        const res = await apiFetch<Envelope<Record<string, unknown>>>(`orders/${code}`, {
          headers: { "Cache-Control": "no-store" },
        });
        if (!cancelled) setOrder(res.data);
      } catch {
        /* keep last */
      }
    };
    const id = window.setInterval(() => void tick(), 4000);
    return () => {
      cancelled = true;
      window.clearInterval(id);
    };
  }, [view, order?.public_code, session]);

  const total = useMemo(() => cartTotal(cart), [cart]);
  const hasConflicts = cart.some((l) => l.priceConflict || l.unavailableReason);
  const rootCategories = useMemo(
    () => categories.filter((c) => c.parent_id === null),
    [categories],
  );
  const childCategories = useMemo(
    () => (categoryId ? categories.filter((c) => c.parent_id === categoryId) : []),
    [categories, categoryId],
  );

  async function openProduct(id: number, pushUrl = true) {
    setLoading(true);
    try {
      const res = await fetchProduct(id);
      setProduct(res.data);
      setQty(1);
      setNote("");
      setView("product");
      if (pushUrl) {
        const url = new URL(window.location.href);
        url.searchParams.set("product", String(id));
        url.searchParams.delete("track");
        url.searchParams.delete("orders");
        window.history.pushState({}, "", url.toString());
      }
    } catch {
      pushToast(locale === "fa" ? "محصول یافت نشد" : "Product not found", "danger");
    } finally {
      setLoading(false);
    }
  }

  function closeProduct() {
    setView("menu");
    setProduct(null);
    const url = new URL(window.location.href);
    url.searchParams.delete("product");
    window.history.pushState({}, "", url.toString());
  }

  function addToCart() {
    if (!product || !product.available) return;
    setCart((prev) => addLine(prev, product, qty, note));
    pushToast(locale === "fa" ? "به سبد اضافه شد" : "Added to cart", "success");
    closeProduct();
  }

  async function submitOrder(opts?: { afterPriceAccept?: boolean }) {
    if (!session) {
      pushToast(
        locale === "fa" ? "برای سفارش QR میز را اسکن کنید" : "Scan a table QR to order",
        "danger",
      );
      return;
    }
    if (cart.length === 0 || submittingLock.current) return;
    if (hasConflicts && !opts?.afterPriceAccept) {
      setPriceConfirmOpen(true);
      return;
    }

    const items = itemsFromCart(cart);
    const fp = payloadFingerprint(items);
    let active = loadIntent();
    if (
      active &&
      (active.status === "pending" || active.status === "unknown") &&
      payloadFingerprint(active.payload.items) === fp
    ) {
      // reuse key
    } else {
      if (active && active.status !== "confirmed") {
        clearIntent();
      }
      active = buildIntent(items, session.table.id);
      if (!saveIntent(active)) {
        pushToast(
          locale === "fa"
            ? "نمی‌توان intent را ذخیره کرد؛ بدون بازیابی امن ارسال نمی‌شود."
            : "Cannot persist intent; refusing unsafe submit.",
          "danger",
        );
        return;
      }
      setIntent(active);
    }

    submittingLock.current = true;
    setSubmitting(true);
    try {
      const res = await createOrder(active.payload, active.idempotencyKey, session.csrf_token);
      clearIntent();
      setIntent(null);
      setOrder(res.data);
      clearCart();
      setCart([]);
      setView("status");
      const url = new URL(window.location.href);
      url.searchParams.set("track", String(res.data.public_code ?? ""));
      url.searchParams.delete("product");
      window.history.pushState({}, "", url.toString());
      pushToast(locale === "fa" ? "سفارش ثبت شد" : "Order placed", "success");
    } catch (e) {
      const err = e as ApiError;
      if (err.code === "price_changed" || err.code === "product_unavailable") {
        const changes = (err.data?.changes as Array<{
          product_id: number;
          expected?: number;
          current_price?: number;
          reason?: string;
        }>) ?? [];
        setCart((prev) => applyPriceChanges(prev, changes));
        clearIntent();
        setIntent(null);
        setPriceConfirmOpen(true);
        pushToast(
          locale === "fa" ? "قیمت یا موجودی تغییر کرده" : "Price or availability changed",
          "danger",
        );
      } else if (!err.data?.status || err.data.status >= 500 || err.data.status === 0) {
        const next = { ...active, status: "unknown" as const };
        saveIntent(next);
        setIntent(next);
        pushToast(
          locale === "fa"
            ? "نتیجه نامشخص است؛ بازیابی با همان کلید انجام می‌شود"
            : "Outcome unknown; recovery will reuse the same key",
          "danger",
        );
      } else {
        pushToast(err.message || err.code, "danger");
      }
    } finally {
      setSubmitting(false);
      submittingLock.current = false;
    }
  }

  function confirmPriceUpdates() {
    setCart((prev) => acceptPriceUpdates(prev));
    setPriceConfirmOpen(false);
    clearIntent();
    setIntent(null);
    pushToast(
      locale === "fa" ? "قیمت‌ها به‌روز شد؛ دوباره ارسال کنید" : "Prices updated; submit again",
      "success",
    );
  }

  async function callWaiter() {
    if (!session) return;
    try {
      await apiFetch("calls", { method: "POST", body: "{}" }, { csrf: session.csrf_token });
      pushToast(locale === "fa" ? "گارسون فراخوانده شد" : "Waiter called", "success");
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    }
  }

  async function submitReview() {
    if (!session) return;
    try {
      await apiFetch(
        "reviews",
        { method: "POST", body: JSON.stringify({ rating, body: reviewBody || undefined }) },
        { csrf: session.csrf_token },
      );
      pushToast(locale === "fa" ? "نظر ثبت شد" : "Review submitted", "success");
      setView("menu");
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    }
  }

  async function confirmTableChange() {
    if (!confirmTable) return;
    try {
      clearCart();
      setCart([]);
      clearIntent();
      setIntent(null);
      const ex = await exchangeSession({
        table_token: confirmTable.token,
        confirm_table_change: true,
      });
      setSession({ table: ex.data.table, csrf_token: ex.data.csrf_token });
      setConfirmTable(null);
      const url = new URL(window.location.href);
      url.searchParams.delete("t");
      window.history.replaceState({}, "", url.toString());
      pushToast(
        locale === "fa" ? "میز تغییر کرد؛ سبد پاک شد" : "Table changed; cart cleared",
        "success",
      );
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    }
  }

  const statusLabel = (status: string) => {
    const mapFa: Record<string, string> = {
      submitted: "ثبت‌شده",
      accepted: "پذیرفته",
      preparing: "در حال آماده‌سازی",
      served: "سرو شده",
      cancelled: "لغو",
    };
    const mapEn: Record<string, string> = {
      submitted: "Submitted",
      accepted: "Accepted",
      preparing: "Preparing",
      served: "Served",
      cancelled: "Cancelled",
    };
    return (locale === "fa" ? mapFa : mapEn)[status] || status;
  };

  return (
    <AppChrome
      title={brand}
      subtitle={
        session
          ? `${locale === "fa" ? "میز" : "Table"} ${session.table.label}`
          : locale === "fa"
            ? "مرور منو — برای سفارش QR لازم است"
            : "Browse menu — QR required to order"
      }
    >
      {cartPersistWarn ? (
        <p className="c24-lab-note" role="status">
          {cartPersistWarn}
        </p>
      ) : null}
      {intent && (intent.status === "pending" || intent.status === "unknown") ? (
        <p className="c24-lab-note" role="status">
          {locale === "fa"
            ? "ارسال قبلی ناتمام است؛ از همان کلید استفاده می‌شود."
            : "A previous submit is unfinished; the same key will be reused."}
        </p>
      ) : null}

      <nav className="c24-menu-toolbar" aria-label={locale === "fa" ? "ناوبری منو" : "Menu navigation"}>
        <Button variant={view === "menu" ? "primary" : "ghost"} onClick={() => setView("menu")}>
          {locale === "fa" ? "منو" : "Menu"}
        </Button>
        <Button variant={view === "cart" ? "primary" : "ghost"} onClick={() => setView("cart")}>
          {locale === "fa" ? `سبد (${cart.length})` : `Cart (${cart.length})`}
        </Button>
        {session ? (
          <Button
            variant={view === "orders" || view === "status" ? "primary" : "ghost"}
            onClick={() => {
              setView("orders");
              const url = new URL(window.location.href);
              url.searchParams.set("orders", "1");
              url.searchParams.delete("product");
              window.history.pushState({}, "", url.toString());
            }}
          >
            {locale === "fa" ? "سفارش‌ها" : "Orders"}
          </Button>
        ) : null}
        {session ? (
          <>
            <Button variant="ghost" onClick={() => void callWaiter()}>
              {locale === "fa" ? "فراخوان" : "Call"}
            </Button>
            <Button variant={view === "review" ? "primary" : "ghost"} onClick={() => setView("review")}>
              {locale === "fa" ? "نظر" : "Review"}
            </Button>
          </>
        ) : null}
      </nav>

      {view === "menu" ? (
        <section className="c24-menu-section" aria-busy={loading}>
          <Search
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder={t("searchPlaceholder")}
            label={t("search")}
            clearLabel={t("searchClear")}
            onClear={() => setSearch("")}
          />
          <div className="c24-chip-row" role="list">
            <CategoryChip selected={categoryId === null} onClick={() => setCategoryId(null)}>
              {locale === "fa" ? "همه" : "All"}
            </CategoryChip>
            {(childCategories.length > 0 ? childCategories : rootCategories).map((c) => (
              <CategoryChip
                key={c.id}
                selected={categoryId === c.id}
                onClick={() => setCategoryId(c.id)}
              >
                {locale === "en" ? c.name_en || c.name_fa : c.name_fa}
              </CategoryChip>
            ))}
          </div>
          {loading ? <Skeleton lines={5} block /> : null}
          {error ? (
            <ErrorState
              title={t("errorTitle")}
              body={error}
              action={<Button onClick={() => setPage((p) => p)}>{t("retry")}</Button>}
            />
          ) : null}
          {!loading && !error && products.length === 0 ? (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          ) : null}
          <ul className="c24-product-grid">
            {products.map((p) => (
              <li key={p.id}>
                <article className="c24-product-card">
                  <button
                    type="button"
                    className="c24-product-card__media"
                    onClick={() => void openProduct(p.id)}
                  >
                    {p.image ? (
                      <img
                        src={p.image.url}
                        alt={p.image.alt || productName(locale, p)}
                        width={p.image.width || 320}
                        height={p.image.height || 320}
                        loading="lazy"
                      />
                    ) : (
                      <span className="c24-product-ph" aria-hidden />
                    )}
                  </button>
                  <div className="c24-product-card__body">
                    <h2 className="c24-product-card__title">
                      <button type="button" onClick={() => void openProduct(p.id)}>
                        {productName(locale, p)}
                      </button>
                    </h2>
                    <p className="c24-muted c24-product-card__price">
                      {formatPriceToman(locale, p.price_toman)}
                    </p>
                    {!p.available ? (
                      <span className="c24-badge c24-badge--danger">{t("badgeUnavailable")}</span>
                    ) : (
                      <Button
                        className="c24-product-card__add"
                        onClick={() => {
                          setCart((prev) => addLine(prev, p, 1, ""));
                          pushToast(
                            locale === "fa" ? "به سبد اضافه شد" : "Added to cart",
                            "success",
                          );
                        }}
                      >
                        {locale === "fa" ? "افزودن" : "Add"}
                      </Button>
                    )}
                  </div>
                </article>
              </li>
            ))}
          </ul>
          {totalPages > 1 ? (
            <div className="c24-cta-row">
              <Button
                variant="secondary"
                disabled={page <= 1}
                onClick={() => setPage((p) => Math.max(1, p - 1))}
              >
                {locale === "fa" ? "قبلی" : "Prev"}
              </Button>
              <span className="c24-muted">
                {page}/{totalPages}
              </span>
              <Button
                variant="secondary"
                disabled={page >= totalPages}
                onClick={() => setPage((p) => p + 1)}
              >
                {locale === "fa" ? "بعدی" : "Next"}
              </Button>
            </div>
          ) : null}
        </section>
      ) : null}

      {view === "product" && product ? (
        <section className="c24-product-detail">
          {product.image ? (
            <img
              className="c24-hero-img"
              src={product.image.url}
              alt={product.image.alt || productName(locale, product)}
            />
          ) : (
            <div className="c24-hero-ph" aria-hidden />
          )}
          <h2>{productName(locale, product)}</h2>
          <p className="c24-muted">
            {locale === "en"
              ? product.description_en || product.description_fa || ""
              : product.description_fa || ""}
          </p>
          <p>
            <strong>{formatPriceToman(locale, product.price_toman)}</strong>
          </p>
          <QuantityControl
            value={qty}
            onChange={setQty}
            min={1}
            max={99}
            label={t("quantityLabel")}
            decreaseLabel={t("decrease")}
            increaseLabel={t("increase")}
          />
          <label className="c24-field">
            <span className="c24-field__label">{locale === "fa" ? "یادداشت" : "Note"}</span>
            <textarea
              className="c24-textarea"
              value={note}
              onChange={(e) => setNote(e.target.value)}
              maxLength={300}
              rows={3}
            />
          </label>
          <div className="c24-cta-row">
            <Button variant="secondary" onClick={closeProduct}>
              {t("back")}
            </Button>
            <Button disabled={!product.available} onClick={addToCart}>
              {locale === "fa" ? "افزودن به سبد" : "Add to cart"}
            </Button>
          </div>
        </section>
      ) : null}

      {view === "cart" ? (
        <section className="c24-cart">
          {cart.length === 0 ? (
            <EmptyState
              title={locale === "fa" ? "سبد خالی است" : "Cart is empty"}
              body={locale === "fa" ? "محصولی از منو اضافه کنید" : "Add items from the menu"}
            />
          ) : (
            <ul className="c24-cart-list">
              {cart.map((l) => (
                <li key={`${l.productId}-${l.note}`} className="c24-cart-row">
                  <div>
                    <strong>{locale === "en" ? l.nameEn || l.nameFa : l.nameFa}</strong>
                    <p className="c24-muted">
                      {formatPriceToman(locale, l.unitPrice * l.quantity)}
                    </p>
                    {l.note ? <p className="c24-muted">{l.note}</p> : null}
                    {l.priceConflict ? (
                      <p className="c24-badge c24-badge--danger" role="status">
                        {locale === "fa"
                          ? `قیمت جدید: ${formatPriceToman(locale, l.priceConflict.current)}`
                          : `New price: ${formatPriceToman(locale, l.priceConflict.current)}`}
                      </p>
                    ) : null}
                    {l.unavailableReason ? (
                      <p className="c24-badge c24-badge--danger">{t("badgeUnavailable")}</p>
                    ) : null}
                  </div>
                  <QuantityControl
                    value={l.quantity}
                    onChange={(q) =>
                      setCart((prev) => setLineQuantity(prev, l.productId, l.note, q))
                    }
                    min={0}
                    max={99}
                    label={t("quantityLabel")}
                    decreaseLabel={t("decrease")}
                    increaseLabel={t("increase")}
                  />
                </li>
              ))}
            </ul>
          )}
          <p className="c24-cart-total">
            <strong>
              {locale === "fa" ? "جمع" : "Total"}: {formatPriceToman(locale, total)}
            </strong>
          </p>
          <Button
            className="c24-cta-full"
            disabled={cart.length === 0 || cart.every((l) => l.unavailableReason)}
            loading={submitting}
            onClick={() => void submitOrder()}
          >
            {locale === "fa" ? "ارسال سفارش" : "Submit order"}
          </Button>
        </section>
      ) : null}

      {view === "orders" ? (
        <section className="c24-stack">
          <h2 className="c24-section-title">
            {locale === "fa" ? "سفارش‌های این نشست" : "Orders for this session"}
          </h2>
          {myOrders.length === 0 ? (
            <EmptyState
              title={locale === "fa" ? "سفارشی نیست" : "No orders"}
              body={locale === "fa" ? "پس از ارسال اینجا می‌آید" : "Placed orders appear here"}
            />
          ) : (
            <ul className="c24-cart-list">
              {myOrders.map((o) => (
                <li key={String(o.id)} className="c24-cart-row">
                  <div>
                    <strong>{String(o.public_code)}</strong>
                    <p className="c24-muted">
                      {statusLabel(String(o.status))} · {String(o.payment_status)}
                    </p>
                    <p>{formatPriceToman(locale, Number(o.total_toman) || 0)}</p>
                  </div>
                  <Button
                    variant="secondary"
                    onClick={() => {
                      setOrder(o);
                      setView("status");
                      const url = new URL(window.location.href);
                      url.searchParams.set("track", String(o.public_code));
                      url.searchParams.delete("orders");
                      window.history.pushState({}, "", url.toString());
                    }}
                  >
                    {locale === "fa" ? "پیگیری" : "Track"}
                  </Button>
                </li>
              ))}
            </ul>
          )}
        </section>
      ) : null}

      {view === "status" && order ? (
        <section className="c24-status">
          <h2>{locale === "fa" ? "پیگیری سفارش" : "Order status"}</h2>
          <p>
            {locale === "fa" ? "کد" : "Code"}: <strong>{String(order.public_code)}</strong>
          </p>
          <ol className="c24-status-steps">
            {["submitted", "accepted", "preparing", "served"].map((step) => {
              const current = String(order.status);
              const orderSteps = ["submitted", "accepted", "preparing", "served"];
              const done =
                current !== "cancelled" &&
                orderSteps.indexOf(current) >= orderSteps.indexOf(step);
              return (
                <li key={step} className={done ? "is-done" : undefined}>
                  {statusLabel(step)}
                </li>
              );
            })}
          </ol>
          <p>
            {locale === "fa" ? "وضعیت عملیاتی" : "Operational"}:{" "}
            <strong>{statusLabel(String(order.status))}</strong>
          </p>
          <p>
            {locale === "fa" ? "وضعیت مالی" : "Payment"}:{" "}
            <strong>{String(order.payment_status ?? "unpaid")}</strong>
          </p>
          <p>{formatPriceToman(locale, Number(order.total_toman) || 0)}</p>
          {Array.isArray(order.items) ? (
            <ul className="c24-cart-list">
              {(order.items as Array<Record<string, unknown>>).map((it, idx) => (
                <li key={idx}>
                  {String(it.name_fa ?? it.name_en ?? "")} × {String(it.quantity)}
                  {it.note ? ` — ${String(it.note)}` : ""}
                </li>
              ))}
            </ul>
          ) : null}
          <Button variant="secondary" onClick={() => setView("menu")}>
            {locale === "fa" ? "بازگشت به منو" : "Back to menu"}
          </Button>
        </section>
      ) : null}

      {view === "review" ? (
        <section className="c24-review">
          <h2>{locale === "fa" ? "نظر درباره کافه" : "Review the cafe"}</h2>
          <label className="c24-field">
            <span className="c24-field__label">{locale === "fa" ? "امتیاز" : "Rating"}</span>
            <select
              className="c24-input"
              value={rating}
              onChange={(e) => setRating(Number(e.target.value))}
            >
              {[1, 2, 3, 4, 5].map((n) => (
                <option key={n} value={n}>
                  {n}
                </option>
              ))}
            </select>
          </label>
          <label className="c24-field">
            <span className="c24-field__label">{locale === "fa" ? "متن" : "Comment"}</span>
            <textarea
              className="c24-textarea"
              value={reviewBody}
              onChange={(e) => setReviewBody(e.target.value)}
              rows={4}
              maxLength={1000}
            />
          </label>
          <Button onClick={() => void submitReview()}>
            {locale === "fa" ? "ارسال نظر" : "Send review"}
          </Button>
        </section>
      ) : null}

      <Dialog
        open={priceConfirmOpen}
        title={locale === "fa" ? "تغییر قیمت/موجودی" : "Price or availability changed"}
        closeLabel={t("close")}
        onClose={() => setPriceConfirmOpen(false)}
        variant="sheet"
        actions={
          <>
            <Button variant="secondary" onClick={() => setPriceConfirmOpen(false)}>
              {t("cancel")}
            </Button>
            <Button onClick={confirmPriceUpdates}>
              {locale === "fa" ? "پذیرش قیمت جدید" : "Accept new prices"}
            </Button>
          </>
        }
      >
        <p>
          {locale === "fa"
            ? "پس از پذیرش، جمع سبد به‌روز می‌شود و برای ارسال کلید جدید لازم است."
            : "After accept, cart totals update and a new submit key is required."}
        </p>
        <ul>
          {cart
            .filter((l) => l.priceConflict || l.unavailableReason)
            .map((l) => (
              <li key={`${l.productId}-${l.note}`}>
                {locale === "en" ? l.nameEn || l.nameFa : l.nameFa}
                {l.priceConflict
                  ? `: ${l.priceConflict.expected} → ${l.priceConflict.current}`
                  : ` (${t("badgeUnavailable")})`}
              </li>
            ))}
        </ul>
      </Dialog>

      <Dialog
        open={Boolean(confirmTable)}
        title={locale === "fa" ? "تغییر میز؟" : "Change table?"}
        closeLabel={t("close")}
        onClose={() => {
          setConfirmTable(null);
          const url = new URL(window.location.href);
          url.searchParams.delete("t");
          window.history.replaceState({}, "", url.toString());
        }}
        variant="sheet"
        actions={
          <>
            <Button
              variant="secondary"
              onClick={() => {
                setConfirmTable(null);
                const url = new URL(window.location.href);
                url.searchParams.delete("t");
                window.history.replaceState({}, "", url.toString());
              }}
            >
              {t("cancel")}
            </Button>
            <Button onClick={() => void confirmTableChange()}>{t("confirm")}</Button>
          </>
        }
      >
        <p>
          {locale === "fa"
            ? "نشست میز جدید جایگزین می‌شود و سبد پاک خواهد شد."
            : "A new table session will replace the current one and clear the cart."}
        </p>
      </Dialog>
    </AppChrome>
  );
}
