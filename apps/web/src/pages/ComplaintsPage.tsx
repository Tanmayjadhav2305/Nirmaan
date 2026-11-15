import { useEffect, useState, type FormEvent } from "react";
import { useNavigate, useParams } from "react-router-dom";
import {
  closeComplaint,
  createComplaint,
  fetchComplaint,
  fetchComplaintMasters,
  fetchComplaints,
  reopenComplaint,
  type Complaint,
  type ComplaintMasters,
} from "../api/complaints";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { ImageGallery } from "../components/ui/ImageGallery";
import { Input } from "../components/ui/Input";
import { useToast } from "../components/ui/Toast";
import billStyles from "./BillsPage.module.css";
import board from "./CustomersBoard.module.css";
import styles from "./DeliveriesPage.module.css";

function statusLabel(status: string) {
  return status.replaceAll("_", " ");
}

export function ComplaintsPage() {
  const { token, projectId } = useAuth();
  const navigate = useNavigate();
  const [tab, setTab] = useState("open");
  const [q, setQ] = useState("");
  const [rows, setRows] = useState<Complaint[]>([]);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [error, setError] = useState<string | null>(null);

  async function load() {
    if (!token) return;
    try {
      const res = await fetchComplaints(token, tab, q || undefined);
      setRows(res.data);
      setCounts(res.counts);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load complaints");
    }
  }

  useEffect(() => {
    void load();
  }, [token, tab, projectId]);

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>After-sales</p>
          <h1 className={styles.title}>Complaints</h1>
          <p className={styles.lede}>
            {counts.overdue ?? 0} past fix-by · {counts.open ?? 0} open
          </p>
        </div>
        <Button onClick={() => navigate("/complaints/new")}>+ New complaint</Button>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}

      <div className={styles.toolbar}>
        <div className={billStyles.tabs}>
          {(
            [
              { key: "open", label: "Open" },
              { key: "resolved", label: "Resolved" },
              { key: "closed", label: "Closed" },
              { key: "reopened", label: "Reopened" },
            ] as const
          ).map((t) => (
            <button
              key={t.key}
              type="button"
              className={`${billStyles.tab} ${tab === t.key ? billStyles.tabActive : ""}`}
              onClick={() => setTab(t.key)}
            >
              {t.label} {counts[t.key] ?? 0}
            </button>
          ))}
        </div>
        <div className={styles.search}>
          <Input
            label="Search"
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder="ID, customer, issue"
          />
          <Button variant="secondary" onClick={() => void load()}>
            Search
          </Button>
        </div>
      </div>

      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>ID</th>
              <th>Flat</th>
              <th>Customer</th>
              <th>Issue</th>
              <th>With</th>
              <th>Age</th>
              <th>Fix by</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr
                key={row.id}
                style={{ cursor: "pointer" }}
                onClick={() => navigate(`/complaints/${row.id}`)}
              >
                <td className={styles.mono}>
                  {row.number}
                  {row.reopen_count > 0 ? ` · R${row.reopen_count}` : ""}
                </td>
                <td>{row.flat?.label ?? "—"}</td>
                <td>{row.customer_name}</td>
                <td>
                  {row.type}
                  <div className={styles.empty}>{row.location}</div>
                </td>
                <td>{row.engineer?.name ?? "Unassigned"}</td>
                <td>{row.age_days ?? 0}d</td>
                <td style={{ color: row.is_overdue ? "#f87171" : undefined }}>
                  {row.fix_by}
                </td>
                <td>{statusLabel(row.status)}</td>
              </tr>
            ))}
            {!rows.length ? (
              <tr>
                <td colSpan={8} className={styles.emptyCell}>
                  No complaints in this tab.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>
    </div>
  );
}

