import { useCallback, useEffect, useState, type FormEvent } from "react";
import { useNavigate, useParams, useSearchParams } from "react-router-dom";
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
import { EMPTY_META, type PageMeta } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { HistoryTimeline } from "../components/HistoryTimeline";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { ImageGallery } from "../components/ui/ImageGallery";
import { Input } from "../components/ui/Input";
import { FilterSelect, ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { PhotoPicker } from "../components/ui/PhotoPicker";
import { SkeletonRows } from "../components/ui/Skeleton";
import { useToast } from "../components/ui/Toast";
import { fmtDate } from "./billingUi";
import billStyles from "./BillsPage.module.css";
import board from "./CustomersBoard.module.css";
import styles from "./DeliveriesPage.module.css";
import { toUserMessage } from "../api/errors";


const PHOTO_KIND_ORDER = ["customer", "before", "after"] as const;
const PHOTO_KIND_LABEL: Record<(typeof PHOTO_KIND_ORDER)[number], string> = {
  customer: "Customer photos",
  before: "Before fix",
  after: "After fix (proof)",
};

function statusLabel(status: string) {
  return status.replaceAll("_", " ");
}

const COMPLAINT_TABS = [
  { key: "open", label: "Open" },
  { key: "overdue", label: "Past fix-by" },
  { key: "resolved", label: "Resolved" },
  { key: "reopened", label: "Reopened" },
  { key: "closed", label: "Closed" },
  { key: "", label: "All" },
] as const;

const EMPTY_COMPLAINT_FILTERS = { q: "", engineer_id: "", type: "" };

export function ComplaintsPage() {
  const { token, projectId } = useAuth();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const [tab, setTab] = useState<string>(() => {
    const initial = searchParams.get("tab");
    return COMPLAINT_TABS.some((t) => t.key === initial) ? (initial as string) : "open";
  });
  const [filters, setFilters] = useState(EMPTY_COMPLAINT_FILTERS);
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<Complaint[]>([]);
  const [meta, setMeta] = useState<PageMeta>(EMPTY_META);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [masters, setMasters] = useState<ComplaintMasters | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      const res = await fetchComplaints(token, { ...filters, tab, page });
      setRows(res.data);
      setMeta(res.meta);
      setCounts(res.counts);
      setError(null);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load complaints"));
    } finally {
      setLoading(false);
    }
  }, [token, filters, tab, page]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  useEffect(() => {
    if (!token) return;
    setPage(1);
    fetchComplaintMasters(token)
      .then(setMasters)
      .catch(() => undefined);
  }, [token, projectId]);

  function patchFilters(next: Partial<typeof EMPTY_COMPLAINT_FILTERS>) {
    setFilters((prev) => ({ ...prev, ...next }));
    setPage(1);
  }

  const hasFilters = Object.values(filters).some(Boolean);
  const typeOptions = (masters?.types ?? []).map((t) => {
    const name = typeof t === "string" ? t : t.name;
    return { value: name, label: name };
  });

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

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <div className={billStyles.tabs} role="tablist">
        {COMPLAINT_TABS.map((t) => (
          <button
            key={t.key || "all"}
            type="button"
            role="tab"
            aria-selected={tab === t.key}
            className={`${billStyles.tab} ${tab === t.key ? billStyles.tabActive : ""}`}
            onClick={() => {
              setTab(t.key);
              setPage(1);
            }}
          >
            {t.label}
            {t.key ? ` (${counts[t.key] ?? 0})` : ""}
          </button>
        ))}
      </div>

      <ListToolbar canClear={hasFilters} onClear={() => patchFilters(EMPTY_COMPLAINT_FILTERS)}>
        <SearchInput
          value={filters.q}
          onChange={(q) => patchFilters({ q })}
          placeholder="Search ID, customer, mobile, issue"
        />
        <FilterSelect
          label="Engineer"
          allLabel="All engineers"
          value={filters.engineer_id}
          onChange={(engineer_id) => patchFilters({ engineer_id })}
          options={(masters?.engineers ?? []).map((e) => ({ value: String(e.id), label: e.name }))}
        />
        <FilterSelect
          label="Issue type"
          allLabel="All types"
          value={filters.type}
          onChange={(type) => patchFilters({ type })}
          options={typeOptions}
        />
      </ListToolbar>

      {loading && !rows.length ? (
        <SkeletonRows rows={6} cols={8} />
      ) : (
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
                  <td style={{ color: row.is_overdue ? "var(--danger)" : undefined }}>
                    {fmtDate(row.fix_by)}
                  </td>
                  <td>{statusLabel(row.status)}</td>
                </tr>
              ))}
              {!rows.length ? (
                <tr>
                  <td colSpan={8} className={styles.emptyCell}>
                    {hasFilters ? "No complaints match these filters." : "No complaints in this tab."}
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      )}

      <Pager meta={meta} noun="complaints" loading={loading} onPage={setPage} />
    </div>
  );
}

const MAX_PHOTO_BYTES = 10 * 1024 * 1024;

function addDaysIso(days: number): string {
  const d = new Date();
  d.setHours(12, 0, 0, 0);
  d.setDate(d.getDate() + Math.max(1, days));
  return d.toISOString().slice(0, 10);
}

function complaintTypeMeta(
  types: ComplaintMasters["types"],
  name: string,
): { default_sla_days: number; default_priority: string } {
  const row = types.find((t) => (typeof t === "string" ? t : t.name) === name);
  if (!row || typeof row === "string") {
    return { default_sla_days: 3, default_priority: "medium" };
  }
  return {
    default_sla_days: row.default_sla_days ?? 3,
    default_priority: row.default_priority ?? "medium",
  };
}

