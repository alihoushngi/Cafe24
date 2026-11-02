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
    if (!node) {
      return;
    }

    if (open && !node.open) {
      node.showModal();
      document.documentElement.style.overflow = "hidden";
    }
    if (!open && node.open) {
      node.close();
      document.documentElement.style.overflow = "";
      returnFocusRef?.current?.focus();
    }

    return () => {
      document.documentElement.style.overflow = "";
    };
  }, [open, returnFocusRef]);

  useEffect(() => {
    const node = dialogRef.current;
    if (!node) {
      return;
    }
    const onCancel = (event: Event) => {
      event.preventDefault();
      onClose();
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape" && node.open) {
        event.preventDefault();
        onClose();
      }
    };
    node.addEventListener("cancel", onCancel);
    node.addEventListener("keydown", onKeyDown);
    return () => {
      node.removeEventListener("cancel", onCancel);
      node.removeEventListener("keydown", onKeyDown);
    };
  }, [onClose]);

  return (
    <dialog
      ref={dialogRef}
      className={cn("c24-dialog", variant === "sheet" && "c24-dialog--sheet")}
      aria-labelledby={titleId}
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
