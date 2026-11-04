import type { ReactNode } from "react";
import type { PublicProduct } from "@/types/catalog";
import { formatPriceToman } from "@/locale/format";
import { MenuIcon } from "./MenuIcons";

export function ProductCard({ product, onDetails, children }: { product: PublicProduct; onDetails?: () => void; children: ReactNode }) {
  return <article className="c24-product-card" data-tone={product.id % 6}>
    <button className="c24-product-card__media" aria-label={`جزئیات ${product.name_fa}`} onClick={onDetails} disabled={!onDetails}>
      {product.image ? <img src={product.image.url} alt={product.name_fa} loading="lazy" /> : <span className="c24-food-placeholder"><MenuIcon name="coffee" /></span>}
    </button>
    <div className="c24-product-card__body"><h3>{onDetails ? <button onClick={onDetails}>{product.name_fa}</button> : product.name_fa}</h3><strong className="c24-card-price">{formatPriceToman("fa", product.price_toman)}</strong><div className="c24-card-foot">{children}</div></div>
  </article>;
}