export function NewComplaintPage() {
  const { token } = useAuth();
  const navigate = useNavigate();
  const [masters, setMasters] = useState<ComplaintMasters | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [form, setForm] = useState({
    booking_id: "",
    customer_name: "",
    customer_mobile: "",
    received_by: "WhatsApp",
    type: "Leakage",
    location: "",
    priority: "medium",
    description: "",
    assigned_engineer_id: "",
    fix_by: new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10),
  });

  useEffect(() => {
    if (!token) return;
    void (async () => {
      const res = await fetchComplaintMasters(token);
      setMasters(res);
      if (res.engineers[0]) {
        setForm((f) => ({ ...f, assigned_engineer_id: String(res.engineers[0].id) }));
      }
    })();
  }, [token]);

  function onBooking(id: string) {
    const booking = masters?.bookings.find((b) => String(b.id) === id);
    setForm((f) => ({
      ...f,
      booking_id: id,
      customer_name: booking?.customer_name ?? f.customer_name,
      customer_mobile: booking?.customer_mobile ?? f.customer_mobile,
    }));
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    if (!token) return;
    setError(null);
    try {
      const res = await createComplaint(token, {
        booking_id: form.booking_id ? Number(form.booking_id) : null,
        flat_id: form.booking_id
          ? masters?.bookings.find((b) => String(b.id) === form.booking_id)?.flat_id
          : null,
        customer_name: form.customer_name,
        customer_mobile: form.customer_mobile || null,
        received_by: form.received_by,
        type: form.type,
        location: form.location || null,
        priority: form.priority,
        description: form.description,
        assigned_engineer_id: form.assigned_engineer_id
          ? Number(form.assigned_engineer_id)
          : null,
        fix_by: form.fix_by,
      });
      navigate(`/complaints/${res.data.id}`);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not create complaint");
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Complaints</p>
          <h1 className={styles.title}>New complaint</h1>
        </div>
        <Button variant="ghost" onClick={() => navigate("/complaints")}>
          Back
        </Button>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}

      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <div className={billStyles.grid}>
          <label className={billStyles.field}>
            <span>Customer (booked)</span>
            <select
              value={form.booking_id}
              onChange={(e) => onBooking(e.target.value)}
              required
            >
              <option value="">Select booking</option>
              {(masters?.bookings ?? []).map((b) => (
                <option key={b.id} value={b.id}>
                  {b.customer_name} · {b.flat_label}
                </option>
              ))}
            </select>
          </label>
          <Input
            label="Customer name"
            value={form.customer_name}
            onChange={(e) => setForm({ ...form, customer_name: e.target.value })}
            required
          />
          <Input
            label="Mobile"
            value={form.customer_mobile}
            onChange={(e) => setForm({ ...form, customer_mobile: e.target.value })}
          />
          <label className={billStyles.field}>
            <span>Received by</span>
            <select
              value={form.received_by}
              onChange={(e) => setForm({ ...form, received_by: e.target.value })}
            >
              {(masters?.received_by ?? ["WhatsApp"]).map((r) => (
                <option key={r} value={r}>
                  {r}
                </option>
              ))}
            </select>
          </label>
          <label className={billStyles.field}>
            <span>Type</span>
            <select
              value={form.type}
              onChange={(e) => setForm({ ...form, type: e.target.value })}
            >
              {(masters?.types ?? []).map((t) => {
                const name = typeof t === "string" ? t : t.name;
                return (
                  <option key={name} value={name}>
                    {name}
                  </option>
                );
              })}
            </select>
          </label>
          <label className={billStyles.field}>
            <span>Priority</span>
            <select
              value={form.priority}
              onChange={(e) => setForm({ ...form, priority: e.target.value })}
            >
              {(masters?.priorities ?? []).map((p) => (
                <option key={p} value={p}>
                  {p}
                </option>
              ))}
            </select>
          </label>
          <Input
            label="Where"
            value={form.location}
            onChange={(e) => setForm({ ...form, location: e.target.value })}
          />
          <Input
            label="Fix by"
            type="date"
            value={form.fix_by}
            onChange={(e) => setForm({ ...form, fix_by: e.target.value })}
            required
          />
          <label className={billStyles.field}>
            <span>Assign to</span>
            <select
              value={form.assigned_engineer_id}
              onChange={(e) =>
                setForm({ ...form, assigned_engineer_id: e.target.value })
              }
            >
              <option value="">Unassigned</option>
              {(masters?.engineers ?? []).map((e) => (
                <option key={e.id} value={e.id}>
                  {e.name}
                </option>
              ))}
            </select>
          </label>
        </div>
        <label className={billStyles.field}>
          <span>What the customer said</span>
          <textarea
            rows={4}
            value={form.description}
            onChange={(e) => setForm({ ...form, description: e.target.value })}
            required
          />
        </label>
        <Button type="submit">Create and assign</Button>
      </form>
    </div>
  );
}

