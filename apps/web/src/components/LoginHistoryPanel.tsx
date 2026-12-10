import { useEffect, useState } from "react";
import { fetchLoginEvents, fetchSettingsUsers, type LoginEventRow } from "../api/settings";
import billStyles from "../pages/BillsPage.module.css";
import styles from "../pages/DeliveriesPage.module.css";
import { formatDateTime } from "./formatDateTime";
import { Button } from "./ui/Button";
import { SkeletonRows } from "./ui/Skeleton";
import { toUserMessage } from "../api/errors";


const EVENT_LABELS: Record<string, { label: string; warn?: boolean }> = {
  success: { label: "Signed in" },
  failed: { label: "Wrong password", warn: true },
  locked_out: { label: "Locked after failed attempts", warn: true },
  blocked_locked: { label: "Tried while locked", warn: true },
  blocked_inactive: { label: "Tried while inactive", warn: true },
  logout: { label: "Signed out" },
  password_changed: { label: "Changed password" },
  password_reset: { label: "Password reset by owner" },
  signed_out_all: { label: "Signed out of all devices" },
};

export function LoginHistoryPanel({ token }: { token: string }) {
  const [users, setUsers] = useState<Array<{ id: number; name: string }>>([]);
  const [userId, setUserId] = useState<number | null>(null);
  const [event, setEvent] = useState<string>("");
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<LoginEventRow[] | null>(null);
  const [lastPage, setLastPage] = useState(1);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetchSettingsUsers(token)
      .then((res) => setUsers(res.data.map((u) => ({ id: u.id, name: u.name }))))
      .catch(() => setUsers([]));
  }, [token]);

  useEffect(() => {
    let cancelled = false;
    setRows(null);
    setError(null);
    fetchLoginEvents(token, { user_id: userId, event: event || null, page })
      .then((res) => {
        if (cancelled) return;
        setRows(res.data);
        setLastPage(res.meta.last_page);
      })
      .catch((err) => {
        if (!cancelled) setError(toUserMessage(err, "Could not load login history"));
      });
    return () => {
      cancelled = true;
    };
  }, [token, userId, event, page]);

  return (
    <section className={billStyles.formCard}>
      <h2>Login history</h2>

      <div className={styles.toolbar}>
        <select
          className={styles.select}
          value={userId ?? ""}
          onChange={(e) => {
            setUserId(Number(e.target.value) || null);
            setPage(1);
          }}
          aria-label="Filter by user"
        >
          <option value="">All users</option>
          {users.map((u) => (
            <option key={u.id} value={u.id}>
              {u.name}
            </option>
          ))}
        </select>
        <select
          className={styles.select}
          value={event}
          onChange={(e) => {
            setEvent(e.target.value);
            setPage(1);
          }}
          aria-label="Filter by event"
        >
          <option value="">All events</option>
          {Object.entries(EVENT_LABELS).map(([key, meta]) => (
            <option key={key} value={key}>
              {meta.label}
            </option>
          ))}
        </select>
      </div>

      {error ? <p className={styles.error}>{error}</p> : null}
      {rows === null && !error ? <SkeletonRows rows={6} cols={5} /> : null}
      {rows ? (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>When</th>
                <th>User</th>
                <th>Event</th>
                <th>Device</th>
                <th>IP address</th>
              </tr>
            </thead>
            <tbody>
              {rows.length === 0 ? (
                <tr>
                  <td colSpan={5} className={styles.emptyCell}>
                    No matching events.
                  </td>
                </tr>
              ) : (
                rows.map((row) => {
                  const meta = EVENT_LABELS[row.event] ?? { label: row.event };
                  return (
                    <tr key={row.id}>
                      <td>{formatDateTime(row.created_at)}</td>
                      <td>{row.user?.name ?? row.email}</td>
                      <td>
                        <span className={`${styles.status} ${meta.warn ? styles.statusNew : styles.statusBilled}`}>
                          {meta.label}
                        </span>
                      </td>
                      <td>
                        {row.device}
                        {row.client ? ` · ${row.client === "web" ? "Browser" : "Mobile app"}` : ""}
                      </td>
                      <td className={styles.mono}>{row.ip_address ?? "—"}</td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      ) : null}

      {lastPage > 1 ? (
        <div style={{ display: "flex", gap: 8, alignItems: "center", justifyContent: "flex-end" }}>
          <Button variant="ghost" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
            Newer
          </Button>
          <span className={styles.lede}>
            Page {page} of {lastPage}
          </span>
          <Button variant="ghost" disabled={page >= lastPage} onClick={() => setPage((p) => p + 1)}>
            Older
          </Button>
        </div>
      ) : null}
    </section>
  );
}
