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
import { cn } from "@/lib/cn";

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

export function ToastProvider({ children }: Props) {
  const [items, setItems] = useState<ToastItem[]>([]);
  const viewportRef = useRef<PopoverElement | null>(null);

  const pushToast = useCallback((message: string, tone: ToastTone = "neutral") => {
    const id = Date.now() + Math.floor(Math.random() * 1000);
    setItems((current) => [...current, { id, message, tone }]);
    window.setTimeout(() => {
      setItems((current) => current.filter((item) => item.id !== id));
    }, tone === "call" ? 10000 : 3200);
  }, []);

  useEffect(() => {
    const node = viewportRef.current;
    if (!node || typeof node.showPopover !== "function") return;
    try {
      if (items.length > 0) node.showPopover();
      else if (typeof node.hidePopover === "function") node.hidePopover();
    } catch {
      // Popover may already match the desired state.
    }
  }, [items]);

  const value = useMemo(() => ({ pushToast }), [pushToast]);

  return (
    <ToastContext.Provider value={value}>
      {children}
      <div
        ref={viewportRef}
        className="c24-toast-viewport"
        aria-live="polite"
        aria-relevant="additions"
        // Native popover participates in the top layer above <dialog showModal()>.
        {...{ popover: "manual" }}
      >
        {items.map((item) => (
          <div key={item.id} className={cn("c24-toast", `c24-toast--${item.tone}`)}>
            {item.message}
          </div>
        ))}
      </div>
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
