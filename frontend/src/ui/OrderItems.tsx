import "@/styles/panels.css";
import { formatPriceToman } from "@/locale/format";
import { MenuIcon } from "@/menu/MenuIcons";
export type OrderItem = { product_id?: number | null; image_url?: string | null; name_fa: string; quantity: number; unit_price_toman: number; note?: string | null };
export function OrderItems({ items }: { items: OrderItem[] }) {
  return <ul className="c24-cart-list c24-order-product-list">{items.map((item, i) => <li key={i} className="c24-order-product" data-tone={(item.product_id ?? i) % 6}>
    <div className="c24-order-product__photo">{item.image_url ? <img src={item.image_url} alt="" loading="lazy" /> : <MenuIcon name="coffee" />}</div>
    <div><strong>{item.name_fa}</strong><p>{item.quantity.toLocaleString("fa-IR")} عدد · {formatPriceToman("fa", item.unit_price_toman)}</p>{item.note && <p className="c24-muted">{item.note}</p>}<b>{formatPriceToman("fa", item.quantity * item.unit_price_toman)}</b></div>
  </li>)}</ul>;
}
