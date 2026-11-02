import { useId, useRef, type InputHTMLAttributes } from "react";
import { IconClose, IconSearch } from "./icons";
import { IconButton } from "./IconButton";

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, "type"> & {
  label: string;
  clearLabel: string;
  onClear?: () => void;
};

export function Search({
  id,
  label,
  clearLabel,
  value,
  onClear,
  ...rest
}: Props) {
  const generatedId = useId();
  const inputId = id ?? generatedId;
  const inputRef = useRef<HTMLInputElement>(null);
  const hasValue = String(value ?? "").length > 0;

  return (
    <div className="c24-field">
      <label className="c24-field__label" htmlFor={inputId}>
        {label}
      </label>
      <div className="c24-search">
        <IconSearch className="c24-search__icon" />
        <input
          ref={inputRef}
          id={inputId}
          className="c24-search__input"
          type="search"
          value={value}
          {...rest}
        />
        {hasValue && onClear ? (
          <IconButton label={clearLabel} onClick={() => {
            onClear();
            inputRef.current?.focus();
          }}>
            <IconClose />
          </IconButton>
        ) : null}
      </div>
    </div>
  );
}
