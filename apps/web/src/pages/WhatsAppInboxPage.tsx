import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { fetchBookings } from "../api/customers";
import {
  fetchUnmatchedWhatsApp,
  fetchWhatsAppLogs,
  linkWhatsAppMessage,
  type UnmatchedMessage,
} from "../api/whatsapp";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";

export function WhatsAppInboxPage() {
  const { token } = useAuth();
  const navigate = useNavigate();
  const [rows, setRows] = useState<UnmatchedMessage[]>([]);
  const [logs, setLogs] = useState<
    Array<{ id: number; event: string; to_phone: string | null; status: string; error: string | null }>
  >([]);
  const [bookings, setBookings] = useState<Array<{ id: number; label: string }>>([]);
  const [error, setError] = useState<string | null>(null);

  async function load() {
    if (!token) return;
    try {
      const [inbox, logRes, bookingRes] = await Promise.all([
        fetchUnmatchedWhatsApp(token),
        fetchWhatsAppLogs(token),
        fetchBookings(token),
      ]);
      setRows(inbox.data);
      setLogs(logRes.data);
      setBookings(
        bookingRes.data.map((b) => ({
          id: b.id,
          label: `${b.customer_name} · ${b.flat?.label ?? "flat"}`,
        })),
      );
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load WhatsApp inbox");
    }
  }

  useEffect(() => {
    void load();
  }, [token]);

  async function onLink(messageId: number, bookingId: number) {
    if (!token || !bookingId) return;
    try {
      const res = await linkWhatsAppMessage(token, messageId, bookingId);
      navigate(`/complaints/${res.data.complaint_id}`);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not link message");
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>WhatsApp</p>
          <h1 className={styles.title}>Unmatched inbox</h1>
          <p className={styles.lede}>
            Inbound messages that did not match a booked mobile. Link to a booking to open a draft
            complaint. Outbound templates stay dry-run until Meta credentials are set.
          </p>
        </div>
        <Button variant="secondary" onClick={() => void load()}>
          Refresh
        </Button>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}

      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>From</th>
              <th>Message</th>
              <th>When</th>
              <th>Link to booking</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.id}>
                <td>
                  {row.profile_name ?? "Unknown"}
                  <div className={styles.empty}>{row.wa_id}</div>
                </td>
                <td>{row.body}</td>
                <td>
                  {row.created_at ? new Date(row.created_at).toLocaleString() : "—"}
                </td>
                <td>
                  <select
                    className={billStyles.field}
                    defaultValue=""
                    onChange={(e) => {
                      const id = Number(e.target.value);
                      if (id) void onLink(row.id, id);
                    }}
                    style={{ minHeight: 40, minWidth: 220 }}
                  >
                    <option value="">Select booking…</option>
                    {bookings.map((b) => (
                      <option key={b.id} value={b.id}>
                        {b.label}
                      </option>
                    ))}
                  </select>
                </td>
              </tr>
            ))}
            {!rows.length ? (
              <tr>
                <td colSpan={4} className={styles.emptyCell}>
                  No unmatched messages.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>

      <section>
        <h2 style={{ fontSize: 16, marginBottom: 12 }}>Notification log</h2>
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Event</th>
                <th>To</th>
                <th>Status</th>
                <th>Error</th>
              </tr>
            </thead>
            <tbody>
              {logs.map((log) => (
                <tr key={log.id}>
                  <td>{log.event}</td>
                  <td className={styles.mono}>{log.to_phone}</td>
                  <td>{log.status}</td>
                  <td className={styles.empty}>{log.error ?? "—"}</td>
                </tr>
              ))}
              {!logs.length ? (
                <tr>
                  <td colSpan={4} className={styles.emptyCell}>
                    No outbound notifications yet.
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      </section>
    </div>
  );
}
