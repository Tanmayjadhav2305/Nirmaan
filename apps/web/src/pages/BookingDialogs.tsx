import { useState, type ReactNode } from "react";
import { BOOKING_STAGES, stageLabel, type Booking, type StageChange } from "../api/customers";
import { Button } from "../components/ui/Button";
import base from "../components/ui/ReasonDialog.module.css";
import styles from "./BookingDialogs.module.css";

const FLOW = BOOKING_STAGES.filter((s) => s.key !== "cancelled");

function errorText(err: unknown, fallback: string) {
  if (!(err instanceof Error)) return fallback;
  const fields = (err as { errors?: Record<string, string[]> }).errors;
  const first = fields ? Object.values(fields)[0]?.[0] : null;
  return first ?? err.message ?? fallback;
}

function Dialog({
  title,
  description,
  busy,
  onClose,
  children,
  actions,
}: {
  title: string;
  description?: string;
  busy: boolean;
  onClose: () => void;
  children: ReactNode;
  actions: ReactNode;
}) {
  return (
    <div className={base.backdrop} onClick={busy ? undefined : onClose}>
      <section
        className={base.dialog}
        role="dialog"
        aria-modal="true"
        aria-label={title}
        onClick={(e) => e.stopPropagation()}
        onKeyDown={(e) => {
          if (e.key === "Escape" && !busy) onClose();
        }}
      >
        <h2>{title}</h2>
        {description ? <p className={base.description}>{description}</p> : null}
        {children}
        <div className={base.actions}>{actions}</div>
      </section>
    </div>
  );
}

/**
 * Moves a booking one stage forward, or (owner/accounts) overrides the order
 * with a reason and an explicit confirmation. Asks only for the details the
 * target stage needs.
 */
