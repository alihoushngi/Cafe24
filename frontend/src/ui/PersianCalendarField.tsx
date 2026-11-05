import { useId, useLayoutEffect, useMemo, useRef, useState, type KeyboardEvent } from "react";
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

function clampDay(day: number, year: number, month: number): number {
  return Math.max(1, Math.min(daysInPersianMonth(year, month), day));
}

/** First day of the week row that contains `day` (Saturday-first grid). */
function homeDayOfWeek(day: number, startWeekday: number): number {
  const index = startWeekday + day - 1;
  const weekStartIndex = index - (index % 7);
  if (weekStartIndex < startWeekday) return 1;
  return weekStartIndex - startWeekday + 1;
}

/** Last day of the week row that contains `day` (Saturday-first grid). */
function endDayOfWeek(day: number, startWeekday: number, maxDay: number): number {
  const index = startWeekday + day - 1;
  const weekEndIndex = index - (index % 7) + 6;
  const dayAtEnd = weekEndIndex - startWeekday + 1;
  return Math.min(maxDay, dayAtEnd);
}

export function PersianCalendarField({ label, value, onChange, timeLabel }: Props) {
  const { date, time } = splitTehranInput(value);
  const selected = date ? gregorianDateToPersian(date) : null;
  const [open, setOpen] = useState(false);
  const [cursor, setCursor] = useState<PersianYmd>(() => selected ?? gregorianDateToPersian(new Date().toISOString().slice(0, 10)) ?? { year: 1404, month: 1, day: 1 });
  const [focusDay, setFocusDay] = useState(1);
  const titleId = useId();
  const gridRef = useRef<HTMLDivElement>(null);
  const pendingFocusDay = useRef<number | null>(null);

  const startWeekday = persianMonthStartWeekday(cursor.year, cursor.month);
  const maxDay = daysInPersianMonth(cursor.year, cursor.month);
  const rovingDay = clampDay(focusDay, cursor.year, cursor.month);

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

  useLayoutEffect(() => {
    if (focusDay !== rovingDay) setFocusDay(rovingDay);
  }, [focusDay, rovingDay]);

  useLayoutEffect(() => {
    if (pendingFocusDay.current == null) return;
    const day = pendingFocusDay.current;
    pendingFocusDay.current = null;
    const button = gridRef.current?.querySelector<HTMLElement>(`[data-day="${day}"]`);
    button?.focus();
  }, [cursor.year, cursor.month, rovingDay]);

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
    const clamped = clampDay(nextDay, cursor.year, cursor.month);
    pendingFocusDay.current = clamped;
    setFocusDay(clamped);
    // Same-month moves still need focus after state commit.
    queueMicrotask(() => {
      if (pendingFocusDay.current == null) return;
      const day = pendingFocusDay.current;
      pendingFocusDay.current = null;
      gridRef.current?.querySelector<HTMLElement>(`[data-day="${day}"]`)?.focus();
    });
  }

  function goToMonth(next: PersianYmd, restoreFocus: boolean) {
    const clamped = clampDay(focusDay, next.year, next.month);
    if (restoreFocus) pendingFocusDay.current = clamped;
    setCursor(next);
    setFocusDay(clamped);
  }

  function shiftMonth(delta: number, restoreFocus: boolean) {
    goToMonth(shiftPersianMonth(cursor.year, cursor.month, delta), restoreFocus);
  }

  function shiftYear(delta: number, restoreFocus: boolean) {
    goToMonth({ year: cursor.year + delta, month: cursor.month, day: clampDay(focusDay, cursor.year + delta, cursor.month) }, restoreFocus);
  }

  function gridHasFocus(): boolean {
    const active = document.activeElement;
    return !!active && !!gridRef.current?.contains(active);
  }

  function onGridKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    // RTL grid: ArrowLeft advances the day, ArrowRight retreats.
    if (event.key === "ArrowLeft") {
      event.preventDefault();
      moveFocus(rovingDay + 1);
    } else if (event.key === "ArrowRight") {
      event.preventDefault();
      moveFocus(rovingDay - 1);
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      moveFocus(rovingDay - 7);
    } else if (event.key === "ArrowDown") {
      event.preventDefault();
      moveFocus(rovingDay + 7);
    } else if (event.key === "Home") {
      event.preventDefault();
      moveFocus(homeDayOfWeek(rovingDay, startWeekday));
    } else if (event.key === "End") {
      event.preventDefault();
      moveFocus(endDayOfWeek(rovingDay, startWeekday, maxDay));
    } else if (event.key === "PageUp") {
      event.preventDefault();
      shiftMonth(-1, true);
    } else if (event.key === "PageDown") {
      event.preventDefault();
      shiftMonth(1, true);
    } else if (event.key === "Enter" || event.key === " ") {
      event.preventDefault();
      selectDay({ year: cursor.year, month: cursor.month, day: rovingDay });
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
            <Button
              type="button"
              variant="ghost"
              onClick={() => shiftMonth(-1, gridHasFocus())}
            >
              ماه قبل
            </Button>
            <strong aria-live="polite">{persianMonthLabel(cursor.year, cursor.month)}</strong>
            <Button
              type="button"
              variant="ghost"
              onClick={() => shiftMonth(1, gridHasFocus())}
            >
              ماه بعد
            </Button>
          </div>
          <div className="c24-row c24-persian-cal__nav">
            <Button
              type="button"
              variant="ghost"
              onClick={() => shiftYear(-1, gridHasFocus())}
            >
              سال قبل
            </Button>
            <Button
              type="button"
              variant="ghost"
              onClick={() => shiftYear(1, gridHasFocus())}
            >
              سال بعد
            </Button>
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
                  const tabIndex = cell.day === rovingDay ? 0 : -1;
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
