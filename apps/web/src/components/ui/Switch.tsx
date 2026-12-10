import styles from "./Switch.module.css";

type Props = {
  checked: boolean;
  onChange: (next: boolean) => void;
  disabled?: boolean;
  label?: string;
  "aria-label"?: string;
};

/** iOS-style on/off control for active / inactive masters. */
export function Switch({ checked, onChange, disabled, label, ...rest }: Props) {
  return (
    <label className={styles.wrap} data-checked={checked || undefined} data-disabled={disabled || undefined}>
      {label ? <span className={styles.text}>{label}</span> : null}
      <button
        type="button"
        role="switch"
        className={styles.track}
        aria-checked={checked}
        aria-label={rest["aria-label"] ?? label ?? (checked ? "Active" : "Inactive")}
        disabled={disabled}
        onClick={() => onChange(!checked)}
      >
        <span className={styles.thumb} aria-hidden="true" />
      </button>
    </label>
  );
}
