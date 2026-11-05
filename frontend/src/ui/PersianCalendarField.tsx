import { useId, useMemo, useState } from "react";
import { Button } from "./Button";
import { Dialog } from "./Dialog";
import {
  daysInPersianMonth,
  formatPersianYmdLabel,
  gregorianDateToPersian,
  persianMonthLabel,
  persianMonthStartWeekday,
  persianYmdToGregorian,
  shiftPersianMonth,
  splitTehranInput,
  joinTehranInput,
  type PersianYmd,
} from "@/locale/persianDate";

type Props = {
  label: string;
  value: string;
  onChange: (tehranInput: string) => void;
  timeLabel: string;
};

const WEEKDAYS = ["ش", "ی", "د", "س", "چ", "پ", "ج"];

export function PersianCalendarField({ label, value, onChange, timeLabel }: Props) {
  const { date, time } = splitTehranInput(value);
  const selected = date ? gregorianDateToPersian(date) : null;
  const [open, setOpen] = useState(false);
  const [cursor, setCursor] = useState<PersianYmd>(() => selected ?? gregorianDateToPersian(new Date().toISOString().slice(0, 10)) ?? { year: 1404, month: 1, day: 1 });
  const titleId = useId();

  const cells = useMemo(() => {
    const days = daysInPersianMonth(cursor.year, cursor.month);
    const start = persianMonthStartWeekday(cursor.year, cursor.month);
    const out: Array<PersianYmd | null> = [];
    for (let i = 0; i < start; i += 1) out.push(null);
    for (let day = 1; day <= days; day += 1) out.push({ year: cursor.year, month: cursor.month, day });
    while (out.length % 7 !== 0) out.push(null);
    return out;
  }, [cursor.year, cursor.month]);

  function selectDay(day: PersianYmd) {
    const gregorian = persianYmdToGregorian(day.year, day.month, day.day);
    if (!gregorian) return;
    onChange(joinTehranInput(gregorian, time || "00:00"));
    setOpen(false);
  }

  function onTime(next: string) {
    if (!date) {
      onChange("");
      return;
    }
    onChange(joinTehranInput(date, next || "00:00"));
  }

  return (
    <div className="c24-persian-field">
      <span className="c24-field__label" id={titleId}>{label}</span>
      <div className="c24-row c24-persian-field__controls">
        <Button
          type="button"
          variant="secondary"
          aria-labelledby={titleId}
          aria-haspopup="dialog"
          aria-expanded={open}
          onClick={() => {
            if (selected) setCursor(selected);
            setOpen(true);
          }}
        >
          {selected ? formatPersianYmdLabel(selected) : "انتخاب تاریخ شمسی"}
        </Button>
        <label className="c24-field c24-persian-field__time">
          <span className="c24-field__label">{timeLabel}</span>
          <input
            className="c24-input"
            type="time"
            value={time}
            onChange={(e) => onTime(e.target.value)}
          />
        </label>
      </div>
      <Dialog
        open={open}
        variant="sheet"
        title={label}
        closeLabel="بستن"
        onClose={() => setOpen(false)}
      >
        <div className="c24-persian-cal" role="group" aria-label={label}>
          <div className="c24-row c24-persian-cal__nav">
            <Button type="button" variant="ghost" onClick={() => setCursor((c) => shiftPersianMonth(c.year, c.month, -1))}>ماه قبل</Button>
            <strong aria-live="polite">{persianMonthLabel(cursor.year, cursor.month)}</strong>
            <Button type="button" variant="ghost" onClick={() => setCursor((c) => shiftPersianMonth(c.year, c.month, 1))}>ماه بعد</Button>
          </div>
          <div className="c24-row c24-persian-cal__nav">
            <Button type="button" variant="ghost" onClick={() => setCursor((c) => ({ ...c, year: c.year - 1 }))}>سال قبل</Button>
            <Button type="button" variant="ghost" onClick={() => setCursor((c) => ({ ...c, year: c.year + 1 }))}>سال بعد</Button>
          </div>
          <div className="c24-persian-cal__grid" role="grid" aria-label={persianMonthLabel(cursor.year, cursor.month)}>
            {WEEKDAYS.map((w) => (
              <span key={w} className="c24-persian-cal__dow" aria-hidden="true">{w}</span>
            ))}
            {cells.map((cell, index) => {
              if (!cell) return <span key={`e-${index}`} className="c24-persian-cal__empty" />;
              const isSelected = selected && selected.year === cell.year && selected.month === cell.month && selected.day === cell.day;
              return (
                <button
                  key={`${cell.year}-${cell.month}-${cell.day}`}
                  type="button"
                  className={`c24-persian-cal__day${isSelected ? " is-selected" : ""}`}
                  aria-pressed={isSelected || undefined}
                  onClick={() => selectDay(cell)}
                >
                  {new Intl.NumberFormat("fa-IR").format(cell.day)}
                </button>
              );
            })}
          </div>
        </div>
      </Dialog>
    </div>
  );
}
