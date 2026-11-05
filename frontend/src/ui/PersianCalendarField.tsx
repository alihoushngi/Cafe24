import { useId, useMemo, useRef, useState, type KeyboardEvent } from "react";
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

function dayKey(day: PersianYmd): string {
  return `${day.year}-${day.month}-${day.day}`;
}

export function PersianCalendarField({ label, value, onChange, timeLabel }: Props) {
  const { date, time } = splitTehranInput(value);
  const selected = date ? gregorianDateToPersian(date) : null;
  const [open, setOpen] = useState(false);
  const [cursor, setCursor] = useState<PersianYmd>(() => selected ?? gregorianDateToPersian(new Date().toISOString().slice(0, 10)) ?? { year: 1404, month: 1, day: 1 });
  const [focusDay, setFocusDay] = useState(1);
  const titleId = useId();
  const gridRef = useRef<HTMLDivElement>(null);

  const weeks = useMemo(() => {
    const days = daysInPersianMonth(cursor.year, cursor.month);
    const start = persianMonthStartWeekday(cursor.year, cursor.month);
    const cells: Array<PersianYmd | null> = [];
    for (let i = 0; i < start; i += 1) cells.push(null);
    for (let day = 1; day <= days; day += 1) cells.push({ year: cursor.year, month: cursor.month, day });
    while (cells.length % 7 !== 0) cells.push(null);
    const rows: Array<Array<PersianYmd | null>> = [];
    for (let i = 0; i < cells.length; i += 7) rows.push(cells.slice(i, i + 7));
    return rows;
  }, [cursor.year, cursor.month]);

  const maxDay = daysInPersianMonth(cursor.year, cursor.month);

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

  function moveFocus(nextDay: number) {
    const clamped = Math.max(1, Math.min(maxDay, nextDay));
    setFocusDay(clamped);
    queueMicrotask(() => {
      const button = gridRef.current?.querySelector<HTMLElement>(`[data-day="${clamped}"]`);
      button?.focus();
    });
  }

  function onGridKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    // RTL grid: ArrowLeft advances the day, ArrowRight retreats.
    if (event.key === "ArrowLeft") {
      event.preventDefault();
      moveFocus(focusDay + 1);
    } else if (event.key === "ArrowRight") {
      event.preventDefault();
      moveFocus(focusDay - 1);
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      moveFocus(focusDay - 7);
    } else if (event.key === "ArrowDown") {
      event.preventDefault();
      moveFocus(focusDay + 7);
    } else if (event.key === "Home") {
      event.preventDefault();
      moveFocus(focusDay - ((focusDay - 1) % 7));
    } else if (event.key === "End") {
      event.preventDefault();
      moveFocus(Math.min(maxDay, focusDay + (6 - ((focusDay - 1) % 7))));
    } else if (event.key === "PageUp") {
      event.preventDefault();
      const prev = shiftPersianMonth(cursor.year, cursor.month, -1);
      setCursor(prev);
      setFocusDay(1);
    } else if (event.key === "PageDown") {
      event.preventDefault();
      const next = shiftPersianMonth(cursor.year, cursor.month, 1);
      setCursor(next);
      setFocusDay(1);
    } else if (event.key === "Enter" || event.key === " ") {
      event.preventDefault();
      selectDay({ year: cursor.year, month: cursor.month, day: focusDay });
    }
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
            if (selected) {
              setCursor(selected);
              setFocusDay(selected.day);
            }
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
          <div
            ref={gridRef}
            className="c24-persian-cal__grid"
            role="grid"
            aria-label={persianMonthLabel(cursor.year, cursor.month)}
            onKeyDown={onGridKeyDown}
          >
            <div role="row" className="c24-persian-cal__weekdays">
              {WEEKDAYS.map((w) => (
                <span key={w} role="columnheader" className="c24-persian-cal__dow">{w}</span>
              ))}
            </div>
            {weeks.map((week, weekIndex) => (
              <div key={`w-${weekIndex}`} role="row" className="c24-persian-cal__week">
                {week.map((cell, cellIndex) => {
                  if (!cell) {
                    return <span key={`e-${weekIndex}-${cellIndex}`} role="gridcell" className="c24-persian-cal__empty" aria-hidden="true" />;
                  }
                  const isSelected = selected && dayKey(selected) === dayKey(cell);
                  const tabIndex = cell.day === focusDay ? 0 : -1;
                  return (
                    <button
                      key={dayKey(cell)}
                      type="button"
                      role="gridcell"
                      data-day={cell.day}
                      tabIndex={tabIndex}
                      className={`c24-persian-cal__day${isSelected ? " is-selected" : ""}`}
                      aria-selected={isSelected || undefined}
                      onFocus={() => setFocusDay(cell.day)}
                      onClick={() => selectDay(cell)}
                    >
                      {new Intl.NumberFormat("fa-IR").format(cell.day)}
                    </button>
                  );
                })}
              </div>
            ))}
          </div>
        </div>
      </Dialog>
    </div>
  );
}
