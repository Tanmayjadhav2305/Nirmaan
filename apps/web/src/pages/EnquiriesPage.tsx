import { useCallback, useEffect, useState, type FormEvent } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import {
  addEnquiryNote,
  clearEnquiryFollowUp,
  createEnquiry,
  ENQUIRY_STATUSES,
  fetchEnquiries,
  fetchEnquiry,
  enquiryStatusLabel,
  fetchFlats,
  updateEnquiryStatus,
  type Enquiry,
} from "../api/customers";
import { EMPTY_META, type PageMeta } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { Input } from "../components/ui/Input";
import { FilterSelect, ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { PhoneInput } from "../components/ui/PhoneInput";
import { ReasonDialog } from "../components/ui/ReasonDialog";
import { SkeletonRows } from "../components/ui/Skeleton";
import { isValidMobile } from "../lib/phone";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";
import { toUserMessage } from "../api/errors";

import {
  enquiryActivityTitle,
  enquiryActivityWhen,
  formatEnquiryActivityBody,
} from "./enquiryActivity";

const EMPTY_ENQUIRY_FILTERS = { q: "", interest: "", came_through: "" };

export function EnquiriesPage() {
  const { token, projectId } = useAuth();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const [status, setStatus] = useState("");
  const [filters, setFilters] = useState(EMPTY_ENQUIRY_FILTERS);
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<Enquiry[]>([]);
  const [meta, setMeta] = useState<PageMeta>(EMPTY_META);
  const [sources, setSources] = useState<string[]>([]);
  const [loading, setLoading] = useState(true);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [selected, setSelected] = useState<Enquiry | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [showCreate, setShowCreate] = useState(false);
  const [saving, setSaving] = useState(false);
  const [lostReason, setLostReason] = useState("");
  const [clearOpen, setClearOpen] = useState(false);
  const [note, setNote] = useState({ body: "", next_follow_up_at: "", task: "" });
  const allowedStatuses = selected?.allowed_statuses ?? [];
  const [configurations, setConfigurations] = useState<string[]>([]);
  const [configsLoading, setConfigsLoading] = useState(false);
  const emptyForm = {
    name: "",
    mobile: "",
    looking_for: "",
    budget: "",
    interest: "",
    came_through: "",
    notes: "",
    next_follow_up_at: "",
    next_follow_up_task: "",
  };
  const [form, setForm] = useState(emptyForm);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      const res = await fetchEnquiries(token, { ...filters, status: status || undefined, page });
      setRows(res.data);
      setMeta(res.meta);
      setCounts(res.counts);
      setSources(res.sources);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load enquiries"));
    } finally {
      setLoading(false);
    }
  }, [token, filters, status, page]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  useEffect(() => {
    setPage(1);
    setSelected(null);
  }, [projectId]);

  useEffect(() => {
    const id = Number(searchParams.get("id"));
    if (!token || !id) return;
    void fetchEnquiry(token, id)
      .then((res) => {
        setSelected(res.data);
        setLostReason("");
        setNote({ body: "", next_follow_up_at: "", task: "" });
      })
      .catch(() => undefined);
  }, [token, searchParams]);

  function patchFilters(next: Partial<typeof EMPTY_ENQUIRY_FILTERS>) {
    setFilters((prev) => ({ ...prev, ...next }));
    setPage(1);
  }

  const hasFilters = Object.values(filters).some(Boolean);

  async function openCreate() {
    setShowCreate(true);
    setForm(emptyForm);
    if (!token) return;
    setConfigsLoading(true);
    try {
      const res = await fetchFlats(token);
      const configs = [...(res.configurations ?? [])].sort((a, b) => {
        const na = Number.parseInt(a, 10);
        const nb = Number.parseInt(b, 10);
        if (!Number.isNaN(na) && !Number.isNaN(nb) && na !== nb) return na - nb;
        return a.localeCompare(b);
      });
      setConfigurations(configs);
      setForm((prev) => ({ ...prev, looking_for: "" }));
    } catch {
      setConfigurations([]);
    } finally {
      setConfigsLoading(false);
    }
  }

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
    if (!isValidMobile(form.mobile, { required: true })) {
      setError("Enter a valid 10-digit mobile number.");
      return;
    }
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
      setForm(emptyForm);
      await load();
    } catch (err) {
      setError(toUserMessage(err, "Could not create enquiry"));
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
      setError(toUserMessage(err, "Could not update status"));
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
      setError(toUserMessage(err, "Could not save note"));
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Customers</p>
          <h1 className={styles.title}>Enquiries</h1>
        </div>
        <Button onClick={() => void openCreate()}>+ New enquiry</Button>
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
            onClick={() => {
              setStatus(tab.key);
              setPage(1);
            }}
          >
            {tab.label} ({tab.count ?? 0})
          </button>
        ))}
      </div>

      <ListToolbar canClear={hasFilters} onClear={() => patchFilters(EMPTY_ENQUIRY_FILTERS)}>
        <SearchInput value={filters.q} onChange={(q) => patchFilters({ q })} placeholder="Search name, mobile, notes" />
        <FilterSelect
          label="Interest"
          allLabel="Any interest"
          value={filters.interest}
          onChange={(interest) => patchFilters({ interest })}
          options={["Hot", "Warm", "Cold"].map((v) => ({ value: v, label: v }))}
        />
        <FilterSelect
          label="Came through"
          allLabel="Any source"
          value={filters.came_through}
          onChange={(came_through) => patchFilters({ came_through })}
          options={sources.map((v) => ({ value: v, label: v }))}
        />
      </ListToolbar>

      {loading && !rows.length ? <SkeletonRows rows={6} cols={6} /> : null}

      <div className={styles.tableWrap} hidden={loading && !rows.length}>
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
                <td>{enquiryStatusLabel(row.status)}</td>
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
                  {hasFilters || status
                    ? "No enquiries match these filters."
                    : "No enquiries yet."}
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>

      <Pager meta={meta} noun="enquiries" loading={loading} onPage={setPage} />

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
              <PhoneInput
                label="Mobile"
                value={form.mobile}
                onChange={(mobile) => setForm({ ...form, mobile })}
                required
              />

              <fieldset className={styles.choiceField}>
                <legend>Looking for</legend>
                {configsLoading ? (
                  <p className={styles.choiceHint}>Loading…</p>
                ) : configurations.length === 0 ? (
                  <p className={styles.choiceHint}>
                    No flat types yet.
                  </p>
                ) : (
                  <div className={styles.choiceRow} role="radiogroup" aria-label="Looking for">
                    {configurations.map((config) => (
                      <label key={config} className={styles.choice}>
                        <input
                          type="radio"
                          name="looking_for"
                          value={config}
                          checked={form.looking_for === config}
                          onChange={() => setForm({ ...form, looking_for: config })}
                          required
                        />
                        {config}
                      </label>
                    ))}
                  </div>
                )}
              </fieldset>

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
                  <option value="">Select</option>
                  <option value="Hot">Hot</option>
                  <option value="Warm">Warm</option>
                  <option value="Cold">Cold</option>
                </select>
              </label>
              <Input
                label="Came through"
                value={form.came_through}
                onChange={(e) => setForm({ ...form, came_through: e.target.value })}
              />
              <label className={billStyles.field} style={{ gridColumn: "1 / -1" }}>
                <span>Notes</span>
                <textarea
                  rows={3}
                  value={form.notes}
                  onChange={(e) => setForm({ ...form, notes: e.target.value })}
                />
              </label>

              <div className={`${styles.formSection} ${styles.formSectionOptional}`}>
                <div className={styles.formSectionHead}>
                  <strong>Follow-up</strong>
                </div>
                <div className={billStyles.grid}>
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
                    disabled={!form.next_follow_up_at}
                  />
                </div>
              </div>

              <Button type="submit" disabled={saving || (!configsLoading && configurations.length > 0 && !form.looking_for)}>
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
                <p className={styles.eyebrow}>{enquiryStatusLabel(selected.status)}</p>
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

              {selected.status === "booked" && selected.booking_id ? (
                <div className={billStyles.actions}>
                  <Button onClick={() => navigate(`/customers/bookings/${selected.booking_id}`)}>
                    Open booking
                  </Button>
                </div>
              ) : null}

              {allowedStatuses.some((s) => s !== "lost") ? (
                <div className={billStyles.actions}>
                  {ENQUIRY_STATUSES.filter(
                    (s) => s.key !== "lost" && allowedStatuses.includes(s.key),
                  ).map((s) => (
                    <Button key={s.key} variant="ghost" onClick={() => void onStatus(s.key)}>
                      {selected.status === "lost" ? `Reopen as ${s.label}` : s.label}
                    </Button>
                  ))}
                </div>
              ) : null}

              {allowedStatuses.includes("lost") ? (
                <div className={billStyles.grid}>
                  <Input
                    label="Reason"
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

              {selected.next_follow_up_at ? (
                <div className={styles.followUpBanner}>
                  <div>
                    <strong>Next follow-up</strong>
                    <p>
                      {new Date(selected.next_follow_up_at).toLocaleDateString("en-IN", {
                        day: "numeric",
                        month: "short",
                        year: "numeric",
                      })}
                      {selected.next_follow_up_task ? ` · ${selected.next_follow_up_task}` : ""}
                    </p>
                  </div>
                  <Button variant="ghost" onClick={() => setClearOpen(true)}>
                    Clear
                  </Button>
                </div>
              ) : (
                <p className={styles.followUpEmpty}>No follow-up scheduled.</p>
              )}

              <form className={`${billStyles.grid} ${styles.activityComposer}`} onSubmit={onNote}>
                <div className={styles.formSectionHead} style={{ gridColumn: "1 / -1" }}>
                  <strong>Add note</strong>
                </div>
                <label className={billStyles.field} style={{ gridColumn: "1 / -1" }}>
                  <span>Note</span>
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
                  label="Follow-up task"
                  value={note.task}
                  onChange={(e) => setNote({ ...note, task: e.target.value })}
                  disabled={!note.next_follow_up_at && !selected.next_follow_up_at}
                />
                <Button type="submit">Save note</Button>
              </form>

              {clearOpen ? (
                <ReasonDialog
                  title="Clear follow-up"
                  description="This follow-up will no longer appear on the board."
                  confirmLabel="Clear follow-up"
                  onClose={() => setClearOpen(false)}
                  onConfirm={async (reason) => {
                    if (!token) return;
                    try {
                      const res = await clearEnquiryFollowUp(token, selected.id, reason);
                      setSelected(res.data);
                      await load();
                    } catch (err) {
                      setError(toUserMessage(err, "Could not clear follow-up"));
                    } finally {
                      setClearOpen(false);
                    }
                  }}
                />
              ) : null}

              <section className={styles.activitySection}>
                <div className={styles.formSectionHead}>
                  <strong>Activities</strong>
                </div>
                {(selected.activities ?? []).length ? (
                  <ol className={styles.activityList}>
                    {(selected.activities ?? []).map((a) => {
                      const summary = formatEnquiryActivityBody(a.type, a.body);
                      return (
                        <li key={a.id} className={styles.activityItem} data-type={a.type}>
                          <span className={styles.activityDot} aria-hidden="true" />
                          <div className={styles.activityBody}>
                            <div className={styles.activityHead}>
                              <strong>{enquiryActivityTitle(a.type)}</strong>
                              <span>
                                {a.user ?? "Sales"} · {enquiryActivityWhen(a.created_at)}
                              </span>
                            </div>
                            {summary ? <p>{summary}</p> : null}
                          </div>
                        </li>
                      );
                    })}
                  </ol>
                ) : (
                  <p className={styles.empty}>No activity yet.</p>
                )}
              </section>
            </div>
          </aside>
        </div>
      ) : null}
    </div>
  );
}
