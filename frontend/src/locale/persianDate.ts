const formatter = new Intl.DateTimeFormat("en-US-u-ca-persian", { timeZone: "UTC", year: "numeric", month: "2-digit", day: "2-digit" });
const monthNameFormatter = new Intl.DateTimeFormat("fa-IR-u-ca-persian", { timeZone: "UTC", month: "long", year: "numeric" });
const weekdayFormatter = new Intl.DateTimeFormat("fa-IR-u-ca-persian", { timeZone: "UTC", weekday: "short" });

function parts(date: Date) {
  const values = formatter.formatToParts(date);
  return ["year", "month", "day"].map((type) => Number(values.find((p) => p.type === type)?.value));
}

export type PersianYmd = { year: number; month: number; day: number };

export function tehranInputToPersian(value: string): string {
  if (!value) return "";
  const date = new Date(`${value.slice(0, 10)}T12:00:00Z`);
  if (!Number.isFinite(date.getTime())) return "";
  const [year, month, day] = parts(date);
  return `${year}/${String(month).padStart(2, "0")}/${String(day).padStart(2, "0")} ${value.slice(11, 16)}`;
}

export function splitTehranInput(value: string): { date: string; time: string } {
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) return { date: "", time: "" };
  return { date: value.slice(0, 10), time: value.slice(11, 16) };
}

export function joinTehranInput(date: string, time: string): string {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || !/^\d{2}:\d{2}$/.test(time)) return "";
  return `${date}T${time}`;
}

export function gregorianDateToPersian(ymd: string): PersianYmd | null {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return null;
  const date = new Date(`${ymd}T12:00:00Z`);
  if (!Number.isFinite(date.getTime())) return null;
  const [year, month, day] = parts(date) as [number, number, number];
  return { year, month, day };
}

export function persianYmdToGregorian(year: number, month: number, day: number): string {
  if (year < 1200 || year > 1600 || month < 1 || month > 12 || day < 1 || day > 31) return "";
  const target = year * 10000 + month * 100 + day;
  let low = Math.floor(Date.UTC(year + 621, 0, 1) / 86400000);
  let high = low + 450;
  while (low <= high) {
    const mid = Math.floor((low + high) / 2);
    const date = new Date(mid * 86400000);
    const [y, m, d] = parts(date) as [number, number, number];
    const actual = y * 10000 + m * 100 + d;
    if (actual === target) return date.toISOString().slice(0, 10);
    if (actual < target) low = mid + 1;
    else high = mid - 1;
  }
  return "";
}

export function persianToTehranInput(value: string): string {
  const normalized = value
    .trim()
    .replace(/[۰-۹]/g, (c) => String("۰۱۲۳۴۵۶۷۸۹".indexOf(c)))
    .replace(/[٠-٩]/g, (c) => String("٠١٢٣٤٥٦٧٨٩".indexOf(c)));
  const match = /^(\d{4})[/-](\d{1,2})[/-](\d{1,2})[ T](\d{1,2}):(\d{2})$/.exec(normalized);
  if (!match) return "";
  const [year, month, day, hour, minute] = match.slice(1).map(Number) as [number, number, number, number, number];
  if (hour > 23 || minute > 59) return "";
  const date = persianYmdToGregorian(year, month, day);
  if (!date) return "";
  return `${date}T${String(hour).padStart(2, "0")}:${String(minute).padStart(2, "0")}`;
}

export function formatPersianYmdLabel(ymd: PersianYmd): string {
  return `${ymd.year}/${String(ymd.month).padStart(2, "0")}/${String(ymd.day).padStart(2, "0")}`;
}

export function persianMonthLabel(year: number, month: number): string {
  const gregorian = persianYmdToGregorian(year, month, 1);
  if (!gregorian) return `${year}/${month}`;
  return monthNameFormatter.format(new Date(`${gregorian}T12:00:00Z`));
}

export function daysInPersianMonth(year: number, month: number): number {
  for (let day = 31; day >= 29; day -= 1) {
    if (persianYmdToGregorian(year, month, day)) return day;
  }
  return 29;
}

/** Saturday-first weekday index 0..6 for the first of the Persian month. */
export function persianMonthStartWeekday(year: number, month: number): number {
  const gregorian = persianYmdToGregorian(year, month, 1);
  if (!gregorian) return 0;
  const utcDay = new Date(`${gregorian}T12:00:00Z`).getUTCDay(); // 0=Sun
  return (utcDay + 1) % 7; // Saturday=0
}

export function shiftPersianMonth(year: number, month: number, delta: number): PersianYmd {
  let y = year;
  let m = month + delta;
  while (m < 1) {
    m += 12;
    y -= 1;
  }
  while (m > 12) {
    m -= 12;
    y += 1;
  }
  return { year: y, month: m, day: 1 };
}

export function weekdayLabelsFa(): string[] {
  // Build labels from a known Saturday-start week in Persian calendar.
  const base = persianYmdToGregorian(1400, 1, 1); // 1400/01/01 was a Friday; use synthetic offsets
  const labels: string[] = [];
  // Use fixed Persian short weekday names for stable RTL calendar headers.
  const fixed = ["ش", "ی", "د", "س", "چ", "پ", "ج"];
  if (base) {
    for (let i = 0; i < 7; i += 1) {
      const d = new Date(`${base}T12:00:00Z`);
      d.setUTCDate(d.getUTCDate() + i);
      labels.push(weekdayFormatter.format(d));
    }
  }
  return labels.length === 7 ? labels : fixed;
}
