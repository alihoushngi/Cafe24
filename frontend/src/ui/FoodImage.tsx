import { useState } from "react";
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
export function FoodImage(props: Props) {
  return <FoodImageContent key={props.src ?? ""} {...props} />;
}

function FoodImageContent({ src, name, className = "", width, height }: Props) {
  const [phase, setPhase] = useState<Phase>(() => (src ? "loading" : "empty"));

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
      ) : null}
      {src ? (
        <img
          className={cn("c24-food-image__img", showImg ? "is-ready" : "is-pending")}
          src={src}
          alt={showImg ? name : ""}
          loading="lazy"
          decoding="async"
          width={width}
          height={height}
          aria-hidden={!showImg || undefined}
          onLoad={() => setPhase("ready")}
          onError={() => setPhase("error")}
        />
      ) : null}
    </span>
  );
}
