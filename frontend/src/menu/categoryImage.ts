import type { PublicCategory } from "@/types/catalog";

// Real supplied menu photographs; an uploaded category image takes precedence.
// ponytail: defaults cover nine current categories; assign image_id for new categories.
const defaults: Record<string, string> = {
  "نوشیدنی بر پایه قهوه": new URL("./category-images/coffee.webp", import.meta.url).href,
  "چای و دمنوش": new URL("./category-images/tea.webp", import.meta.url).href,
  "شیک": new URL("./category-images/shake.webp", import.meta.url).href,
  "کیک": new URL("./category-images/cake.webp", import.meta.url).href,
  "ماکتیل": new URL("./category-images/mocktail.webp", import.meta.url).href,
  "پیش غذا": new URL("./category-images/starter.webp", import.meta.url).href,
  "پاستا": new URL("./category-images/pasta.webp", import.meta.url).href,
  "پنینی": new URL("./category-images/panini.webp", import.meta.url).href,
  "نوشیدنی": new URL("./category-images/drink.webp", import.meta.url).href,
};

export function categoryImage(category?: PublicCategory): string {
  return category?.image?.url || defaults[category?.name_fa ?? ""] || defaults["نوشیدنی بر پایه قهوه"]!;
}
