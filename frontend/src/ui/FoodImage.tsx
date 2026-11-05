import { useEffect, useState } from "react";
import { cn } from "@/lib/cn";
import { MenuIcon } from "@/menu/MenuIcons";

type Props = {
  src?: string | null | undefined;
  name: string;
  className?: string;
  width?: number;
  height?: number;
};

type Phase = "empty" | "loading" | "ready" | "error";

/**
 * Stable product/category image with design-system placeholder for
 * missing, loading, and failed URLs. Never shows a broken-image icon.
 */
export function FoodImage({ src, name, className = "", width, height }: Props) {
  const [phase, setPhase] = useState<Phase>(() => (src ? "loading" : "empty"));

  useEffect(() => {
    setPhase(src ? "loading" : "empty");
  }, [src]);

  const showImg = !!src && phase === "ready";

  return (
    <span
      className={cn("c24-food-image", className)}
      style={width || height ? { width, height } : undefined}
    >
      {!showImg ? (
        <span
          className={cn("c24-food-placeholder", phase === "loading" && "is-loading")}
          role="img"
          aria-label={name}
          aria-busy={phase === "loading" || undefined}
        >
          <MenuIcon name="coffee" />
        </span>
      ) : (
        <img
          className="c24-food-image__img is-ready"
          src={src}
          alt={name}
          loading="lazy"
          decoding="async"
          width={width}
          height={height}
          onError={() => setPhase("error")}
        />
      )}
      {src && phase === "loading" ? (
        <img
          className="c24-food-image__img is-pending"
          src={src}
          alt=""
          loading="lazy"
          decoding="async"
          aria-hidden="true"
          onLoad={() => setPhase("ready")}
          onError={() => setPhase("error")}
        />
      ) : null}
    </span>
  );
}
