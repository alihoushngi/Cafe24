import type { TextareaHTMLAttributes } from "react";
import { cn } from "@/lib/cn";

type Props = TextareaHTMLAttributes<HTMLTextAreaElement> & {
  label: string;
  hint?: string;
  error?: string;
};

export function Textarea({ id, label, hint, error, className, ...rest }: Props) {
  const inputId = id ?? rest.name ?? "c24-textarea";
  const errorId = `${inputId}-error`;
  const hintId = `${inputId}-hint`;

  return (
    <div className="c24-field">
      <label className="c24-field__label" htmlFor={inputId}>
        {label}
      </label>
      <textarea
        id={inputId}
        className={cn("c24-textarea", className)}
        aria-invalid={error ? true : undefined}
        aria-describedby={[hint ? hintId : null, error ? errorId : null].filter(Boolean).join(" ") || undefined}
        {...rest}
      />
      {hint && !error ? (
        <p id={hintId} className="c24-field__hint c24-muted">
          {hint}
        </p>
      ) : null}
      {error ? (
        <p id={errorId} className="c24-field__error" role="alert">
          {error}
        </p>
      ) : null}
    </div>
  );
}
