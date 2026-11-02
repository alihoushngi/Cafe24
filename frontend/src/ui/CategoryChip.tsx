import type { ButtonHTMLAttributes } from "react";
import { cn } from "@/lib/cn";

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
  selected?: boolean;
};

export function CategoryChip({ selected = false, className, type = "button", ...rest }: Props) {
  return (
    <button
      type={type}
      className={cn("c24-chip", className)}
      aria-pressed={selected}
      {...rest}
    />
  );
}
