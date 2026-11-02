import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { AppProviders } from "@/app/AppProviders";
import { ShowcasePage } from "@/pages/ShowcasePage";
import "@/styles/base.css";

const rootElement = document.getElementById("cafe24-root");

if (!rootElement) {
  throw new Error("cafe24-root element is missing");
}

createRoot(rootElement).render(
  <StrictMode>
    <AppProviders>
      <ShowcasePage />
    </AppProviders>
  </StrictMode>,
);
