import { useEffect, useState } from "react";
import { fetchHistory, type AuditEntry } from "../api/audit";
import { useAuth } from "../auth/AuthContext";
import { EVENT_LABELS, fieldLabel, formatValue } from "./auditFormat";
import { formatDateTime } from "./formatDateTime";
import styles from "./HistoryTimeline.module.css";
import { toUserMessage } from "../api/errors";


const COLLAPSED = 5;

/**
 * Who changed what and when for one record, including its child rows
 * (bill lines, booking payments, photos…). Reads the audit log.
 */
export function HistoryTimeline({
  module,
  id,
  refreshKey,
  projectId,
}: {
  module: string;
  id: number;
  /** The record's project, when it is not the one currently selected (cross-project views). */
  projectId?: number;
  /** Change this after a save so the timeline reloads. */
  refreshKey?: unknown;
}) {
  const { token } = useAuth();
  const [entries, setEntries] = useState<AuditEntry[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [showAll, setShowAll] = useState(false);
  const [open, setOpen] = useState<number | null>(null);

  useEffect(() => {
    if (!token) return;
    let live = true;
    fetchHistory(token, module, id, projectId)
      .then((res) => {
        if (!live) return;
        setEntries(res.data);
        setError(null);
      })
      .catch((err) => live && setError(toUserMessage(err, "Could not load history")));
    return () => {
      live = false;
    };
  }, [token, module, id, refreshKey, projectId]);

  if (error) return <p className={styles.muted}>History unavailable: {error}</p>;
  if (!entries) return <p className={styles.muted}>Loading history…</p>;
  if (!entries.length) return <p className={styles.muted}>No recorded changes yet.</p>;

  const visible = showAll ? entries : entries.slice(0, COLLAPSED);

  return (
    <div className={styles.wrap}>
      <ol className={styles.timeline}>
        {visible.map((entry) => {
          const isChild = entry.module !== module;
          const expandable = entry.changes.length > 0;
          const isOpen = open === entry.id;
          return (
            <li key={entry.id} className={styles.item} data-event={entry.event}>
              <span className={styles.dot} aria-hidden="true" />
              <div className={styles.body}>
                <div className={styles.head}>
                  <strong>
                    {EVENT_LABELS[entry.event] ?? entry.event}
                    {isChild ? ` · ${entry.module_label}${entry.label ? ` ${entry.label}` : ""}` : ""}
                  </strong>
                  <span className={styles.meta}>
                    {entry.user?.name ?? "System"} · {entry.created_at ? formatDateTime(entry.created_at) : "—"}
                  </span>
                </div>
                {expandable ? (
                  <>
                    <button
                      type="button"
                      className={styles.toggle}
                      aria-expanded={isOpen}
                      onClick={() => setOpen(isOpen ? null : entry.id)}
                    >
                      {isOpen
                        ? "Hide details"
                        : `${entry.changes.length} field${entry.changes.length === 1 ? "" : "s"}`}
                    </button>
                    {isOpen ? (
                      <table className={styles.changes}>
                        <tbody>
                          {entry.changes.map((c) => (
                            <tr key={c.field}>
                              <th>{fieldLabel(c.field)}</th>
                              {entry.event === "created" ? (
                                <td colSpan={2}>{formatValue(c.to)}</td>
                              ) : (
                                <>
                                  <td className={styles.from}>{formatValue(c.from)}</td>
                                  <td>{formatValue(c.to)}</td>
                                </>
                              )}
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    ) : null}
                  </>
                ) : null}
              </div>
            </li>
          );
        })}
      </ol>
      {entries.length > COLLAPSED ? (
        <button type="button" className={styles.more} onClick={() => setShowAll((v) => !v)}>
          {showAll ? "Show recent only" : `View all ${entries.length} changes`}
        </button>
      ) : null}
    </div>
  );
}