export function NewComplaintPage() {
  const { token } = useAuth();
  const navigate = useNavigate();
  const [masters, setMasters] = useState<ComplaintMasters | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [photos, setPhotos] = useState<File[]>([]);
  const [form, setForm] = useState({
    booking_id: "",
    customer_name: "",
    customer_mobile: "",
    received_by: "WhatsApp",
    type: "",
    location: "",
    priority: "medium",
    description: "",
    assigned_engineer_id: "",
    fix_by: "",
  });

  useEffect(() => {
    if (!token) return;
    void (async () => {
      const res = await fetchComplaintMasters(token);
      setMasters(res);
      const firstType = res.types[0];
      const typeName = firstType ? (typeof firstType === "string" ? firstType : firstType.name) : "";
      const meta = typeName ? complaintTypeMeta(res.types, typeName) : null;
      setForm((f) => ({
        ...f,
        assigned_engineer_id: res.engineers[0] ? String(res.engineers[0].id) : f.assigned_engineer_id,
        type: typeName || f.type,
        priority: meta?.default_priority ?? f.priority,
        fix_by: meta ? addDaysIso(meta.default_sla_days) : f.fix_by,
      }));
    })();
  }, [token]);

  function onTypeChange(name: string) {
    if (!masters) {
      setForm((f) => ({ ...f, type: name }));
      return;
    }
    const meta = complaintTypeMeta(masters.types, name);
    setForm((f) => ({
      ...f,
      type: name,
      priority: meta.default_priority,
      fix_by: addDaysIso(meta.default_sla_days),
    }));
  }

  function onBooking(id: string) {
    const booking = masters?.bookings.find((b) => String(b.id) === id);
    setForm((f) => ({
      ...f,
      booking_id: id,
      customer_name: booking?.customer_name ?? f.customer_name,
      customer_mobile: booking?.customer_mobile ?? f.customer_mobile,
    }));
  }

  function onPhotos(files: FileList | null) {
    const picked = Array.from(files ?? []);
    const tooBig = picked.filter((f) => f.size > MAX_PHOTO_BYTES);
    const ok = picked.filter((f) => f.size <= MAX_PHOTO_BYTES);
    if (tooBig.length) {
      const names = tooBig.map((f) => f.name).join(", ");
      setError(
        `${names} ${tooBig.length === 1 ? "is" : "are"} over 10 MB and ${tooBig.length === 1 ? "was" : "were"} skipped.`,
      );
    } else {
      setError(null);
    }
    setPhotos((prev) => [...prev, ...ok]);
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    if (!token) return;
    setError(null);
    const fields: Record<string, string | number | null | undefined> = {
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
      assigned_engineer_id: form.assigned_engineer_id ? Number(form.assigned_engineer_id) : null,
      fix_by: form.fix_by,
    };
    const payload = new FormData();
    for (const [key, value] of Object.entries(fields)) {
      if (value !== null && value !== undefined && value !== "") payload.set(key, String(value));
    }
    photos.forEach((file) => payload.append("photos[]", file));

    try {
      const res = await createComplaint(token, payload);
      navigate(`/complaints/${res.data.id}`);
    } catch (err) {
      setError(toUserMessage(err, "Could not create complaint"));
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
            onChange={(e) =>
              setForm({
                ...form,
                customer_mobile: e.target.value.replace(/\D/g, "").slice(0, 10),
              })
            }
            type="tel"
            inputMode="numeric"
            maxLength={10}
            pattern="[0-9]{10}"
            title="10-digit mobile number"
            hint="10-digit mobile number"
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
            <select value={form.type} onChange={(e) => onTypeChange(e.target.value)} required>
              {(masters?.types ?? []).length === 0 ? (
                <option value="">Add complaint types in Settings first</option>
              ) : null}
              {(masters?.types ?? []).map((t) => {
                const name = typeof t === "string" ? t : t.name;
                const sla = typeof t === "string" ? null : t.default_sla_days;
                return (
                  <option key={name} value={name}>
                    {sla != null ? `${name} · ${sla}d SLA` : name}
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
        <PhotoPicker
          label="Photos from the customer (optional)"
          files={photos}
          onAdd={onPhotos}
          onRemove={(i) => setPhotos((prev) => prev.filter((_, j) => j !== i))}
        />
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
      setError(toUserMessage(err, "Failed to load"));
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
      const message = toUserMessage(err, "Could not close");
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
      const message = toUserMessage(err, "Could not reopen");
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

  const photoGroups = PHOTO_KIND_ORDER.map((kind) => ({
    kind,
    label: PHOTO_KIND_LABEL[kind],
    images: (complaint.attachments ?? [])
      .filter((a) => a.kind === kind && Boolean(a.url))
      .map((a) => ({ id: a.id, url: a.url as string, kind: PHOTO_KIND_LABEL[kind] })),
  })).filter((g) => g.images.length > 0);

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
          <h2 style={{ marginTop: 24 }}>Photos</h2>
          {photoGroups.length ? (
            photoGroups.map((g) => (
              <div key={g.kind} style={{ marginTop: 14 }}>
                <p className={styles.lede} style={{ margin: "0 0 8px" }}>
                  {g.label} · {g.images.length}
                </p>
                <ImageGallery images={g.images} />
              </div>
            ))
          ) : (
            <ImageGallery images={[]} emptyLabel="No photos yet. Customer photos and engineer before/after photos appear here." />
          )}
          <h2 style={{ marginTop: 24 }}>Change log</h2>
          <HistoryTimeline module="complaint" id={complaint.id} refreshKey={complaint.status + (complaint.events?.length ?? 0)} />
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
            <strong style={{ color: complaint.is_overdue ? "var(--danger)" : undefined }}>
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
