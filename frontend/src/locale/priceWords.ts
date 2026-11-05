/** Matches Cafe24\\Support\\Money::MAX_ORDER_TOTAL. */
export const MAX_PRICE_TOMAN = 100_000_000;

/** Normalize Persian/Arabic digits to ASCII; leave other characters. */
export function normalizeDigits(input: string): string {
  return input
    .replace(/[۰-۹]/g, (c) => String("۰۱۲۳۴۵۶۷۸۹".indexOf(c)))
    .replace(/[٠-٩]/g, (c) => String("٠١٢٣٤٥٦٧٨٩".indexOf(c)));
}

const ONES = ["", "یک", "دو", "سه", "چهار", "پنج", "شش", "هفت", "هشت", "نه"];
const TEENS = ["ده", "یازده", "دوازده", "سیزده", "چهارده", "پانزده", "شانزده", "هفده", "هجده", "نوزده"];
const TENS = ["", "", "بیست", "سی", "چهل", "پنجاه", "شصت", "هفتاد", "هشتاد", "نود"];
const HUNDREDS = ["", "صد", "دویست", "سیصد", "چهارصد", "پانصد", "ششصد", "هفتصد", "هشتصد", "نهصد"];
const SCALES = ["", "هزار", "میلیون", "میلیارد", "تریلیون"];

function underThousand(n: number): string {
  if (n <= 0) return "";
  if (n < 10) return ONES[n] ?? "";
  if (n < 20) return TEENS[n - 10] ?? "";
  if (n < 100) {
    const ten = Math.floor(n / 10);
    const one = n % 10;
    return one === 0 ? (TENS[ten] ?? "") : `${TENS[ten]} و ${ONES[one]}`;
  }
  const hundred = Math.floor(n / 100);
  const rest = n % 100;
  const head = HUNDREDS[hundred] ?? "";
  return rest === 0 ? head : `${head} و ${underThousand(rest)}`;
}

/** Integer toman amount in Persian words. Rejects non-safe integers. */
export function tomanInWords(amount: number): string | null {
  if (!Number.isSafeInteger(amount) || amount < 0) return null;
  if (amount === 0) return "صفر تومان";
  const parts: string[] = [];
  let remaining = amount;
  let scale = 0;
  while (remaining > 0 && scale < SCALES.length) {
    const chunk = remaining % 1000;
    if (chunk > 0) {
      const words = underThousand(chunk);
      const scaleWord = SCALES[scale];
      parts.unshift(scaleWord ? `${words} ${scaleWord}` : words);
    }
    remaining = Math.floor(remaining / 1000);
    scale += 1;
  }
  if (remaining > 0) return null;
  return `${parts.join(" و ")} تومان`;
}

export type PriceParseResult =
  | { status: "empty" }
  | { status: "invalid" }
  | { status: "range" }
  | { status: "ok"; value: number };

/** Parse price field text without inventing a value for malformed input. */
export function parsePriceInput(raw: string): PriceParseResult {
  const trimmed = normalizeDigits(raw).trim();
  if (trimmed === "") return { status: "empty" };
  if (!/^\d+$/.test(trimmed)) return { status: "invalid" };
  // Server Money::parse_toman rejects digit strings longer than 9 and values above MAX.
  if (trimmed.length > 9) return { status: "range" };
  try {
    const value = Number(trimmed);
    if (!Number.isSafeInteger(value) || value < 0 || value > MAX_PRICE_TOMAN) return { status: "range" };
    return { status: "ok", value };
  } catch {
    return { status: "invalid" };
  }
}

export function formatGroupedToman(value: number): string {
  return `${new Intl.NumberFormat("fa-IR").format(value)} تومان`;
}

/** Live helper lines under the price input. */
export function priceHelperText(raw: string): string {
  const parsed = parsePriceInput(raw);
  if (parsed.status === "empty") return "مبلغ را به تومان وارد کنید";
  if (parsed.status === "invalid") return "فقط رقم معتبر وارد کنید";
  if (parsed.status === "range") return "مبلغ خارج از محدوده مجاز است";
  const words = tomanInWords(parsed.value);
  if (!words) return "مبلغ خارج از محدوده مجاز است";
  return `${formatGroupedToman(parsed.value)}\n${words}`;
}