export function ComplaintDetailPage() {
  const { token } = useAuth();
  const toast = useToast();
  const { id } = useParams();
  const navigate = useNavigate();
  const [complaint, setComplaint] = useState<Complaint | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [reopen, setReopen] = useState({
    reason: "Not fixed — customer called again",
    fix_by: new Date(Date.now() + 3 * 86400000).toISOString().slice(0, 10),
  });

  async function load() {
    if (!token || !id) return;
    try {
      const res = await fetchComplaint(token, Number(id));
      setComplaint(res.data);
      setError(null);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load");
    }
  }

  useEffect(() => {
    void load();
  }, [token, id]);

  async function onClose() {
    if (!token || !complaint) return;
    setBusy(true);
    try {
      const res = await closeComplaint(token, complaint.id);
      setComplaint(res.data);
      toast.success("Complaint closed");
    } catch (err) {
      const message = err instanceof Error ? err.message : "Could not close";
      setError(message);
      toast.error(message);
    } finally {
      setBusy(false);
    }
  }

  async function onReopen(e: FormEvent) {
    e.preventDefault();
    if (!token || !complaint) return;
    setBusy(true);
    try {
      const res = await reopenComplaint(token, complaint.id, {
        reason: reopen.reason,
        fix_by: reopen.fix_by,
        assigned_engineer_id: complaint.engineer?.id ?? null,
      });
      setComplaint(res.data);
      toast.info("Complaint reopened");
    } catch (err) {
      const message = err instanceof Error ? err.message : "Could not reopen";
      setError(message);
      toast.error(message);
    } finally {
      setBusy(false);
    }
  }

  if (!complaint) {
    return (
      <div className={styles.page}>
        {error ? <ErrorBanner message={error} /> : <p className={styles.lede}>Loading…</p>}
      </div>
    );
  }

  const proofImages = (complaint.attachments ?? [])
    .filter((a) => Boolean(a.url))
    .map((a) => ({
      id: a.id,
      url: a.url as string,
      kind: a.kind,
    }));

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Complaints</p>
          <h1 className={styles.title}>
            {complaint.number}
            {complaint.reopen_count > 0 ? ` · Reopened ${complaint.reopen_count}x` : ""}
          </h1>
          <p className={styles.lede}>
            {complaint.type} · {complaint.flat?.label} · {statusLabel(complaint.status)}
          </p>
        </div>
        <Button variant="ghost" onClick={() => navigate("/complaints")}>
          Back
        </Button>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <div className={board.detailLayout}>
        <section className={board.panel}>
          <h2>Timeline</h2>
          <p style={{ margin: 0 }}>{complaint.description}</p>
          <div className={board.timeline}>
            {(complaint.events ?? []).map((ev) => (
              <article key={ev.id} className={board.timelineItem}>
                <div className={board.timelineMeta}>
                  <span>
                    {ev.type} · {ev.user ?? "System"}
                  </span>
                  <span>
                    {ev.created_at ? new Date(ev.created_at).toLocaleString() : ""}
                  </span>
                </div>
                <p style={{ margin: 0 }}>{ev.body}</p>
              </article>
            ))}
          </div>
          <h2 style={{ marginTop: 24 }}>Proof photos</h2>
          <ImageGallery images={proofImages} emptyLabel="No proof photos yet. Engineer uploads after fix." />
        </section>

        <aside className={board.panel}>
          <h2>Ownership</h2>
          <div className={board.meta}>
            <span>Customer</span>
            <strong>{complaint.customer_name}</strong>
          </div>
          <div className={board.meta}>
            <span>Engineer</span>
            <strong>{complaint.engineer?.name ?? "—"}</strong>
          </div>
          <div className={board.meta}>
            <span>Labour</span>
            <strong>{complaint.labour?.name ?? "—"}</strong>
          </div>
          <div className={board.meta}>
            <span>Fix by</span>
            <strong style={{ color: complaint.is_overdue ? "#f87171" : undefined }}>
              {complaint.fix_by}
            </strong>
          </div>
          {complaint.resolution_notes ? (
            <div className={board.meta}>
              <span>Resolution</span>
              <strong>{complaint.resolution_notes}</strong>
            </div>
          ) : null}

          {complaint.status === "resolved_to_verify" ? (
            <div className={board.actions}>
              <Button onClick={() => void onClose()} loading={busy}>
                Customer confirmed, close
              </Button>
            </div>
          ) : complaint.status !== "closed" ? (
            <p style={{ color: "var(--text-muted)", fontSize: 13, margin: 0 }}>
              Close is available after the engineer marks this resolved with proof.
            </p>
          ) : null}

          {complaint.status === "resolved_to_verify" || complaint.status === "closed" ? (
            <form onSubmit={onReopen} className={billStyles.grid}>
              <Input
                label="Reopen reason"
                value={reopen.reason}
                onChange={(e) => setReopen({ ...reopen, reason: e.target.value })}
                required
              />
              <Input
                label="New fix by"
                type="date"
                value={reopen.fix_by}
                onChange={(e) => setReopen({ ...reopen, fix_by: e.target.value })}
                required
              />
              <Button type="submit" variant="danger" loading={busy}>
                Not fixed, reopen
              </Button>
            </form>
          ) : null}
        </aside>
      </div>
    </div>
  );
}
