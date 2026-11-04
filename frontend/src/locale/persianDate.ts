const formatter = new Intl.DateTimeFormat("en-US-u-ca-persian", { timeZone: "UTC", year: "numeric", month: "2-digit", day: "2-digit" });
function parts(date: Date) {
  const values = formatter.formatToParts(date);
  return ["year", "month", "day"].map(type => Number(values.find(p => p.type === type)?.value));
}
export function tehranInputToPersian(value: string): string {
  if (!value) return "";
  const date = new Date(`${value.slice(0, 10)}T12:00:00Z`);
  if (!Number.isFinite(date.getTime())) return "";
  const [year, month, day] = parts(date);
  return `${year}/${String(month).padStart(2, "0")}/${String(day).padStart(2, "0")} ${value.slice(11, 16)}`;
}
export function persianToTehranInput(value: string): string {
  const normalized = value.trim().replace(/[۰-۹]/g, c => String("۰۱۲۳۴۵۶۷۸۹".indexOf(c))).replace(/[٠-٩]/g, c => String("٠١٢٣٤٥٦٧٨٩".indexOf(c)));
  const match = /^(\d{4})[/-](\d{1,2})[/-](\d{1,2})[ T](\d{1,2}):(\d{2})$/.exec(normalized);
  if (!match) return "";
  const [year, month, day, hour, minute] = match.slice(1).map(Number) as [number, number, number, number, number];
  if (year < 1200 || year > 1600 || month < 1 || month > 12 || day < 1 || day > 31 || hour > 23 || minute > 59) return "";
  const target = year * 10000 + month * 100 + day;
  let low = Math.floor(Date.UTC(year + 621, 0, 1) / 86400000);
  let high = low + 450;
  while (low <= high) {
    const mid = Math.floor((low + high) / 2);
    const date = new Date(mid * 86400000);
    const [y, m, d] = parts(date) as [number, number, number];
    const actual = y * 10000 + m * 100 + d;
    if (actual === target) return `${date.toISOString().slice(0, 10)}T${String(hour).padStart(2, "0")}:${String(minute).padStart(2, "0")}`;
    if (actual < target) low = mid + 1; else high = mid - 1;
  }
  return "";
}
