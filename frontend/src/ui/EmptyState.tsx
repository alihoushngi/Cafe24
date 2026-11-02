import type { ReactNode } from "react";

type Props = {
  title: string;
  body: string;
  action?: ReactNode;
};

export function EmptyState({ title, body, action }: Props) {
  return (
    <div className="c24-state">
      <h2 className="c24-state__title">{title}</h2>
      <p className="c24-state__body">{body}</p>
      {action}
    </div>
  );
}
