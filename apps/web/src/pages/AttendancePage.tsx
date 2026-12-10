import { useCallback, useEffect, useState } from "react";
import { fetchAttendanceDay, type AttendanceDayRow } from "../api/attendance";
import { useAuth } from "../auth/AuthContext";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { FilterDate, ListToolbar } from "../components/ui/ListControls";
import { SkeletonRows } from "../components/ui/Skeleton";
import { toUserMessage } from "../api/errors";
import styles from "./DeliveriesPage.module.css";
import { todayIso } from "./billingUi";

export function AttendancePage() {
  const { token, projectId } = useAuth();
  const [date, setDate] = useState(todayIso());
  const [rows, setRows] = useState<AttendanceDayRow[]>([]);
  const [total, setTotal] = useState(0);
  const [marked, setMarked] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      const res = await fetchAttendanceDay(token, date);
      setRows(res.data);
      setTotal(res.total_headcount);
      setMarked(res.contractors_marked);
      setError(null);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load attendance"));
    } finally {
      setLoading(false);
    }
  }, [token, date]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Site</p>
          <h1 className={styles.title}>Labour attendance</h1>
          <p className={styles.lede}>
            Headcount marked by the site supervisor for each labour gang. Add or edit gangs in
            Settings → Labour.
          </p>
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <ListToolbar>
        <FilterDate label="Date" value={date} onChange={setDate} />
      </ListToolbar>

      <div className={styles.summaries} style={{ gridTemplateColumns: "repeat(auto-fill, minmax(160px, 1fr))" }}>
        <article className={styles.summaryCard}>
          <div className={styles.summaryTop}>
            <strong>Workers on site</strong>
            <span className={styles.summaryMoney}>{total}</span>
          </div>
        </article>
        <article className={styles.summaryCard}>
          <div className={styles.summaryTop}>
            <strong>Gangs marked</strong>
            <span className={styles.summaryMoney}>
              {marked} / {rows.length}
            </span>
          </div>
        </article>
      </div>

      <div className={styles.tableWrap}>
        {loading ? (
          <SkeletonRows rows={5} />
        ) : (
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Labour / contractor</th>
                <th>Trade</th>
                <th>Present</th>
                <th>Marked by</th>
              </tr>
            </thead>
            <tbody>
              {rows.length === 0 ? (
                <tr>
                  <td colSpan={4}>No labour contractors yet. Add them in Settings → Labour.</td>
                </tr>
              ) : (
                rows.map((row) => (
                  <tr key={row.labour_contractor_id}>
                    <td>{row.name}</td>
                    <td>{row.trade ?? "—"}</td>
                    <td>{row.headcount == null ? "Not marked" : row.headcount}</td>
                    <td>{row.logged_by ?? "—"}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        )}
      </div>
    </div>
  );
}
