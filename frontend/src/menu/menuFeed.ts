import type { PublicCategory, PublicProduct } from "../types/catalog";

export function menuCategories(categories: PublicCategory[], selected: number | null) {
  const ordered: PublicCategory[] = [];
  const visit = (category: PublicCategory) => {
    if (ordered.some(c => c.id === category.id)) return;
    ordered.push(category);
    categories.filter(c => c.parent_id === category.id).sort(compare).forEach(visit);
  };
  const compare = (a: PublicCategory, b: PublicCategory) => a.sort_order - b.sort_order || a.id - b.id;
  if (selected) { const category = categories.find(c => c.id === selected); if (category) visit(category); }
  else categories.filter(c => !c.parent_id).sort(compare).forEach(visit);
  return ordered;
}

export type MenuGroup = { category: PublicCategory; products: PublicProduct[] };
export type MenuCursor = { category: number; page: number };

// A category must finish before the next begins, including categories larger than one API page.
export async function nextMenuPage(
  categories: PublicCategory[], cursor: MenuCursor, search: string,
  fetchPage: (params: URLSearchParams) => Promise<{ data: PublicProduct[]; meta?: { total_pages: number } }>,
) {
  let next = { ...cursor };
  while (next.category < categories.length) {
    const category = categories[next.category]!;
    const params = new URLSearchParams({ category_id: String(category.id), page: String(next.page), per_page: "20" });
    if (search) params.set("search", search);
    const response = await fetchPage(params);
    const products = response.data.filter(p => {
      const owner = categories.find(c => c.id === p.primary_category_id && p.categories.includes(c.id))
        || categories.find(c => p.categories.includes(c.id));
      return owner?.id === category.id;
    });
    next = next.page < (response.meta?.total_pages || 1)
      ? { category: next.category, page: next.page + 1 }
      : { category: next.category + 1, page: 1 };
    if (products.length) return { group: { category, products }, next };
  }
  return { group: null, next };
}
