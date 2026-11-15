import styles from "./Skeleton.module.css";

type Props = {
  height?: number | string;
  width?: number | string;
  className?: string;
  rounded?: boolean;
};

export function Skeleton({
  height = 16,
  width = "100%",
  className = "",
  rounded = false,
}: Props) {
  return (
    <span
      className={`${styles.skeleton} ${rounded ? styles.rounded : ""} ${className}`}
      style={{ height, width }}
      aria-hidden
    />
  );
}

export function SkeletonRows({ rows = 5, cols = 4 }: { rows?: number; cols?: number }) {
  return (
    <div className={styles.table}>
      {Array.from({ length: rows }).map((_, r) => (
        <div key={r} className={styles.row}>
          {Array.from({ length: cols }).map((_, c) => (
            <Skeleton key={c} height={14} />
          ))}
        </div>
      ))}
    </div>
  );
}

export function SkeletonCards({ count = 4 }: { count?: number }) {
  return (
    <div className={styles.cards}>
      {Array.from({ length: count }).map((_, i) => (
        <div key={i} className={styles.card}>
          <Skeleton height={12} width="40%" />
          <Skeleton height={28} width="50%" />
          <Skeleton height={12} width="70%" />
        </div>
      ))}
    </div>
  );
}
