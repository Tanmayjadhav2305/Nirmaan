import { useState } from "react";
import { Button } from "./Button";
import styles from "./ReasonDialog.module.css";

export function ConfirmDialog({
  title = "Are you sure?",
  description,
  confirmLabel,
  tone = "primary",
  onConfirm,
  onClose,
}: {
  title?: string;
  description: string;
  confirmLabel: string;
  tone?: "primary" | "danger";
  onConfirm: () => Promise<void> | void;
  onClose: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit() {
    setBusy(true);
    setError(null);
    try {
      await onConfirm();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not complete this action.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className={styles.backdrop} onClick={busy ? undefined : onClose}>
      <section
        className={styles.dialog}
        role="dialog"
        aria-modal="true"
        aria-label={title}
        onClick={(e) => e.stopPropagation()}
        onKeyDown={(e) => {
          if (e.key === "Escape" && !busy) onClose();
        }}
      >
        <h2>{title}</h2>
        <p className={styles.description}>{description}</p>
        {error ? <p className={styles.description} style={{ color: "var(--danger)" }}>{error}</p> : null}
        <div className={styles.actions}>
          <Button variant="ghost" onClick={onClose} disabled={busy}>
            No, go back
          </Button>
          <Button variant={tone === "danger" ? "danger" : "primary"} onClick={() => void submit()} disabled={busy}>
            {busy ? "Please wait…" : confirmLabel}
          </Button>
        </div>
      </section>
    </div>
  );
}
