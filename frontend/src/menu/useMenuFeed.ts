import { useCallback, useEffect, useRef, useState } from "react";
import { fetchCategories, fetchProducts } from "@/api/client";
import type { PublicCategory } from "@/types/catalog";
import { menuCategories, nextMenuPage, type MenuGroup } from "./menuFeed";

export function useMenuFeed(category: number | null, search: string, refresh: number) {
  const [categories, setCategories] = useState<PublicCategory[]>([]);
  const [groups, setGroups] = useState<MenuGroup[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState(false);
  const [hasMore, setHasMore] = useState(true);
  const loader = useRef<() => Promise<void>>();
  const feedKey = useRef<string | null>(null);
  const loadMore = useCallback(() => { void loader.current?.(); }, []);

  useEffect(() => {
    let active = true;
    let busy = false;
    let list: PublicCategory[] | null = null;
    let cursor = { category: 0, page: 1 };
    let initial = true;
    const nextKey = `${category}|${search}`;
    const soft = feedKey.current !== null && nextKey === feedKey.current;
    feedKey.current = nextKey;
    if (!soft) {
      setGroups([]);
      setLoading(true);
    }
    setLoadingMore(false);
    setError(false);
    setHasMore(true);
    const load = async () => {
      if (busy || !active || (list && cursor.category >= list.length)) return;
      busy = true;
      if (initial) {
        if (!soft) setLoading(true);
      } else {
        setLoadingMore(true);
      }
      setError(false);
      try {
        if (!list) {
          const response = await fetchCategories();
          if (!active) return;
          setCategories(response.data);
          list = menuCategories(response.data, category);
        }
        const result = await nextMenuPage(list, cursor, search, fetchProducts);
        if (!active) return;
        cursor = result.next;
        const group = result.group;
        if (group) setGroups(previous => {
          if (initial && soft) return [group];
          const existing = previous.find(g => g.category.id === group.category.id);
          if (!existing) return [...previous, group];
          const ids = new Set(existing.products.map(p => p.id));
          return previous.map(g => g === existing ? { ...g, products: [...g.products, ...group.products.filter(p => !ids.has(p.id))] } : g);
        });
        setHasMore(cursor.category < list.length);
        initial = false;
      } catch { if (active) setError(true); }
      finally { busy = false; if (active) { setLoading(false); setLoadingMore(false); } }
    };
    loader.current = load;
    void load();
    return () => { active = false; loader.current = undefined; };
  }, [category, search, refresh]);

  return { categories, groups, loading, loadingMore, error, hasMore, loadMore };
}
