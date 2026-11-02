import type { ReactNode } from "react";
import { cn } from "@/lib/cn";

type Tone = "neutral" | "success" | "danger";

type Props = {
  children: ReactNode;
  tone?: Tone;
};

export function Badge({ children, tone = "neutral" }: Props) {
  return <span className={cn("c24-badge", `c24-badge--${tone}`)}>{children}</span>;
}
