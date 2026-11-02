/// <reference types="vite/client" />

interface Cafe24Bootstrap {
  restUrl: string;
  nonce: string;
  locale: "fa" | "en";
  theme: "light" | "dark" | "system";
  brandNameFa: string;
  brandNameEn: string;
  entry: "menu" | "staff" | "admin" | "ui-lab";
  logoutUrl?: string;
  themeUrl?: string;
  manifestUrl?: string;
  homeUrl?: string;
  staffUrl?: string;
  swUrl?: string;
  swScope?: string;
  pluginActive?: boolean;
}

interface Window {
  cafe24Bootstrap?: Cafe24Bootstrap;
}
