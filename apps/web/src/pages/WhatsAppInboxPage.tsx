import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { fetchBookings, type Booking } from "../api/customers";
import { EMPTY_META, type PageMeta } from "../api/paging";
import {
  fetchUnmatchedWhatsApp,
  fetchWhatsAppLogs,
  linkWhatsAppMessage,
  type UnmatchedMessage,
  type WhatsAppLog,
} from "../api/whatsapp";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { FilterSelect, ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { useToast } from "../components/ui/Toast";
import styles from "./DeliveriesPage.module.css";
import { fmtDateTime } from "./billingUi";
import { toUserMessage } from "../api/errors";


/** Type-ahead booking search so linking works no matter how many bookings exist. */
function BookingPicker({ token, onPick }: { token: string; onPick: (booking: Booking) => void }) {
  const [q, setQ] = useState("");
  const [results, setResults] = useState<Booking[]>([]);
  const [open, setOpen] = useState(false);

  useEffect(() => {
    if (!q) {
      setResults([]);
      return;
    }
    let live = true;
    fetchBookings(token, { q, per_page: 8 })
      .then((res) => live && setResults(res.data))
      .catch(() => live && setResults([]));
    return () => {
      live = false;
    };
  }, [token, q]);

  return (
    <div style={{ minWidth: 240 }} onFocus={() => setOpen(true)}>
      <SearchInput value={q} onChange={setQ} placeholder="Find booking: name, mobile, flat" delay={250} />
      {open && q ? (
        <div className={styles.pickerMenu}>
          {results.length ? (
            results.map((b) => (
              <button
                key={b.id}
                type="button"
                className={styles.pickerItem}
                onClick={() => {
                  setOpen(false);
                  onPick(b);
                }}
              >
                <strong>{b.customer_name}</strong>
                <span>
                  {b.flat?.label ?? "—"} · {b.customer_mobile}
                </span>
              </button>
            ))
          ) : (
            <p className={styles.empty} style={{ padding: 10 }}>
              No matching booking.
            </p>
          )}
        </div>
      ) : null}
    </div>
  );
}

export function WhatsAppInboxPage() {
  const { token, projectId } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  const [rows, setRows] = useState<UnmatchedMessage[]>([]);
  const [rowsMeta, setRowsMeta] = useState<PageMeta>(EMPTY_META);
  const [inboxQ, setInboxQ] = useState("");
  const [inboxPage, setInboxPage] = useState(1);
  const [logs, setLogs] = useState<WhatsAppLog[]>([]);
  const [logsMeta, setLogsMeta] = useState<PageMeta>(EMPTY_META);
  const [logFilters, setLogFilters] = useState({ q: "", status: "" });
  const [logsPage, setLogsPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const loadInbox = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      const res = await fetchUnmatchedWhatsApp(token, { q: inboxQ, page: inboxPage });
      setRows(res.data);
      setRowsMeta(res.meta);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load WhatsApp inbox"));
    } finally {
      setLoading(false);
    }
  }, [token, inboxQ, inboxPage]);

  const loadLogs = useCallback(async () => {
    if (!token) return;
    try {
      const res = await fetchWhatsAppLogs(token, { ...logFilters, page: logsPage });
      setLogs(res.data);
      setLogsMeta(res.meta);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load notification log"));
    }
  }, [token, logFilters, logsPage]);

  useEffect(() => {
    void loadInbox();
  }, [loadInbox, projectId]);

  useEffect(() => {
    void loadLogs();
  }, [loadLogs, projectId]);

  async function onLink(messageId: number, booking: Booking) {
    if (!token) return;
    try {
      const res = await linkWhatsAppMessage(token, messageId, booking.id);
      toast.success(`Linked to ${booking.customer_name}. Complaint ${res.data.complaint_number} opened.`);
      navigate(`/complaints/${res.data.complaint_id}`);
    } catch (err) {
      toast.error(toUserMessage(err, "Could not link message"));
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>WhatsApp</p>
          <h1 className={styles.title}>Unmatched inbox</h1>
        </div>
        <Button
          variant="secondary"
          onClick={() => {
            void loadInbox();
            void loadLogs();
          }}
        >
          Refresh
        </Button>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <ListToolbar>
        <SearchInput
          value={inboxQ}
          onChange={(q) => {
            setInboxQ(q);
            setInboxPage(1);
          }}
          placeholder="Search message, name, number"
        />
      </ListToolbar>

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
                <td>{fmtDateTime(row.created_at)}</td>
                <td>{token ? <BookingPicker token={token} onPick={(b) => void onLink(row.id, b)} /> : null}</td>
              </tr>
            ))}
            {!rows.length ? (
              <tr>
                <td colSpan={4} className={styles.emptyCell}>
                  {loading ? "Loading…" : inboxQ ? "No messages match this search." : "No unmatched messages."}
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>
      <Pager meta={rowsMeta} noun="messages" loading={loading} onPage={setInboxPage} />

      <section style={{ display: "grid", gap: 12 }}>
        <h2 style={{ fontSize: 16 }}>Notification log</h2>
        <ListToolbar
          canClear={Boolean(logFilters.q || logFilters.status)}
          onClear={() => {
            setLogFilters({ q: "", status: "" });
            setLogsPage(1);
          }}
        >
          <SearchInput
            value={logFilters.q}
            onChange={(q) => {
              setLogFilters((f) => ({ ...f, q }));
              setLogsPage(1);
            }}
            placeholder="Search event, number, error"
          />
          <FilterSelect
            label="Status"
            allLabel="Any status"
            value={logFilters.status}
            onChange={(status) => {
              setLogFilters((f) => ({ ...f, status }));
              setLogsPage(1);
            }}
            options={["queued", "sent", "delivered", "read", "dry_run", "failed"].map((v) => ({
              value: v,
              label: v.replace("_", " "),
            }))}
          />
        </ListToolbar>
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Event</th>
                <th>To</th>
                <th>Status</th>
                <th>Sent</th>
                <th>Error</th>
              </tr>
            </thead>
            <tbody>
              {logs.map((log) => (
                <tr key={log.id}>
                  <td>{log.event}</td>
                  <td className={styles.mono}>{log.to_phone}</td>
                  <td>{log.status}</td>
                  <td>{fmtDateTime(log.sent_at ?? log.created_at ?? null)}</td>
                  <td className={styles.empty}>{log.error ?? "—"}</td>
                </tr>
              ))}
              {!logs.length ? (
                <tr>
                  <td colSpan={5} className={styles.emptyCell}>
                    No outbound notifications yet.
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
        <Pager meta={logsMeta} noun="notifications" onPage={setLogsPage} />
      </section>
    </div>
  );
}