export function StageDialog({
  booking,
  override,
  onSubmit,
  onClose,
}: {
  booking: Booking;
  override: boolean;
  onSubmit: (change: StageChange) => Promise<void>;
  onClose: () => void;
}) {
  const options = FLOW.filter((s) => s.key !== booking.stage);
  const [stage, setStage] = useState<string>(
    override ? (options[0]?.key ?? "") : (booking.next_stage ?? ""),
  );
  const [regNo, setRegNo] = useState(booking.agreement_registration_no ?? "");
  const [regOn, setRegOn] = useState(booking.agreement_registered_on ?? "");
  const [possessionOn, setPossessionOn] = useState(booking.possession_on ?? "");
  const [reason, setReason] = useState("");
  const [confirmed, setConfirmed] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const order = (key: string) => FLOW.findIndex((s) => s.key === key);
  const forward = order(stage) > order(booking.stage);
  const needsRegistration = forward && stage === "agreement_registered";
  const needsPossession = forward && stage === "possession";

  const ready =
    !!stage &&
    (!needsRegistration || (regNo.trim() && regOn)) &&
    (!needsPossession || possessionOn) &&
    (!override || (reason.trim() && confirmed));

  async function submit() {
    if (!ready) return;
    setBusy(true);
    setError(null);
    try {
      await onSubmit({
        stage,
        ...(override ? { override: true, reason: reason.trim(), confirm: true } : {}),
        ...(needsRegistration
          ? { agreement_registration_no: regNo.trim(), agreement_registered_on: regOn }
          : {}),
        ...(needsPossession ? { possession_on: possessionOn } : {}),
      });
    } catch (err) {
      setError(errorText(err, "Could not change stage"));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog
      title={override ? "Override stage" : `Move to ${stageLabel(stage)}`}
      description={
        override
          ? `Are you sure you want to move this booking from ${stageLabel(booking.stage)} outside the normal order?`
          : `Are you sure you want to move this booking from ${stageLabel(booking.stage)} to ${stageLabel(stage)}?`
      }
      busy={busy}
      onClose={onClose}
      actions={
        <>
          <Button variant="ghost" onClick={onClose} disabled={busy}>
            No, go back
          </Button>
          <Button
            variant={override ? "danger" : "primary"}
            onClick={() => void submit()}
            disabled={busy || !ready}
          >
            {busy ? "Saving…" : override ? "Yes, override stage" : "Yes, move stage"}
          </Button>
        </>
      }
    >
      {override ? (
        <label className={`${base.field} ${styles.field}`}>
          <span>New stage</span>
          <select value={stage} onChange={(e) => setStage(e.target.value)}>
            {options.map((s) => (
              <option key={s.key} value={s.key}>
                {s.label}
              </option>
            ))}
          </select>
        </label>
      ) : null}

      {needsRegistration ? (
        <div className={styles.row}>
          <label className={`${base.field} ${styles.field}`}>
            <span>Registration number</span>
            <input value={regNo} maxLength={64} onChange={(e) => setRegNo(e.target.value)} />
          </label>
          <label className={`${base.field} ${styles.field}`}>
            <span>Registered on</span>
            <input type="date" value={regOn} onChange={(e) => setRegOn(e.target.value)} />
          </label>
        </div>
      ) : null}

      {needsPossession ? (
        <label className={`${base.field} ${styles.field}`}>
          <span>Possession date</span>
          <input type="date" value={possessionOn} onChange={(e) => setPossessionOn(e.target.value)} />
        </label>
      ) : null}

      {override ? (
        <>
          <label className={base.field}>
            <span>Reason (required)</span>
            <textarea
              rows={3}
              value={reason}
              maxLength={1000}
              onChange={(e) => setReason(e.target.value)}
            />
          </label>
          <label className={styles.confirm}>
            <input
              type="checkbox"
              checked={confirmed}
              onChange={(e) => setConfirmed(e.target.checked)}
            />
            <span>
              I confirm moving this booking from {stageLabel(booking.stage)} to {stageLabel(stage)}{" "}
              outside the normal order.
            </span>
          </label>
        </>
      ) : null}

      {error ? <p className={styles.error}>{error}</p> : null}
    </Dialog>
  );
}

/** Cancellation with a required reason and an optional follow-up for the reopened enquiry. */
export function CancelBookingDialog({
  hasEnquiry,
  customerName,
  flatLabel,
  onSubmit,
  onClose,
}: {
  hasEnquiry: boolean;
  customerName: string;
  flatLabel?: string | null;
  onSubmit: (reason: string, followUp?: { at: string; task?: string }) => Promise<void>;
  onClose: () => void;
}) {
  const [reason, setReason] = useState("");
  const [at, setAt] = useState("");
  const [task, setTask] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit() {
    if (!reason.trim()) return;
    setBusy(true);
    setError(null);
    try {
      await onSubmit(reason.trim(), at ? { at, task: task.trim() || undefined } : undefined);
    } catch (err) {
      setError(errorText(err, "Could not cancel booking"));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Dialog
      title="Are you sure?"
      description={`Cancel the booking for ${customerName}${flatLabel ? ` on ${flatLabel}` : ""}? The flat becomes available again. Payments already recorded stay on this booking.`}
      busy={busy}
      onClose={onClose}
      actions={
        <>
          <Button variant="ghost" onClick={onClose} disabled={busy}>
            No, go back
          </Button>
          <Button variant="danger" onClick={() => void submit()} disabled={busy || !reason.trim()}>
            {busy ? "Saving…" : "Yes, cancel booking"}
          </Button>
        </>
      }
    >
      <label className={base.field}>
        <span>Reason (required)</span>
        <textarea
          rows={3}
          autoFocus
          value={reason}
          maxLength={2000}
          onChange={(e) => setReason(e.target.value)}
        />
      </label>
      {hasEnquiry ? (
        <div className={styles.row}>
          <label className={`${base.field} ${styles.field}`}>
            <span>Follow up enquiry on (optional)</span>
            <input type="date" value={at} onChange={(e) => setAt(e.target.value)} />
          </label>
          <label className={`${base.field} ${styles.field}`}>
            <span>Task</span>
            <input
              value={task}
              maxLength={255}
              placeholder=""
              onChange={(e) => setTask(e.target.value)}
              disabled={!at}
            />
          </label>
        </div>
      ) : null}
      {error ? <p className={styles.error}>{error}</p> : null}
    </Dialog>
  );
}
