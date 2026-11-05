import {
  useEffect,
  useId,
  useRef,
  type ReactNode,
  type RefObject,
} from "react";
import { cn } from "@/lib/cn";
import { IconClose } from "./icons";
import { IconButton } from "./IconButton";

// Native dialog supplies modality/inert background; keep scroll locks safe for stacked dialogs.
const openDialogs = new Set<HTMLDialogElement>();
const layerListeners = new Set<() => void>();
let previousOverflow = "";

/** Notify overlays (e.g. toast popovers) when the dialog top-layer set changes. */
export function onDialogLayerChange(listener: () => void): () => void {
  layerListeners.add(listener);
  return () => {
    layerListeners.delete(listener);
  };
}

function notifyDialogLayerChange(): void {
  layerListeners.forEach((listener) => {
    try {
      listener();
    } catch {
      // Listener failures must not break dialog open/close.
    }
  });
}

type Props = {
  open: boolean;
  title: string;
  closeLabel: string;
  onClose: () => void;
  children: ReactNode;
  variant?: "dialog" | "sheet";
  actions?: ReactNode;
  returnFocusRef?: RefObject<HTMLElement | null> | undefined;
};

export function Dialog({
  open,
  title,
  closeLabel,
  onClose,
  children,
  variant = "dialog",
  actions,
  returnFocusRef,
}: Props) {
  const dialogRef = useRef<HTMLDialogElement>(null);
  const titleId = useId();

  useEffect(() => {
    const node = dialogRef.current;
    if (!node || !open) return;
    const trigger = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    const focusTarget = returnFocusRef?.current ?? trigger;
    if (!node.open) node.showModal();
    if (openDialogs.size === 0) previousOverflow = document.documentElement.style.overflow;
    openDialogs.add(node);
    document.documentElement.style.overflow = "hidden";
    notifyDialogLayerChange();
    return () => {
      if (node.open) node.close();
      openDialogs.delete(node);
      if (openDialogs.size === 0) document.documentElement.style.overflow = previousOverflow;
      notifyDialogLayerChange();
      if (focusTarget?.isConnected) focusTarget.focus({ preventScroll: true });
    };
  }, [open, returnFocusRef]);

  return (
    <dialog
      ref={dialogRef}
      className={cn("c24-dialog", variant === "sheet" && "c24-dialog--sheet")}
      aria-labelledby={titleId}
      aria-modal="true"
      onCancel={(event) => {
        event.preventDefault();
        onClose();
      }}
      onClick={(event) => {
        if (event.target === dialogRef.current) {
          onClose();
        }
      }}
    >
      {variant === "sheet" ? <div className="c24-dialog__handle" aria-hidden="true" /> : null}
      <div className="c24-dialog__body">
        <div className="c24-dialog__header">
          <h2 id={titleId} className="c24-dialog__title">
            {title}
          </h2>
          <IconButton label={closeLabel} onClick={onClose}>
            <IconClose />
          </IconButton>
        </div>
        {children}
        {actions ? <div className="c24-dialog__actions">{actions}</div> : null}
      </div>
    </dialog>
  );
}
