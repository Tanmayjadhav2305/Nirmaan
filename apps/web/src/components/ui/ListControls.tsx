import { useEffect, useRef, useState, type ReactNode } from "react";
import type { PageMeta } from "../../api/paging";
import { Button } from "./Button";
import styles from "./ListControls.module.css";

/** Search box that reports its value after the user pauses typing. */
export function SearchInput({
  value,
  onChange,
  placeholder = "Search…",
  delay = 350,
}: {
  value: string;
  onChange: (next: string) => void;
  placeholder?: string;
  delay?: number;
}) {
  const [text, setText] = useState(value);
  const onChangeRef = useRef(onChange);
  onChangeRef.current = onChange;

  useEffect(() => {
    setText(value);
  }, [value]);

  useEffect(() => {
    const next = text.trim();
    if (next === value) return;
    const timer = window.setTimeout(() => onChangeRef.current(next), delay);
    return () => window.clearTimeout(timer);
  }, [text, value, delay]);

  return (
    <div className={styles.search}>
      <svg viewBox="0 0 24 24" aria-hidden="true" className={styles.searchIcon}>
        <circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" strokeWidth="2" />
        <path d="m20 20-3.5-3.5" stroke="currentColor" strokeWidth="2" strokeLinecap="round" />
      </svg>
      <input
        type="search"
        value={text}
        placeholder={placeholder}
        aria-label={placeholder}
        onChange={(e) => setText(e.target.value)}
        onKeyDown={(e) => {
          if (e.key === "Enter") onChangeRef.current(text.trim());
          if (e.key === "Escape") setText("");
        }}
      />
      {text ? (
        <button type="button" className={styles.clear} aria-label="Clear search" onClick={() => setText("")}>
          ×
        </button>
      ) : null}
    </div>
  );
}

/** Row of search + filters above a list. */
export function ListToolbar({
  children,
  onClear,
  canClear,
}: {
  children: ReactNode;
  onClear?: () => void;
  canClear?: boolean;
}) {
  return (
    <div className={styles.toolbar}>
      {children}
      {onClear && canClear ? (
        <Button variant="ghost" onClick={onClear}>
          Clear filters
        </Button>
      ) : null}
    </div>
  );
}

export function FilterSelect({
  label,
  value,
  onChange,
  options,
  allLabel,
  disabled,
}: {
  label: string;
  value: string;
  onChange: (next: string) => void;
  options: Array<{ value: string; label: string }>;
  allLabel: string;
  disabled?: boolean;
}) {
  return (
    <label className={styles.filter}>
      <span>{label}</span>
      <select value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)}>
        <option value="">{allLabel}</option>
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
    </label>
  );
}

export function FilterDate({
  label,
  value,
  onChange,
  min,
  max,
}: {
  label: string;
  value: string;
  onChange: (next: string) => void;
  min?: string;
  max?: string;
}) {
  return (
    <label className={styles.filter}>
      <span>{label}</span>
      <input type="date" value={value} min={min || undefined} max={max || undefined} onChange={(e) => onChange(e.target.value)} />
    </label>
  );
}

/** "Showing 26–50 of 312" with previous / next. Hidden when nothing to page. */
export function Pager({
  meta,
  noun,
  loading,
  onPage,
}: {
  meta: PageMeta;
  noun: string;
  loading?: boolean;
  onPage: (page: number) => void;
}) {
  if (meta.total === 0) return null;
  const from = (meta.current_page - 1) * meta.per_page + 1;
  const to = Math.min(meta.total, meta.current_page * meta.per_page);

  return (
    <div className={styles.pager}>
      <span>
        Showing {from.toLocaleString("en-IN")}–{to.toLocaleString("en-IN")} of{" "}
        {meta.total.toLocaleString("en-IN")} {noun}
      </span>
      {meta.last_page > 1 ? (
        <div className={styles.pagerButtons}>
          <Button
            variant="secondary"
            disabled={meta.current_page <= 1 || loading}
            onClick={() => onPage(meta.current_page - 1)}
          >
            Previous
          </Button>
          <span className={styles.pageOf}>
            Page {meta.current_page} of {meta.last_page}
          </span>
          <Button
            variant="secondary"
            disabled={meta.current_page >= meta.last_page || loading}
            onClick={() => onPage(meta.current_page + 1)}
          >
            Next
          </Button>
        </div>
      ) : null}
    </div>
  );
}
