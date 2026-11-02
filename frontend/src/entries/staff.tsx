import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { AppProviders } from "@/app/AppProviders";
import { StaffApp } from "@/staff/StaffApp";
import "@/styles/base.css";
import "@/styles/panels.css";

const rootElement = document.getElementById("cafe24-root");

if (!rootElement) {
  throw new Error("cafe24-root element is missing");
}

createRoot(rootElement).render(
  <StrictMode>
    <AppProviders>
      <StaffApp />
    </AppProviders>
  </StrictMode>,
);
