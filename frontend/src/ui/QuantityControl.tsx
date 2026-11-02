import { IconMinus, IconPlus } from "./icons";
import { IconButton } from "./IconButton";

type Props = {
  value: number;
  min?: number;
  max?: number;
  onChange: (value: number) => void;
  decreaseLabel: string;
  increaseLabel: string;
  label: string;
};

export function QuantityControl({
  value,
  min = 1,
  max = 99,
  onChange,
  decreaseLabel,
  increaseLabel,
  label,
}: Props) {
  const clampedMin = Math.min(min, max);
  const clampedMax = Math.max(min, max);

  return (
    <div className="c24-qty" role="group" aria-label={label}>
      <IconButton
        label={decreaseLabel}
        disabled={value <= clampedMin}
        onClick={() => onChange(Math.max(clampedMin, value - 1))}
      >
        <IconMinus />
      </IconButton>
      <span className="c24-qty__value" aria-live="polite">
        {value}
      </span>
      <IconButton
        label={increaseLabel}
        disabled={value >= clampedMax}
        onClick={() => onChange(Math.min(clampedMax, value + 1))}
      >
        <IconPlus />
      </IconButton>
    </div>
  );
}
