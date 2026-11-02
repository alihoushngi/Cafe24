/// <reference types="vite/client" />

interface Cafe24Bootstrap {
  restUrl: string;
  nonce: string;
  locale: "fa" | "en";
  theme: "light" | "dark" | "system";
  brandNameFa: string;
  brandNameEn: string;
  entry: "menu" | "staff" | "admin" | "ui-lab";
}

interface Window {
  cafe24Bootstrap?: Cafe24Bootstrap;
}
