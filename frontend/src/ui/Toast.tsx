import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ReactNode,
} from "react";
import { createPortal } from "react-dom";
import { cn } from "@/lib/cn";
import { onDialogLayerChange } from "./Dialog";

type ToastTone = "neutral" | "success" | "danger" | "call";

type ToastItem = {
  id: number;
  message: string;
  tone: ToastTone;
};

type ToastContextValue = {
  pushToast: (message: string, tone?: ToastTone) => void;
};

const ToastContext = createContext<ToastContextValue | null>(null);

type Props = {
  children: ReactNode;
};

type PopoverElement = HTMLDivElement & {
  showPopover?: () => void;
  hidePopover?: () => void;
};

function topmostOpenDialog(): HTMLElement | null {
  const open = [...document.querySelectorAll("dialog[open]")];
  const top = open.at(-1);
  return top instanceof HTMLElement ? top : null;
}

function syncRootPopover(node: PopoverElement | null, visible: boolean): void {
  if (!node || typeof node.showPopover !== "function") return;
  try {
    const open = typeof node.matches === "function" && node.matches(":popover-open");
    if (!visible) {
      if (open) node.hidePopover?.();
      return;
    }
    if (!open) node.showPopover();
  } catch {
    // Popover may already match the desired state.
  }
}

export function ToastProvider({ children }: Props) {
  const [items, setItems] = useState<ToastItem[]>([]);
  const [dialogHost, setDialogHost] = useState<HTMLElement | null>(null);
  const viewportRef = useRef<PopoverElement | null>(null);

  const pushToast = useCallback((message: string, tone: ToastTone = "neutral") => {
    const id = Date.now() + Math.floor(Math.random() * 1000);
    setItems((current) => [...current, { id, message, tone }]);
    window.setTimeout(() => {
      setItems((current) => current.filter((item) => item.id !== id));
    }, tone === "call" ? 10000 : 3200);
  }, []);

  useEffect(() => {
    const syncHost = () => setDialogHost(topmostOpenDialog());
    syncHost();
    return onDialogLayerChange(syncHost);
  }, []);

  useEffect(() => {
    const onBridge = (event: Event) => {
      const detail = (event as CustomEvent<{ message?: string; tone?: ToastTone }>).detail;
      if (detail?.message) pushToast(detail.message, detail.tone ?? "neutral");
    };
    window.addEventListener("cafe24:toast", onBridge);
    return () => window.removeEventListener("cafe24:toast", onBridge);
  }, [pushToast]);

  useEffect(() => {
    // Root popover only; dialog-hosted toasts inherit the modal top layer.
    if (dialogHost) return;
    syncRootPopover(viewportRef.current, items.length > 0);
  }, [items, dialogHost]);

  const value = useMemo(() => ({ pushToast }), [pushToast]);

  const viewport = (
    <div
      ref={viewportRef}
      className="c24-toast-viewport"
      aria-live="polite"
      aria-relevant="additions"
      data-toast-host={dialogHost ? "dialog" : "root"}
      {...(dialogHost ? {} : { popover: "manual" as const })}
    >
      {items.map((item) => (
        <div key={item.id} className={cn("c24-toast", `c24-toast--${item.tone}`)}>
          {item.message}
        </div>
      ))}
    </div>
  );

  return (
    <ToastContext.Provider value={value}>
      {children}
      {dialogHost ? createPortal(viewport, dialogHost) : viewport}
    </ToastContext.Provider>
  );
}

export function useToast(): ToastContextValue {
  const ctx = useContext(ToastContext);
  if (!ctx) {
    throw new Error("useToast must be used within ToastProvider");
  }
  return ctx;
}
