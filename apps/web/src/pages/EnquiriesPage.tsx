import { useEffect, useState, type FormEvent } from "react";
import { useNavigate } from "react-router-dom";
import {
  addEnquiryNote,
  createEnquiry,
  ENQUIRY_STATUSES,
  fetchEnquiries,
  fetchEnquiry,
  updateEnquiryStatus,
  type Enquiry,
} from "../api/customers";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { Input } from "../components/ui/Input";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";

export function EnquiriesPage() {
  const { token, projectId } = useAuth();
  const navigate = useNavigate();
  const [status, setStatus] = useState("");
  const [rows, setRows] = useState<Enquiry[]>([]);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [selected, setSelected] = useState<Enquiry | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [showCreate, setShowCreate] = useState(false);
  const [saving, setSaving] = useState(false);
  const [lostReason, setLostReason] = useState("");
  const [note, setNote] = useState({ body: "", next_follow_up_at: "", task: "" });
  const [form, setForm] = useState({
    name: "",
    mobile: "",
    looking_for: "2 BHK",
    budget: "",
    interest: "Warm",
    came_through: "",
    notes: "",
    next_follow_up_at: "",
    next_follow_up_task: "",
  });

  async function load() {
    if (!token) return;
    try {
      const res = await fetchEnquiries(token, status || undefined);
      setRows(res.data);
      setCounts(res.counts);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load enquiries");
    }
  }

  useEffect(() => {
    void load();
  }, [token, status, projectId]);

  async function open(row: Enquiry) {
    if (!token) return;
    const res = await fetchEnquiry(token, row.id);
    setSelected(res.data);
    setLostReason("");
    setNote({ body: "", next_follow_up_at: "", task: "" });
  }

  async function onCreate(e: FormEvent) {
    e.preventDefault();
    if (!token) return;
    setSaving(true);
    setError(null);
    try {
      await createEnquiry(token, {
        name: form.name.trim(),
        mobile: form.mobile.trim(),
        looking_for: form.looking_for ? [form.looking_for] : [],
        budget: form.budget || null,
        interest: form.interest || null,
        came_through: form.came_through || null,
        notes: form.notes || null,
        next_follow_up_at: form.next_follow_up_at || null,
        next_follow_up_task: form.next_follow_up_task || null,
      });
      setShowCreate(false);
      setForm({
        name: "",
        mobile: "",
        looking_for: "2 BHK",
        budget: "",
        interest: "Warm",
        came_through: "",
        notes: "",
        next_follow_up_at: "",
        next_follow_up_task: "",
      });
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not create enquiry");
    } finally {
      setSaving(false);
    }
  }

  async function onStatus(next: string) {
    if (!token || !selected) return;
    try {
      const res = await updateEnquiryStatus(token, selected.id, {
        status: next,
        lost_reason: next === "lost" ? lostReason : undefined,
      });
      setSelected(res.data);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not update status");
    }
  }

  async function onNote(e: FormEvent) {
    e.preventDefault();
    if (!token || !selected || !note.body.trim()) return;
    try {
      const res = await addEnquiryNote(token, selected.id, {
        body: note.body.trim(),
        next_follow_up_at: note.next_follow_up_at || null,
        task: note.task || null,
      });
      setSelected(res.data);
      setNote({ body: "", next_follow_up_at: "", task: "" });
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not save note");
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Customers</p>
          <h1 className={styles.title}>Enquiries</h1>
          <p className={styles.lede}>
            Sales & CRM pipeline — create leads, follow up, then book when ready.
          </p>
        </div>
        <Button onClick={() => setShowCreate(true)}>+ New enquiry</Button>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <div className={billStyles.tabs}>
        {(
          [
            { key: "", label: "All", count: counts.all },
            ...ENQUIRY_STATUSES.map((s) => ({
              key: s.key,
              label: s.label,
              count: counts[s.key],
            })),
          ] as const
        ).map((tab) => (
          <button
            key={tab.key || "all"}
            type="button"
            className={`${billStyles.tab} ${status === tab.key ? billStyles.tabActive : ""}`}
            onClick={() => setStatus(tab.key)}
          >
            {tab.label} ({tab.count ?? 0})
          </button>
        ))}
      </div>

      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>Name</th>
              <th>Mobile</th>
              <th>Looking for</th>
              <th>Interest</th>
              <th>Status</th>
              <th>Next follow-up</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.id} onClick={() => void open(row)}>
                <td>{row.name}</td>
                <td>{row.mobile}</td>
                <td>{(row.looking_for ?? []).join(", ") || "—"}</td>
                <td>{row.interest ?? "—"}</td>
                <td>{row.status.replaceAll("_", " ")}</td>
                <td>
                  {row.next_follow_up_at
                    ? new Date(row.next_follow_up_at).toLocaleDateString()
                    : "—"}
                </td>
              </tr>
            ))}
            {!rows.length ? (
              <tr>
                <td colSpan={6} className={styles.emptyCell}>
                  No enquiries yet. Create one from Sales / CRM.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>

      {showCreate ? (
        <div className={styles.drawerBackdrop} onClick={() => setShowCreate(false)}>
          <aside className={styles.drawer} onClick={(e) => e.stopPropagation()}>
            <header className={styles.drawerHeader}>
              <h2>New enquiry</h2>
              <Button variant="ghost" onClick={() => setShowCreate(false)}>
                Close
              </Button>
            </header>
            <form className={billStyles.grid} onSubmit={onCreate}>
              <Input
                label="Name"
                value={form.name}
                onChange={(e) => setForm({ ...form, name: e.target.value })}
                required
              />
              <Input
                label="Mobile"
                value={form.mobile}
                onChange={(e) => setForm({ ...form, mobile: e.target.value })}
                required
              />
              <Input
                label="Looking for"
                value={form.looking_for}
                onChange={(e) => setForm({ ...form, looking_for: e.target.value })}
              />
              <Input
                label="Budget"
                value={form.budget}
                onChange={(e) => setForm({ ...form, budget: e.target.value })}
              />
              <label className={billStyles.field}>
                <span>Interest</span>
                <select
                  value={form.interest}
                  onChange={(e) => setForm({ ...form, interest: e.target.value })}
                >
                  <option>Hot</option>
                  <option>Warm</option>
                  <option>Cold</option>
                </select>
              </label>
              <Input
                label="Came through"
                value={form.came_through}
                onChange={(e) => setForm({ ...form, came_through: e.target.value })}
              />
              <Input
                label="Next follow-up"
                type="date"
                value={form.next_follow_up_at}
                onChange={(e) => setForm({ ...form, next_follow_up_at: e.target.value })}
              />
              <Input
                label="Follow-up task"
                value={form.next_follow_up_task}
                onChange={(e) => setForm({ ...form, next_follow_up_task: e.target.value })}
              />
              <label className={billStyles.field} style={{ gridColumn: "1 / -1" }}>
                <span>Notes</span>
                <textarea
                  rows={3}
                  value={form.notes}
                  onChange={(e) => setForm({ ...form, notes: e.target.value })}
                />
              </label>
              <Button type="submit" disabled={saving}>
                {saving ? "Saving…" : "Create enquiry"}
              </Button>
            </form>
          </aside>
        </div>
      ) : null}

      {selected ? (
        <div className={styles.drawerBackdrop} onClick={() => setSelected(null)}>
          <aside className={styles.drawer} onClick={(e) => e.stopPropagation()}>
            <header className={styles.drawerHeader}>
              <div>
                <p className={styles.eyebrow}>{selected.status.replaceAll("_", " ")}</p>
                <h2>{selected.name}</h2>
              </div>
              <Button variant="ghost" onClick={() => setSelected(null)}>
                Close
              </Button>
            </header>
            <div className={styles.drawerBody}>
              <p>
                <strong>Mobile:</strong> {selected.mobile}
              </p>
              <p>
                <strong>Looking for:</strong> {(selected.looking_for ?? []).join(", ") || "—"}
              </p>
              <p>
                <strong>Budget:</strong> {selected.budget ?? "—"}
              </p>
              <p>
                <strong>Interest:</strong> {selected.interest ?? "—"}
              </p>
              <p>
                <strong>Came through:</strong> {selected.came_through ?? "—"}
              </p>
              {selected.lost_reason ? (
                <p>
                  <strong>Lost reason:</strong> {selected.lost_reason}
                </p>
              ) : null}

              {selected.status !== "booked" && selected.status !== "lost" ? (
                <div className={billStyles.actions}>
                  {ENQUIRY_STATUSES.filter(
                    (s) =>
                      s.key !== "booked" &&
                      s.key !== "lost" &&
                      s.key !== selected.status,
                  ).map((s) => (
                    <Button key={s.key} variant="ghost" onClick={() => void onStatus(s.key)}>
                      → {s.label}
                    </Button>
                  ))}
                </div>
              ) : null}

              {selected.status !== "booked" && selected.status !== "lost" ? (
                <div className={billStyles.grid}>
                  <Input
                    label="Lost reason (required to mark lost)"
                    value={lostReason}
                    onChange={(e) => setLostReason(e.target.value)}
                  />
                  <div style={{ alignSelf: "end" }}>
                    <Button
                      variant="ghost"
                      disabled={!lostReason.trim()}
                      onClick={() => void onStatus("lost")}
                    >
                      Mark lost
                    </Button>
                  </div>
                </div>
              ) : null}

              {selected.status !== "lost" && selected.status !== "booked" ? (
                <div className={billStyles.actions}>
                  <Button
                    onClick={() =>
                      navigate(`/customers/bookings/new?enquiry_id=${selected.id}`)
                    }
                  >
                    Create booking
                  </Button>
                </div>
              ) : null}

              <form className={billStyles.grid} onSubmit={onNote}>
                <label className={billStyles.field} style={{ gridColumn: "1 / -1" }}>
                  <span>Note / call log</span>
                  <textarea
                    rows={2}
                    value={note.body}
                    onChange={(e) => setNote({ ...note, body: e.target.value })}
                    required
                  />
                </label>
                <Input
                  label="Next follow-up"
                  type="date"
                  value={note.next_follow_up_at}
                  onChange={(e) => setNote({ ...note, next_follow_up_at: e.target.value })}
                />
                <Input
                  label="Task"
                  value={note.task}
                  onChange={(e) => setNote({ ...note, task: e.target.value })}
                />
                <Button type="submit">Save note</Button>
              </form>

              {(selected.activities ?? []).map((a) => (
                <div key={a.id} className={styles.proof}>
                  <span>
                    {a.user} · {a.type}
                  </span>
                  <span>{a.body}</span>
                </div>
              ))}
            </div>
          </aside>
        </div>
      ) : null}
    </div>
  );
}
