import { useEffect, useRef, type PointerEvent, type ReactNode } from "react";
import { Link } from "react-router-dom";
import styles from "./KpiCard.module.css";

export type KpiTone = "accent" | "brand" | "success" | "warning" | "danger" | "info";

const canTilt = () =>
  typeof window !== "undefined" &&
  window.matchMedia("(hover: hover) and (pointer: fine)").matches &&
  !window.matchMedia("(prefers-reduced-motion: reduce)").matches;

/**
 * Pointer-follow tilt and spotlight. Writes CSS variables straight to the element
 * (once per frame) so moving the mouse never re-renders React.
 */
function useTilt<T extends HTMLElement>(maxDeg = 5) {
  const ref = useRef<T>(null);
  const frame = useRef(0);
  const rect = useRef<DOMRect | null>(null);

  useEffect(() => () => cancelAnimationFrame(frame.current), []);

  const onPointerEnter = () => {
    if (!canTilt() || !ref.current) return;
    rect.current = ref.current.getBoundingClientRect();
  };

  const onPointerMove = (e: PointerEvent<T>) => {
    const el = ref.current;
    const r = rect.current;
    if (!el || !r) return;
    const x = (e.clientX - r.left) / r.width;
    const y = (e.clientY - r.top) / r.height;
    cancelAnimationFrame(frame.current);
    frame.current = requestAnimationFrame(() => {
      el.style.setProperty("--rx", `${((0.5 - y) * maxDeg).toFixed(2)}deg`);
      el.style.setProperty("--ry", `${((x - 0.5) * maxDeg).toFixed(2)}deg`);
      el.style.setProperty("--mx", `${(x * 100).toFixed(1)}%`);
      el.style.setProperty("--my", `${(y * 100).toFixed(1)}%`);
    });
  };

  const onPointerLeave = () => {
    const el = ref.current;
    rect.current = null;
    cancelAnimationFrame(frame.current);
    if (!el) return;
    el.style.setProperty("--rx", "0deg");
    el.style.setProperty("--ry", "0deg");
  };

  return { ref, onPointerEnter, onPointerMove, onPointerLeave };
}

/** Counts up to `value` on mount/change by writing to the DOM, not state. */
export function CountUp({ value, format = String }: { value: number; format?: (n: number) => string }) {
  const ref = useRef<HTMLSpanElement>(null);
  const shown = useRef(0);

  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    const from = shown.current;
    if (from === value || window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      shown.current = value;
      el.textContent = format(value);
      return;
    }
    const start = performance.now();
    const duration = 700;
    let id = 0;
    const tick = (now: number) => {
      const t = Math.min(1, (now - start) / duration);
      const eased = 1 - Math.pow(1 - t, 3);
      const current = from + (value - from) * eased;
      el.textContent = format(Number.isInteger(value) ? Math.round(current) : current);
      if (t < 1) id = requestAnimationFrame(tick);
      else shown.current = value;
    };
    id = requestAnimationFrame(tick);
    return () => cancelAnimationFrame(id);
  }, [value, format]);

  return <span ref={ref}>{format(value)}</span>;
}

type KpiCardProps = {
  to: string;
  label: string;
  value: number;
  format?: (n: number) => string;
  meta?: ReactNode;
  icon: ReactNode;
  tone?: KpiTone;
  /** Short status in the corner, e.g. "Needs action" or "All clear". */
  status?: { label: string; tone: KpiTone };
  /** Colours the value (e.g. overdue counts). */
  alert?: boolean;
};

export function KpiCard({ to, label, value, format, meta, icon, tone = "accent", status, alert }: KpiCardProps) {
  const { ref, ...tilt } = useTilt<HTMLAnchorElement>();
  return (
    <Link
      to={to}
      ref={ref}
      {...tilt}
      className={styles.card}
      data-tone={tone}
    >
      <div className={styles.top}>
        <span className={styles.icon} aria-hidden>
          {icon}
        </span>
        {status ? (
          <span className={styles.status} data-tone={status.tone}>
            {status.label}
          </span>
        ) : null}
      </div>
      <span className={styles.label}>{label}</span>
      <strong className={`${styles.value} ${alert ? styles.valueAlert : ""}`}>
        <CountUp value={value} format={format} />
      </strong>
      {meta ? <span className={styles.meta}>{meta}</span> : null}
      <span className={styles.go} aria-hidden>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2">
          <path d="M7 17 17 7M8 7h9v9" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
      </span>
    </Link>
  );
}

type HeroSegment = { label: string; value: number; tone: "accent" | "brand" };

/** Large navy card for the headline number, with a split bar underneath. */
export function KpiHero({
  to,
  eyebrow,
  label,
  value,
  format,
  meta,
  icon,
  segments,
}: {
  to: string;
  eyebrow: string;
  label: string;
  value: number;
  format?: (n: number) => string;
  meta?: ReactNode;
  icon: ReactNode;
  segments: HeroSegment[];
}) {
  const { ref, ...tilt } = useTilt<HTMLAnchorElement>(4);
  const total = segments.reduce((s, x) => s + x.value, 0);
  return (
    <Link
      to={to}
      ref={ref}
      {...tilt}
      className={styles.hero}
    >
      <div className={styles.heroTop}>
        <span className={styles.heroEyebrow}>{eyebrow}</span>
        <span className={styles.heroIcon} aria-hidden>
          {icon}
        </span>
      </div>
      <span className={styles.heroLabel}>{label}</span>
      <strong className={styles.heroValue}>
        <CountUp value={value} format={format} />
      </strong>
      {meta ? <span className={styles.heroMeta}>{meta}</span> : null}
      <div className={styles.split} role="img" aria-label={segments.map((s) => `${s.label} ${s.value}`).join(", ")}>
        {segments.map((s) => (
          <span
            key={s.label}
            data-tone={s.tone}
            style={{ flexGrow: total > 0 ? s.value : 1 }}
            className={styles.splitPart}
          />
        ))}
      </div>
      <ul className={styles.legend}>
        {segments.map((s) => (
          <li key={s.label}>
            <i data-tone={s.tone} />
            <span>{s.label}</span>
            <strong>{format ? format(s.value) : s.value}</strong>
            <em>{total > 0 ? `${Math.round((s.value / total) * 100)}%` : "0%"}</em>
          </li>
        ))}
      </ul>
    </Link>
  );
}
