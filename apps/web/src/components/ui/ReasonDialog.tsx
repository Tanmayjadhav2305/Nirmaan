import { useState } from "react";
import { Button } from "./Button";
import styles from "./ReasonDialog.module.css";

/** Modal that asks for a required reason before a destructive action (reject, cancel…). */
export function ReasonDialog({
  title,
  description,
  confirmLabel,
  onConfirm,
  onClose,
}: {
  title: string;
  description?: string;
  confirmLabel: string;
  onConfirm: (reason: string) => Promise<void> | void;
  onClose: () => void;
}) {
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit() {
    const text = reason.trim();
    if (!text) return;
    setBusy(true);
    setError(null);
    try {
      await onConfirm(text);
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
      >
        <h2>{title}</h2>
        {description ? <p className={styles.description}>{description}</p> : null}
        {error ? <p className={styles.description} style={{ color: "var(--danger)" }}>{error}</p> : null}
        <label className={styles.field}>
          <span>Reason (required)</span>
          <textarea
            rows={3}
            autoFocus
            value={reason}
            maxLength={500}
            onChange={(e) => setReason(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === "Enter" && (e.ctrlKey || e.metaKey)) void submit();
              if (e.key === "Escape" && !busy) onClose();
            }}
          />
        </label>
        <div className={styles.actions}>
          <Button variant="ghost" onClick={onClose} disabled={busy}>
            No, go back
          </Button>
          <Button variant="danger" onClick={() => void submit()} disabled={busy || !reason.trim()}>
            {busy ? "Saving…" : confirmLabel}
          </Button>
        </div>
      </section>
    </div>
  );
}
