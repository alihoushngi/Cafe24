import type { HTMLAttributes, ReactNode } from "react";
import { cn } from "@/lib/cn";

type Props = HTMLAttributes<HTMLElement> & {
  children: ReactNode;
  as?: "article" | "section" | "div";
  interactive?: boolean;
};

export function Card({
  as: Tag = "section",
  interactive = false,
  className,
  children,
  ...rest
}: Props) {
  return (
    <Tag className={cn("c24-card", interactive && "c24-card--interactive", className)} {...rest}>
      {children}
    </Tag>
  );
}
