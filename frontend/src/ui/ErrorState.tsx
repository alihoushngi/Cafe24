import type { ReactNode } from "react";
import { IconAlert } from "./icons";

type Props = {
  title: string;
  body: string;
  action?: ReactNode;
};

export function ErrorState({ title, body, action }: Props) {
  return (
    <div className="c24-state" role="alert">
      <IconAlert />
      <h2 className="c24-state__title">{title}</h2>
      <p className="c24-state__body">{body}</p>
      {action}
    </div>
  );
}
