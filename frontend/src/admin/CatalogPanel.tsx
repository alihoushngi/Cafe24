import { categoryImage } from "@/menu/categoryImage";
import { useState } from "react";
import { useLocale } from "@/locale/LocaleContext";
import { formatPriceToman, stateLabel } from "@/locale/format";
import { Button } from "@/ui/Button";
import { EmptyState } from "@/ui/EmptyState";
import { Dialog } from "@/ui/Dialog";
import { Input } from "@/ui/Input";
import { useToast } from "@/ui/Toast";
import { staffMutate, type ApiError } from "@/api/client";
import type { AdminCategory, AdminProduct } from "@/types/catalog";

type Props = {
  products: AdminProduct[];
  categories: AdminCategory[];
  busy: boolean;
  setBusy: (v: boolean) => void;
  onReload: () => Promise<void>;
};

type ProductForm = {
  id: number | null;
  name_fa: string;
  name_en: string;
  description_fa: string;
  description_en: string;
  price_toman: string;
  quantity_limit: string;
  sort_order: number;
  available: boolean;
  status: "draft" | "publish";
  categories: number[];
  primary_category_id: number | null;
  image_id: number | null;
  gallery_ids: number[];
};

const emptyProduct = (): ProductForm => ({
  id: null,
  name_fa: "",
  name_en: "",
  description_fa: "",
  description_en: "",
  price_toman: "0",
  quantity_limit: "",
  sort_order: 0,
  available: true,
  status: "draft",
  categories: [],
  primary_category_id: null,
  image_id: null,
  gallery_ids: [],
});

declare global {
  interface Window {
    wp?: {
      media?: (opts: Record<string, unknown>) => {
        on: (event: string, cb: () => void) => void;
        open: () => void;
        state: () => { get: (key: string) => { first: () => { id: number; get: (key: string) => unknown }; toArray: () => Array<{ id: number; get: (key: string) => unknown }> } };
      };
    };
  }
}

