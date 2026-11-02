import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import { AppProviders } from "@/app/AppProviders";
import { EntryShell } from "@/app/EntryShell";
import "@/styles/admin.css";

const rootElement = document.getElementById("cafe24-admin-root");

if (!rootElement) {
  throw new Error("cafe24-admin-root element is missing");
}

createRoot(rootElement).render(
  <StrictMode>
    <AppProviders>
      <EntryShell entry="admin" />
    </AppProviders>
  </StrictMode>,
);
