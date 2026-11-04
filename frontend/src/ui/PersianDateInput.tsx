import { useEffect, useState } from "react";
import { Input } from "./Input";
import { persianToTehranInput, tehranInputToPersian } from "@/locale/persianDate";

export function PersianDateInput({ label, value, onChange }: { label: string; value: string; onChange: (value: string) => void }) {
  const [draft, setDraft] = useState(() => tehranInputToPersian(value));
  useEffect(() => setDraft(tehranInputToPersian(value)), [value]);
  return <Input label={label} value={draft} dir="ltr" placeholder="۱۴۰۵/۰۸/۱۳ ۱۲:۳۰" onChange={e => {
    const next = e.target.value;
    setDraft(next);
    e.target.setCustomValidity(next && !persianToTehranInput(next) ? "تاریخ شمسی معتبر وارد کنید؛ نمونه: ۱۴۰۵/۰۸/۱۳ ۱۲:۳۰" : "");
  }} onBlur={e => {
    const next = persianToTehranInput(draft);
    if (!draft || next) onChange(next);
    else e.target.reportValidity();
  }} />;
}
