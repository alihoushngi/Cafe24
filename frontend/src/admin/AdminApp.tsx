import { useCallback, useEffect, useState } from "react";
import QRCode from "qrcode";
import { AppChrome } from "@/app/AppChrome";
import { useLocale } from "@/locale/LocaleContext";
import { formatPriceToman } from "@/locale/format";
import { Button } from "@/ui/Button";
import { EmptyState } from "@/ui/EmptyState";
import { ErrorState } from "@/ui/ErrorState";
import { Skeleton } from "@/ui/Skeleton";
import { useToast } from "@/ui/Toast";
import { Input } from "@/ui/Input";
import { staffGet, staffMutate, type ApiError } from "@/api/client";
import type { AdminCategory, AdminProduct } from "@/types/catalog";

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
  table_label_snapshot?: string;
};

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
};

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
  const [productDraft, setProductDraft] = useState({
    name_fa: "",
    name_en: "",
    price_toman: "0",
  });
  const [busy, setBusy] = useState(false);

  const loadTab = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      if (tab === "dashboard") {
        const res = await staffGet<Record<string, unknown>>("admin/reports/summary");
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
        const res = await staffGet<AdminOrder[]>("admin/orders?per_page=50");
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
  }, [tab]);

  useEffect(() => {
    void loadTab();
  }, [loadTab]);

  async function createProduct() {
    setBusy(true);
    try {
      await staffMutate("admin/products", "POST", {
        name_fa: productDraft.name_fa,
        name_en: productDraft.name_en || null,
        price_toman: Number(productDraft.price_toman),
        available: true,
        status: "publish",
      });
      setProductDraft({ name_fa: "", name_en: "", price_toman: "0" });
      pushToast(locale === "fa" ? "محصول ساخته شد" : "Product created", "success");
      await loadTab();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function toggleProductAvailable(p: AdminProduct) {
    setBusy(true);
    try {
      await staffMutate(`admin/products/${p.id}`, "PATCH", { available: !p.available });
      await loadTab();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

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

  async function rotateTable(id: number) {
    setBusy(true);
    try {
      await staffMutate(`admin/tables/${id}/rotate-token`, "POST", {});
      pushToast(locale === "fa" ? "توکن QR چرخید" : "QR token rotated", "success");
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function printQr(id: number) {
    try {
      const res = await staffGet<{ url: string; label: string }>(`admin/tables/${id}/qr-payload`);
      const url = res.data.url;
      const label = res.data.label;
      const dataUrl = await QRCode.toDataURL(url, { width: 280, margin: 1 });
      const w = window.open("", "_blank", "noopener,noreferrer,width=480,height=720");
      if (!w) {
        pushToast(locale === "fa" ? "پاپ‌آپ مسدود شد" : "Popup blocked", "danger");
        return;
      }
      const title = locale === "fa" ? "چاپ QR میز" : "Print table QR";
      const hint =
        locale === "fa"
          ? "این برگه فقط برای چاپ کارکنان است. توکن را در کانال عمومی نفرستید."
          : "Staff print sheet only. Do not share the token on public channels.";
      w.document.write(`<!doctype html><html lang="${locale}"><head><meta charset="utf-8"/><title>${title} ${label}</title>
<style>
body{font-family:system-ui,sans-serif;padding:24px;text-align:center;color:#111}
img{width:280px;height:280px}
.url{word-break:break-all;font-size:11px;margin-top:12px;max-width:36rem;margin-inline:auto}
@media print{button{display:none}}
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
      pushToast(err.message || err.code, "danger");
    }
  }

  async function settleOrder(o: AdminOrder) {
    setBusy(true);
    try {
      await staffMutate(`admin/orders/${o.id}/settle`, "POST", {
        method: "cash",
        version: o.version,
      });
      pushToast(locale === "fa" ? "تسویه شد" : "Settled", "success");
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

      {!loading && !error && tab === "dashboard" && summary ? (
        <section className="c24-stack">
          <h2 className="c24-section-title">{locale === "fa" ? "خلاصه فروش تسویه‌شده" : "Settled sales summary"}</h2>
          <pre className="c24-lab-note" style={{ whiteSpace: "pre-wrap" }}>
            {JSON.stringify(summary, null, 2)}
          </pre>
          <p className="c24-muted">
            {locale === "fa"
              ? "گزارش فقط بر اساس تسویه واقعی است، نه ثبت سفارش."
              : "Reports use settled sales, not mere order placement."}
          </p>
        </section>
      ) : null}

      {!loading && !error && tab === "catalog" ? (
        <section className="c24-stack">
          <h2 className="c24-section-title">{locale === "fa" ? "محصول جدید" : "New product"}</h2>
          <Input
            label={locale === "fa" ? "نام فارسی" : "Name (FA)"}
            value={productDraft.name_fa}
            onChange={(e) => setProductDraft((d) => ({ ...d, name_fa: e.target.value }))}
          />
          <Input
            label={locale === "fa" ? "نام انگلیسی (اختیاری)" : "Name (EN optional)"}
            value={productDraft.name_en}
            onChange={(e) => setProductDraft((d) => ({ ...d, name_en: e.target.value }))}
          />
          <Input
            label={locale === "fa" ? "قیمت تومان" : "Price (toman)"}
            inputMode="numeric"
            value={productDraft.price_toman}
            onChange={(e) => setProductDraft((d) => ({ ...d, price_toman: e.target.value }))}
          />
          <Button loading={busy} onClick={() => void createProduct()}>
            {locale === "fa" ? "ایجاد" : "Create"}
          </Button>

          <h2 className="c24-section-title">{locale === "fa" ? "محصولات" : "Products"}</h2>
          {products.length === 0 ? (
            <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
          ) : (
            <table className="c24-table">
              <thead>
                <tr>
                  <th>{locale === "fa" ? "نام" : "Name"}</th>
                  <th>{locale === "fa" ? "قیمت" : "Price"}</th>
                  <th>{locale === "fa" ? "وضعیت" : "Status"}</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {products.map((p) => (
                  <tr key={p.id}>
                    <td>{locale === "en" ? p.name_en || p.name_fa : p.name_fa}</td>
                    <td>{formatPriceToman(locale, p.price_toman)}</td>
                    <td>
                      {p.status} / {p.available ? t("badgeAvailable") : t("badgeUnavailable")}
                    </td>
                    <td>
                      <Button variant="ghost" onClick={() => void toggleProductAvailable(p)}>
                        {p.available
                          ? locale === "fa"
                            ? "ناموجود"
                            : "Mark unavailable"
                          : locale === "fa"
                            ? "موجود"
                            : "Mark available"}
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}

          <h2 className="c24-section-title">{locale === "fa" ? "دسته‌ها" : "Categories"}</h2>
          <ul className="c24-cart-list">
            {categories.map((c) => (
              <li key={c.id}>
                {locale === "en" ? c.name_en || c.name_fa : c.name_fa}
                {!c.active || !c.path_active ? (
                  <span className="c24-muted"> ({locale === "fa" ? "غیرفعال" : "inactive"})</span>
                ) : null}
              </li>
            ))}
          </ul>
        </section>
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
                      <Button variant="ghost" onClick={() => void rotateTable(tbl.id)}>
                        {locale === "fa" ? "چرخش توکن" : "Rotate"}
                      </Button>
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
                    <td>{o.public_code}</td>
                    <td>{o.table_label_snapshot ?? "—"}</td>
                    <td>
                      {o.status} / {o.payment_status}
                    </td>
                    <td>{formatPriceToman(locale, o.total_toman)}</td>
                    <td>
                      {o.status === "served" && o.payment_status === "unpaid" ? (
                        <Button loading={busy} onClick={() => void settleOrder(o)}>
                          {locale === "fa" ? "تسویه نقدی" : "Settle cash"}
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
                    <p className="c24-muted">{r.status}</p>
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
    </AppChrome>
  );
}
