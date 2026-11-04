export type View = "menu" | "categories" | "cart" | "status" | "orders" | "review";

export function menuRoute(search: string) {
  const q = new URLSearchParams(search);
  return {
    view: (q.has("track") ? "status" : ["categories", "cart", "orders", "review"].includes(q.get("view") || "") ? q.get("view") : "menu") as View,
    product: Number(q.get("product")) || null,
    category: Number(q.get("category")) || null,
    track: q.get("track") || "",
  };
}
