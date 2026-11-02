type Props = {
  lines?: number;
  block?: boolean;
};

export function Skeleton({ lines = 3, block = false }: Props) {
  return (
    <div className="c24-skeleton" aria-hidden="true">
      {block ? <div className="c24-skeleton__block" /> : null}
      {Array.from({ length: lines }, (_, index) => (
        <div key={index} className="c24-skeleton__line" />
      ))}
    </div>
  );
}
