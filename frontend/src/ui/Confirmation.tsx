import type { RefObject } from "react";
import { Button } from "./Button";
import { Dialog } from "./Dialog";

type Props = {
  open: boolean;
  title: string;
  body: string;
  confirmLabel: string;
  cancelLabel: string;
  closeLabel: string;
  onConfirm: () => void;
  onClose: () => void;
  variant?: "dialog" | "sheet";
  confirmTone?: "danger" | "primary";
  returnFocusRef?: RefObject<HTMLElement | null> | undefined;
};

export function Confirmation({
  open,
  title,
  body,
  confirmLabel,
  cancelLabel,
  closeLabel,
  onConfirm,
  onClose,
  variant = "dialog",
  confirmTone = "danger",
  returnFocusRef,
}: Props) {
  return (
    <Dialog
      open={open}
      title={title}
      closeLabel={closeLabel}
      onClose={onClose}
      variant={variant}
      returnFocusRef={returnFocusRef}
      actions={
        <>
          <Button variant="secondary" onClick={onClose}>
            {cancelLabel}
          </Button>
          <Button
            variant={confirmTone === "danger" ? "danger" : "primary"}
            onClick={() => {
              onConfirm();
              onClose();
            }}
          >
            {confirmLabel}
          </Button>
        </>
      }
    >
      <p className="c24-muted">{body}</p>
    </Dialog>
  );
}
