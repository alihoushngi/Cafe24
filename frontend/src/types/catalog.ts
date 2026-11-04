/** Public/admin catalog DTO contracts (task 04). Empty English → null. */

export type CatalogImage = {
  url: string;
  alt: string;
  width: number;
  height: number;
};

export type PublicCategory = {
  image: CatalogImage | null;
  id: number;
  parent_id: number | null;
  name_fa: string;
  name_en: string | null;
  description_fa: string | null;
  description_en: string | null;
  sort_order: number;
};

export type PublicProduct = {
  id: number;
  name_fa: string;
  name_en: string | null;
  description_fa: string | null;
  description_en: string | null;
  price_toman: number;
  available: boolean;
  quantity_limit?: number;
  /** Active-path category ids only. */
  categories: number[];
  /**
   * Stored primary. May be missing from `categories` when that path is inactive
   * (management data is not silently rewritten).
   */
  primary_category_id: number | null;
  image: CatalogImage | null;
  gallery: CatalogImage[];
  sort_order: number;
};

export type AdminProduct = PublicProduct & {
  quantity_limit_override?: number | null;
  status: 'draft' | 'publish' | 'trash';
  image_id: number | null;
  gallery_ids: number[];
};

export type AdminCategory = PublicCategory & {
  image_id: number | null;
  active: boolean;
  path_active: boolean;
};

export type PaginationMeta = {
  page: number;
  per_page: number;
  total: number;
  total_pages: number;
};