export function CatalogPanel({ products, categories, busy, setBusy, onReload }: Props) {
  const { locale, t } = useLocale();
  const { pushToast } = useToast();
  const [editorOpen, setEditorOpen] = useState(false);
  const [form, setForm] = useState<ProductForm>(emptyProduct);
  const [catForm, setCatForm] = useState({
    id: null as number | null,
    name_fa: "",
    name_en: "",
    parent_id: "" as string,
    image_id: null as number | null,
    active: true,
    description_fa: "", description_en: "", sort_order: 0,
  });
  const [mediaUrls, setMediaUrls] = useState<Record<number, string>>({});
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [fieldErrors, setFieldErrors] = useState<string[]>([]);
  const [importFile, setImportFile] = useState<File | null>(null);
  const [importStatus, setImportStatus] = useState("");

  async function importMenu() {
    if (!importFile || busy) return;
    setBusy(true);
    try {
      if (importFile.size > 20000000) throw new Error(locale === "fa" ? "حداکثر حجم فایل ۲۰ مگابایت است" : "File limit is 20MB");
      const data: unknown = JSON.parse(await importFile.text());
      const rows = (data as { products?: unknown[] })?.products;
      if (!Array.isArray(rows) || !rows.length || rows.length > 120) throw new Error(locale === "fa" ? "فایل منو معتبر نیست" : "Invalid menu file");
      for (let i = 0; i < rows.length; i++) {
        setImportStatus(`${i + 1} / ${rows.length}`);
        await staffMutate("admin/catalog/import-product", "POST", rows[i]);
      }
      setImportStatus(locale === "fa" ? `${rows.length} آیتم بررسی و وارد شد؛ موارد قبلی تکرار نشدند.` : `${rows.length} items processed; existing imports skipped.`);
      pushToast(locale === "fa" ? `${rows.length} آیتم بررسی و وارد شد` : `${rows.length} items processed`, "success");
      await onReload();
    } catch (e) {
      const message = (e as Error).message || "Import failed";
      setImportStatus(previous => `${previous} · ${message}`);
      pushToast(message, "danger");
      await onReload();
    } finally { setBusy(false); }
  }

  function pickMedia(multiple: boolean): Promise<number[]> {
    return new Promise((resolve, reject) => {
      if (!window.wp?.media) {
        reject(new Error("media_unavailable"));
        return;
      }
      const frame = window.wp.media({
        title: locale === "fa" ? "انتخاب تصویر" : "Select image",
        multiple,
        library: { type: "image" },
      });
      const restoreEditor = editorOpen;
      setEditorOpen(false);
      frame.on("close", () => { if (restoreEditor) setEditorOpen(true); });
      frame.on("select", () => {
        const selection = frame.state().get("selection");
        const images = selection.toArray();
        setMediaUrls(previous => ({ ...previous, ...Object.fromEntries(images.map(image => [image.id, String(image.get("url") || "")])) }));
        if (multiple) {
          resolve(selection.toArray().map((a) => a.id));
        } else {
          const first = selection.first();
          resolve(first ? [first.id] : []);
        }
      });
      frame.open();
    });
  }

  function editProduct(p: AdminProduct) {
    setMediaUrls(previous => ({ ...previous, ...(p.image_id && p.image ? { [p.image_id]: p.image.url } : {}), ...Object.fromEntries(p.gallery_ids.map((id, i) => [id, p.gallery[i]?.url || ""])) }));
    setEditorOpen(true);
    setForm({
      id: p.id,
      name_fa: p.name_fa,
      name_en: p.name_en ?? "",
      description_fa: p.description_fa ?? "",
      description_en: p.description_en ?? "",
      price_toman: String(p.price_toman),
      quantity_limit: p.quantity_limit_override ? String(p.quantity_limit_override) : "",
      sort_order: p.sort_order,
      available: p.available,
      status: p.status === "publish" ? "publish" : "draft",
      categories: [...p.categories],
      primary_category_id: p.primary_category_id,
      image_id: p.image_id,
      gallery_ids: [...p.gallery_ids],
    });
    setFieldErrors([]);
  }

  async function saveProduct() {
    setBusy(true);
    setFieldErrors([]);
    const body: Record<string, unknown> = {
      name_fa: form.name_fa,
      name_en: form.name_en.trim() === "" ? null : form.name_en,
      description_fa: form.description_fa || null,
      description_en: form.description_en.trim() === "" ? null : form.description_en,
      price_toman: Number(form.price_toman),
      quantity_limit: form.quantity_limit === "" ? null : Number(form.quantity_limit),
      sort_order: form.sort_order,
      available: form.available,
      status: form.status,
      categories: form.categories,
      primary_category_id: form.primary_category_id,
      image_id: form.image_id,
      gallery_ids: form.gallery_ids,
    };
    try {
      if (form.id) {
        await staffMutate(`admin/products/${form.id}`, "PATCH", body);
      } else {
        await staffMutate("admin/products", "POST", body);
      }
      setForm(emptyProduct()); setEditorOpen(false);
      pushToast(locale === "fa" ? "محصول ذخیره شد" : "Product saved", "success");
      await onReload();
    } catch (e) {
      const err = e as ApiError;
      setFieldErrors(err.data?.fields ?? []);
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function archiveProduct(id: number) {
    if (!window.confirm(locale === "fa" ? "محصول بایگانی شود؟" : "Archive this product?")) return;
    setBusy(true);
    try {
      await staffMutate(`admin/products/${id}`, "DELETE");
      pushToast(locale === "fa" ? "بایگانی شد" : "Archived", "success");
      await onReload();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function saveCategory() {
    setBusy(true);
    try {
      const body = {
        name_fa: catForm.name_fa,
        name_en: catForm.name_en.trim() === "" ? null : catForm.name_en,
        parent_id: catForm.parent_id === "" ? null : Number(catForm.parent_id),
        active: catForm.active,
        image_id: catForm.image_id,
        description_fa: catForm.description_fa, description_en: catForm.description_en || null, sort_order: catForm.sort_order,
      };
      if (catForm.id) {
        await staffMutate(`admin/categories/${catForm.id}`, "PATCH", body);
      } else {
        await staffMutate("admin/categories", "POST", body);
      }
      setCatForm({ id: null, name_fa: "", name_en: "", parent_id: "", active: true, image_id: null, description_fa: "", description_en: "", sort_order: 0 });
      pushToast(locale === "fa" ? "دسته ذخیره شد" : "Category saved", "success");
      await onReload();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  async function deleteCategory(id: number) {
    if (!window.confirm(locale === "fa" ? "دسته حذف شود؟ دسته متصل به محصول قابل حذف نیست." : "Delete this category? Linked categories cannot be deleted.")) return;
    setBusy(true);
    try {
      await staffMutate(`admin/categories/${id}`, "DELETE");
      pushToast(locale === "fa" ? "دسته حذف شد" : "Category deleted", "success");
      await onReload();
    } catch (e) {
      const err = e as ApiError;
      pushToast(err.message || err.code, "danger");
    } finally {
      setBusy(false);
    }
  }

  function toggleCategory(id: number) {
    setForm((f) => {
      const has = f.categories.includes(id);
      const categories = has ? f.categories.filter((c) => c !== id) : [...f.categories, id];
      let primary = f.primary_category_id;
      if (primary && !categories.includes(primary)) primary = categories[0] ?? null;
      if (!primary && categories.length > 0) primary = categories[0] ?? null;
      return { ...f, categories, primary_category_id: primary };
    });
  }

  return (
    <section className="c24-stack">
      <details className="c24-lab-note">
        <summary>{locale === "fa" ? "درون‌ریزی منو با تصویر" : "Import menu with images"}</summary>
        <p>{locale === "fa" ? "فایل JSON آمادهٔ کافه را انتخاب کنید. آیتم‌های واردشدهٔ قبلی بازنویسی نمی‌شوند؛ پس از خطا می‌توانید همان فایل را دوباره اجرا کنید." : "Choose a prepared Cafe24 JSON file. Existing imports are preserved; retry the same file after an error."}</p>
        <Input type="file" accept="application/json,.json" label={locale === "fa" ? "فایل منو" : "Menu file"} disabled={busy} onChange={e => setImportFile(e.target.files?.[0] ?? null)} />
        <Button disabled={!importFile || busy} loading={busy} onClick={() => void importMenu()}>{locale === "fa" ? "شروع درون‌ریزی منو" : "Start menu import"}</Button>
        <p role="status" aria-live="polite">{importStatus}</p>
      </details>
      <Button onClick={() => { setForm(emptyProduct()); setEditorOpen(true); }}>افزودن محصول جدید</Button>
      <Dialog open={editorOpen} variant="sheet" title={form.id ? "ویرایش محصول" : "محصول جدید"} closeLabel={t("close")} onClose={() => setEditorOpen(false)}><div className="c24-editor-grid"><h2 id="c24-product-editor" className="c24-section-title">
        {form.id
          ? locale === "fa"
            ? `ویرایش محصول #${form.id}`
            : `Edit product #${form.id}`
          : locale === "fa"
            ? "محصول جدید"
            : "New product"}
      </h2>
      {fieldErrors.length > 0 ? (
        <p className="c24-lab-note" role="alert">
          {locale === "fa" ? "فیلدها" : "Fields"}: {fieldErrors.join(", ")}
        </p>
      ) : null}
      <Input
        label={locale === "fa" ? "نام فارسی" : "Name FA"}
        value={form.name_fa}
        onChange={(e) => setForm((f) => ({ ...f, name_fa: e.target.value }))}
      />
      <label className="c24-field">
        <span className="c24-field__label">{locale === "fa" ? "توضیح فارسی" : "Description FA"}</span>
        <textarea
          className="c24-textarea"
          rows={2}
          value={form.description_fa}
          onChange={(e) => setForm((f) => ({ ...f, description_fa: e.target.value }))}
        />
      </label>
      <Input
        label={locale === "fa" ? "قیمت تومان" : "Price toman"}
        inputMode="numeric"
        value={form.price_toman}
        onChange={(e) => setForm((f) => ({ ...f, price_toman: e.target.value }))}
      />
      <Input type="number" min={1} max={99} label="سقف تعداد مشتری (خالی: سقف کلی)" value={form.quantity_limit} onChange={e => setForm(f => ({ ...f, quantity_limit: e.target.value }))} />
      <Input type="number" label={locale === "fa" ? "ترتیب نمایش محصول" : "Product sort order"} value={form.sort_order} onChange={e => setForm(f => ({ ...f, sort_order: Number(e.target.value) }))} />
      <label className="c24-field">
        <span className="c24-field__label">{locale === "fa" ? "وضعیت" : "Status"}</span>
        <select
          className="c24-input"
          value={form.status}
          onChange={(e) =>
            setForm((f) => ({ ...f, status: e.target.value === "publish" ? "publish" : "draft" }))
          }
        >
          <option value="draft">{stateLabel(locale, "draft")}</option>
          <option value="publish">{stateLabel(locale, "publish")}</option>
        </select>
      </label>
      <label className="c24-field">
        <span className="c24-field__label">{locale === "fa" ? "موجود" : "Available"}</span>
        <input
          type="checkbox"
          checked={form.available}
          onChange={(e) => setForm((f) => ({ ...f, available: e.target.checked }))}
        />
      </label>
      <fieldset className="c24-field">
        <legend className="c24-field__label">{locale === "fa" ? "دسته‌ها" : "Categories"}</legend>
        {categories.map((c) => (
          <label key={c.id} className="c24-row">
            <input
              type="checkbox"
              checked={form.categories.includes(c.id)}
              onChange={() => toggleCategory(c.id)}
            />
            <span>{locale === "en" ? c.name_en || c.name_fa : c.name_fa}</span>
          </label>
        ))}
      </fieldset>
      <label className="c24-field">
        <span className="c24-field__label">{locale === "fa" ? "دسته اصلی" : "Primary category"}</span>
        <select
          className="c24-input"
          value={form.primary_category_id ?? ""}
          onChange={(e) =>
            setForm((f) => ({
              ...f,
              primary_category_id: e.target.value === "" ? null : Number(e.target.value),
            }))
          }
        >
          <option value="">—</option>
          {form.categories.map((id) => {
            const c = categories.find((x) => x.id === id);
            return (
              <option key={id} value={id}>
                {c ? (locale === "en" ? c.name_en || c.name_fa : c.name_fa) : id}
              </option>
            );
          })}
        </select>
      </label>
      <div className="c24-media-preview">
        {form.image_id && mediaUrls[form.image_id] && <img src={mediaUrls[form.image_id]} alt={locale === "fa" ? "تصویر اصلی محصول" : "Featured product image"} />}
        {form.gallery_ids.map((id, index) => <div key={id}>{mediaUrls[id] && <img src={mediaUrls[id]} alt={`${locale === "fa" ? "تصویر گالری" : "Gallery image"} ${index + 1}`} />}<div className="c24-row"><Button variant="ghost" disabled={index === 0} onClick={() => setForm(f => { const ids = [...f.gallery_ids]; [ids[index - 1], ids[index]] = [ids[index]!, ids[index - 1]!]; return { ...f, gallery_ids: ids }; })}>{locale === "fa" ? "قبلی" : "Earlier"}</Button><Button variant="ghost" onClick={() => setForm(f => ({ ...f, gallery_ids: f.gallery_ids.filter(value => value !== id) }))}>{locale === "fa" ? "حذف" : "Remove"}</Button></div></div>)}
      </div>
      <div className="c24-row">
        <Button
          variant="secondary"
          type="button"
          onClick={() => {
            void pickMedia(false)
              .then((ids) => setForm((f) => ({ ...f, image_id: ids[0] ?? null })))
              .catch(() =>
                pushToast(
                  locale === "fa" ? "Media Library در دسترس نیست" : "Media Library unavailable",
                  "danger",
                ),
              );
          }}
        >
          {locale === "fa"
            ? `تصویر اصلی (${form.image_id ?? "—"})`
            : `Featured (${form.image_id ?? "—"})`}
        </Button>
        <Button
          variant="secondary"
          type="button"
          onClick={() => {
            void pickMedia(true)
              .then((ids) => setForm((f) => ({ ...f, gallery_ids: ids })))
              .catch(() =>
                pushToast(
                  locale === "fa" ? "Media Library در دسترس نیست" : "Media Library unavailable",
                  "danger",
                ),
              );
          }}
        >
          {locale === "fa"
            ? `گالری (${form.gallery_ids.length})`
            : `Gallery (${form.gallery_ids.length})`}
        </Button>
        {form.image_id ? <Button variant="ghost" onClick={() => setForm(f => ({ ...f, image_id: null }))}>{locale === "fa" ? "حذف تصویر اصلی" : "Remove featured image"}</Button> : null}
        {form.gallery_ids.length ? <Button variant="ghost" onClick={() => setForm(f => ({ ...f, gallery_ids: [] }))}>{locale === "fa" ? "پاک‌کردن گالری" : "Clear gallery"}</Button> : null}
        <Button type="button" variant="ghost" onClick={() => setForm(emptyProduct())}>
          {t("cancel")}
        </Button>
        <Button loading={busy} onClick={() => void saveProduct()}>
          {t("save")}
        </Button>
      </div>

      </div></Dialog><h2 className="c24-section-title">{locale === "fa" ? "محصولات" : "Products"}</h2>
      <div className="c24-row"><Input label={locale === "fa" ? "جست‌وجوی محصولات" : "Search products"} value={search} onChange={e => setSearch(e.target.value)} /><label className="c24-field"><span>{locale === "fa" ? "وضعیت محصول" : "Product status"}</span><select className="c24-input" value={status} onChange={e => setStatus(e.target.value)}><option value="">{locale === "fa" ? "همه" : "All"}</option>{["draft", "publish", "trash"].map(v => <option value={v} key={v}>{stateLabel(locale, v)}</option>)}</select></label></div>
      {products.length === 0 ? (
        <EmptyState title={t("emptyTitle")} body={t("emptyBody")} />
      ) : (
        <table className="c24-table">
          <thead>
            <tr>
              <th>تصویر</th><th>{locale === "fa" ? "نام" : "Name"}</th>
              <th>{locale === "fa" ? "قیمت" : "Price"}</th>
              <th>{locale === "fa" ? "وضعیت" : "Status"}</th><th>موجودی</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {products.filter(p => (!status || p.status === status) && `${p.name_fa} ${p.name_en || ""}`.toLocaleLowerCase().includes(search.toLocaleLowerCase())).map((p) => (
              <tr key={p.id}>
                <td>{p.image && <img src={p.image.url} alt="" width={48} height={48} loading="lazy" style={{ objectFit: "contain" }} />}</td><td>{locale === "en" ? p.name_en || p.name_fa : p.name_fa}</td>
                <td>{formatPriceToman(locale, p.price_toman)}</td>
                <td>
                  {stateLabel(locale, p.status)}
                </td><td>{p.available ? t("badgeAvailable") : t("badgeUnavailable")}
                </td>
                <td className="c24-row">
                  <Button variant="ghost" onClick={() => editProduct(p)}>
                    {locale === "fa" ? "ویرایش" : "Edit"}
                  </Button>
                  <Button variant="danger" onClick={() => void archiveProduct(p.id)}>
                    {locale === "fa" ? "بایگانی" : "Archive"}
                  </Button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}

      <div className="c24-editor-grid"><h2 className="c24-section-title">{locale === "fa" ? "دسته‌ها" : "Categories"}</h2>
      <div className="c24-category-image-editor">
        {catForm.image_id && (mediaUrls[catForm.image_id] || categories.find(c => c.id === catForm.id)?.image?.url) && <img src={mediaUrls[catForm.image_id] || categories.find(c => c.id === catForm.id)?.image?.url} alt="تصویر دسته" width={96} height={96} />}
        <Button variant="secondary" onClick={() => void pickMedia(false).then(ids => setCatForm(c => ({ ...c, image_id: ids[0] ?? null }))).catch(() => pushToast("انتخاب تصویر ممکن نشد", "danger"))}>انتخاب یا بارگذاری تصویر دسته</Button>
        {catForm.image_id && <Button variant="ghost" onClick={() => setCatForm(c => ({ ...c, image_id: null }))}>حذف تصویر دسته</Button>}
      </div>
      <Input
        label={locale === "fa" ? "نام فارسی" : "Name FA"}
        value={catForm.name_fa}
        onChange={(e) => setCatForm((c) => ({ ...c, name_fa: e.target.value }))}
      />
      <Input label={locale === "fa" ? "توضیح فارسی دسته" : "Category description FA"} value={catForm.description_fa} onChange={e => setCatForm(c => ({ ...c, description_fa: e.target.value }))} />
      <Input type="number" label={locale === "fa" ? "ترتیب نمایش دسته" : "Category sort order"} value={catForm.sort_order} onChange={e => setCatForm(c => ({ ...c, sort_order: Number(e.target.value) }))} />
      <label className="c24-field">
        <span className="c24-field__label">{locale === "fa" ? "والد" : "Parent"}</span>
        <select
          className="c24-input"
          value={catForm.parent_id}
          onChange={(e) => setCatForm((c) => ({ ...c, parent_id: e.target.value }))}
        >
          <option value="">{locale === "fa" ? "بدون والد" : "None"}</option>
          {categories
            .filter((c) => c.id !== catForm.id)
            .map((c) => (
              <option key={c.id} value={c.id}>
                {locale === "en" ? c.name_en || c.name_fa : c.name_fa}
              </option>
            ))}
        </select>
      </label>
      <label className="c24-field">
        <span className="c24-field__label">{locale === "fa" ? "فعال" : "Active"}</span>
        <input
          type="checkbox"
          checked={catForm.active}
          onChange={(e) => setCatForm((c) => ({ ...c, active: e.target.checked }))}
        />
      </label>
      <div className="c24-row">
        <Button loading={busy} onClick={() => void saveCategory()}>
          {catForm.id
            ? locale === "fa"
              ? "به‌روزرسانی دسته"
              : "Update category"
            : locale === "fa"
              ? "ایجاد دسته"
              : "Create category"}
        </Button>
        {catForm.id ? (
          <Button
            variant="ghost"
            onClick={() => setCatForm({ id: null, name_fa: "", name_en: "", parent_id: "", active: true, image_id: null, description_fa: "", description_en: "", sort_order: 0 })}
          >
            {t("cancel")}
          </Button>
        ) : null}
      </div>
      </div><ul className="c24-cart-list">
        {categories.map((c) => (
          <li key={c.id} className="c24-cart-row">
            <div className="c24-row"><img src={categoryImage(c)} alt="" width={64} height={64} style={{ objectFit: "contain" }} />
              {locale === "en" ? c.name_en || c.name_fa : c.name_fa}
              {!c.active || !c.path_active ? (
                <span className="c24-muted"> ({locale === "fa" ? "غیرفعال" : "inactive"})</span>
              ) : null}
            </div>
            <div className="c24-row">
              <Button
                variant="ghost"
                onClick={() =>
                  setCatForm({
                    id: c.id,
                    name_fa: c.name_fa,
                    name_en: c.name_en ?? "",
                    parent_id: c.parent_id ? String(c.parent_id) : "",
                    active: c.active,
                    image_id: c.image_id,
                    description_fa: c.description_fa || "", description_en: c.description_en || "", sort_order: c.sort_order,
                  })
                }
              >
                {locale === "fa" ? "ویرایش" : "Edit"}
              </Button>
              <Button variant="danger" onClick={() => void deleteCategory(c.id)}>
                {locale === "fa" ? "حذف" : "Delete"}
              </Button>
            </div>
          </li>
        ))}
      </ul>
    </section>
  );
}
