import { useCallback, useEffect, useState } from "react";
import { useSearchParams } from "react-router-dom";
import {
  downloadRegister,
  fetchRegister,
  type RegisterFilters,
  type RegisterPayload,
  type RegisterRow,
} from "../api/expenseRegister";
import { toUserMessage } from "../api/errors";
import { EMPTY_META } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { HistoryTimeline } from "../components/HistoryTimeline";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { ImageGallery } from "../components/ui/ImageGallery";
import {
  FilterDate,
  FilterSelect,
  ListToolbar,
  Pager,
  SearchInput,
} from "../components/ui/ListControls";
import { SkeletonRows } from "../components/ui/Skeleton";
import { useToast } from "../components/ui/Toast";
import { fmtDate, fmtDateTime, money, todayIso } from "./billingUi";
import fields from "./ExpensesPage.module.css";
import x from "./ExpenseRegisterPage.module.css";
import styles from "./DeliveriesPage.module.css";
import s from "./SupplierBilling.module.css";

type Filters = {
  project_ids: string[];
  kind: string;
  status: string;
  category: string;
  supplier_id: string;
  added_by: string;
  added_by_role: string;
  from: string;
  to: string;
  /** Start year of the chosen financial year, e.g. "2026" for FY 2026–27. */
  fy: string;
  /** "q1".."q4" or "m0".."m11" (m0 = April); only meaningful with a financial year. */
  period: string;
  q: string;
};

const EMPTY: Filters = {
  project_ids: [],
  kind: "",
  status: "counted",
  category: "",
  supplier_id: "",
  added_by: "",
  added_by_role: "",
  from: "",
  to: "",
  fy: "",
  period: "",
  q: "",
};

const STATUS_OPTIONS = [
  { value: "counted", label: "Counted as expense" },
  { value: "waiting", label: "Waiting for approval" },
  { value: "rejected", label: "Rejected / sent back" },
  { value: "closed", label: "Withdrawn / cancelled" },
  { value: "all", label: "Everything" },
];

const CHIP: Record<RegisterRow["status"], string> = {
  counted: s.chipApproved,
  waiting: s.chipPending,
  rejected: s.chipSentBack,
  closed: s.chipMuted,
};

function iso(d: Date) {
  const local = new Date(d.getTime() - d.getTimezoneOffset() * 60_000);
  return local.toISOString().slice(0, 10);
}

/** Date shortcuts. The financial year runs April to March. */
function presets(): Array<{ key: string; label: string; from: string; to: string }> {
  const now = new Date();
  const y = now.getFullYear();
  const m = now.getMonth();
  const quarterStart = new Date(y, Math.floor(m / 3) * 3, 1);
  const fyStartYear = m >= 3 ? y : y - 1;
  return [
    { key: "month", label: "This month", from: iso(new Date(y, m, 1)), to: todayIso() },
    {
      key: "last",
      label: "Last month",
      from: iso(new Date(y, m - 1, 1)),
      to: iso(new Date(y, m, 0)),
    },
    { key: "quarter", label: "This quarter", from: iso(quarterStart), to: todayIso() },
    { key: "fy", label: "This financial year", from: iso(new Date(fyStartYear, 3, 1)), to: todayIso() },
  ];
}

const MONTHS = [
  "January",
  "February",
  "March",
  "April",
  "May",
  "June",
  "July",
  "August",
  "September",
  "October",
  "November",
  "December",
];

/** Financial years (April to March), newest first: the current one and the five before it. */
function fyOptions(): Array<{ value: string; label: string }> {
  const now = new Date();
  const current = now.getMonth() >= 3 ? now.getFullYear() : now.getFullYear() - 1;
  return Array.from({ length: 6 }, (_, i) => {
    const start = current - i;
    return { value: String(start), label: `FY ${start}–${String(start + 1).slice(2)}` };
  });
}

/** Month `i` of the financial year (0 = April, 11 = March) as a calendar year and month. */
function fyMonth(fyStart: number, i: number) {
  const cal = 3 + i;
  return { year: fyStart + (cal >= 12 ? 1 : 0), month: cal % 12 };
}

function periodOptions(fy: string): Array<{ value: string; label: string }> {
  const start = Number(fy);
  const quarters = ["Apr–Jun", "Jul–Sep", "Oct–Dec", "Jan–Mar"].map((span, i) => ({
    value: `q${i + 1}`,
    label: `Q${i + 1} (${span})`,
  }));
  const months = Array.from({ length: 12 }, (_, i) => {
    const { year, month } = fyMonth(start, i);
    return { value: `m${i}`, label: `${MONTHS[month]} ${year}` };
  });
  return [...quarters, ...months];
}

/** From/to dates for a financial year and (optionally) a quarter or month within it. */
function periodRange(fy: string, period: string): { from: string; to: string } {
  if (!fy) return { from: "", to: "" };
  const start = Number(fy);
  let first = 0;
  let last = 11;
  if (period.startsWith("q")) {
    first = (Number(period.slice(1)) - 1) * 3;
    last = first + 2;
  } else if (period.startsWith("m")) {
    first = last = Number(period.slice(1));
  }
  const a = fyMonth(start, first);
  const b = fyMonth(start, last);
  return {
    from: iso(new Date(a.year, a.month, 1)),
    to: iso(new Date(b.year, b.month + 1, 0)),
  };
}

function errorText(err: unknown, fallback: string) {
  return toUserMessage(err, fallback);
}

function toApi(f: Filters, page?: number): RegisterFilters {
  return {
    project_ids: f.project_ids.join(","),
    kind: f.kind,
    status: f.status,
    category: f.category,
    supplier_id: f.supplier_id,
    added_by: f.added_by,
    added_by_role: f.added_by_role,
    from: f.from,
    to: f.to,
    q: f.q,
    page,
  };
}

export function ExpenseRegisterPage() {
  const { token, user } = useAuth();
  const toast = useToast();
  const [searchParams] = useSearchParams();
  const [filters, setFilters] = useState<Filters>(() => ({
    ...EMPTY,
    status: STATUS_OPTIONS.some((o) => o.value === searchParams.get("status"))
      ? (searchParams.get("status") as string)
      : "counted",
  }));
  const [page, setPage] = useState(1);
  const [data, setData] = useState<RegisterPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [exporting, setExporting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [open, setOpen] = useState<RegisterRow | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      setData(await fetchRegister(token, toApi(filters, page)));
      setError(null);
    } catch (err) {
      setError(errorText(err, "Failed to load the register"));
    } finally {
      setLoading(false);
    }
  }, [token, filters, page]);

  useEffect(() => {
    void load();
  }, [load]);

  function patch(next: Partial<Filters>) {
    setFilters((prev) => ({ ...prev, ...next }));
    setPage(1);
  }

  async function onExport() {
    setExporting(true);
    try {
      await downloadRegister(toApi(filters));
      toast.success("Download started");
    } catch (err) {
      setError(errorText(err, "Could not download"));
    } finally {
      setExporting(false);
    }
  }

  const projects = data?.filters.projects ?? [];
  const projectName = (id: number) =>
    projects.find((p) => p.id === id)?.name ?? user?.projects.find((p) => p.id === id)?.name ?? "—";
  const multiProject = projects.length > 1;
  const rows = data?.data ?? [];
  const totals = data?.totals;
  const hasFilters = JSON.stringify(filters) !== JSON.stringify(EMPTY);
  const activePreset = presets().find((p) => p.from === filters.from && p.to === filters.to)?.key;
  const showWaiting = filters.status === "all" || filters.status === "waiting";
  const maxProject = Math.max(1, ...(data?.by_project ?? []).map((p) => p.total));
  const maxCategory = Math.max(1, ...(data?.by_category ?? []).map((c) => c.amount));

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Expenses</p>
          <h1 className={styles.title}>Expense register</h1>
          <p className={styles.lede}>
            Billed deliveries, earlier supplier bills, and additional site expenses in one place, across{" "}
            {multiProject ? "your projects" : "the project"}. Ticked deliveries, approved bills, and
            verified expenses count toward totals. Materials are grouped by name.
          </p>
        </div>
        <div className={x.headerActions}>
          <Button onClick={() => void onExport()} loading={exporting} disabled={!rows.length && !loading}>
            Download CSV
          </Button>
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <section className={fields.summary}>
        <div className={fields.summaryItem}>
          <span>Total expense</span>
          <strong>{money(totals?.counted ?? 0)}</strong>
          <span>{totals?.rows ?? 0} entries shown</span>
        </div>
        <div className={fields.summaryItem}>
          <span>Materials</span>
          <strong>{money(totals?.bills ?? 0)}</strong>
        </div>
        <div className={fields.summaryItem}>
          <span>Additional expenses</span>
          <strong>{money(totals?.additional ?? 0)}</strong>
        </div>
        {showWaiting ? (
          <div className={fields.summaryItem}>
            <span>Waiting for approval</span>
            <strong>{money(totals?.waiting ?? 0)}</strong>
          </div>
        ) : null}
      </section>

      <ListToolbar canClear={hasFilters} onClear={() => patch({ ...EMPTY })}>
        <SearchInput
          value={filters.q}
          onChange={(q) => patch({ q })}
          placeholder="Search reference, supplier, title, person"
        />
        {multiProject ? (
          <ProjectPicker
            projects={projects}
            selected={filters.project_ids}
            onChange={(project_ids) => patch({ project_ids })}
          />
        ) : null}
        <FilterSelect
          label="Type"
          allLabel="All types"
          value={filters.kind}
          onChange={(kind) => patch({ kind })}
          options={[
            { value: "delivery", label: "Billed deliveries" },
            { value: "bill", label: "Supplier bills" },
            { value: "expense", label: "Additional expenses" },
          ]}
        />
        <FilterSelect
          label="Status"
          allLabel="Counted as expense"
          value={filters.status === "counted" ? "" : filters.status}
          onChange={(status) => patch({ status: status || "counted" })}
          options={STATUS_OPTIONS.filter((o) => o.value !== "counted")}
        />
        <FilterSelect
          label="Category"
          allLabel="All categories"
          value={filters.category}
          onChange={(category) => patch({ category })}
          options={[
            { value: "Supplier bills", label: "Supplier bills" },
            ...(data?.filters.categories ?? []).map((c) => ({ value: c, label: c })),
          ]}
        />
        <FilterSelect
          label="Supplier"
          allLabel="All suppliers"
          value={filters.supplier_id}
          onChange={(supplier_id) => patch({ supplier_id })}
          options={(data?.filters.suppliers ?? []).map((sup) => ({
            value: String(sup.id),
            label: sup.name,
          }))}
        />
        <FilterSelect
          label="Added by"
          allLabel="Anyone"
          value={filters.added_by_role}
          onChange={(added_by_role) => patch({ added_by_role })}
          options={[
            { value: "gj", label: "Supervisors" },
            { value: "rm", label: "Engineers" },
            { value: "ks", label: "Accounts" },
          ]}
        />
        <FilterSelect
          label="Person"
          allLabel="Anyone"
          value={filters.added_by}
          onChange={(added_by) => patch({ added_by })}
          options={(data?.filters.people ?? []).map((p) => ({ value: String(p.id), label: p.name }))}
        />
        <FilterSelect
          label="Financial year"
          allLabel="All years"
          value={filters.fy}
          onChange={(fy) => patch({ fy, period: "", ...periodRange(fy, "") })}
          options={fyOptions()}
        />
        <FilterSelect
          label="Period"
          allLabel="Full year"
          value={filters.period}
          disabled={!filters.fy}
          onChange={(period) => patch({ period, ...periodRange(filters.fy, period) })}
          options={filters.fy ? periodOptions(filters.fy) : []}
        />
        <FilterDate
          label="From"
          value={filters.from}
          max={filters.to}
          onChange={(from) => patch({ from, fy: "", period: "" })}
        />
        <FilterDate
          label="To"
          value={filters.to}
          min={filters.from}
          onChange={(to) => patch({ to, fy: "", period: "" })}
        />
      </ListToolbar>

      <div className={x.presets}>
        {presets().map((p) => (
          <button
            key={p.key}
            type="button"
            className={`${x.preset} ${activePreset === p.key ? x.presetActive : ""}`}
            onClick={() => patch(
                activePreset === p.key
                  ? { from: "", to: "", fy: "", period: "" }
                  : { from: p.from, to: p.to, fy: "", period: "" },
              )
            }
          >
            {p.label}
          </button>
        ))}
      </div>

      {data && (data.by_project.length > 0 || data.by_category.length > 0) ? (
        <div className={x.panels}>
          {multiProject ? (
            <section className={x.panel}>
              <h2>By project</h2>
              <div className={x.legend}>
                <span>
                  <i className={`${x.dot} ${x.fillBills}`} />
                  Materials
                </span>
                <span>
                  <i className={`${x.dot} ${x.fillExtra}`} />
                  Additional
                </span>
              </div>
              {data.by_project.map((p) => (
                <button
                  key={p.id}
                  type="button"
                  className={x.bar}
                  style={{ background: "none", border: 0, padding: 0, color: "inherit", font: "inherit", textAlign: "left", cursor: "pointer" }}
                  onClick={() => patch({ project_ids: [String(p.id)] })}
                  title="Show only this project"
                >
                  <div className={x.barHead}>
                    <span>{p.name}</span>
                    <span>{money(p.total)}</span>
                  </div>
                  <div className={x.track}>
                    <div className={x.fillBills} style={{ width: `${(p.bills / maxProject) * 100}%` }} />
                    <div className={x.fillExtra} style={{ width: `${(p.additional / maxProject) * 100}%` }} />
                  </div>
                </button>
              ))}
            </section>
          ) : null}
          <section className={x.panel}>
            <h2>By category</h2>
            {data.by_category.map((c) => (
              <div key={c.name} className={x.bar}>
                <div className={x.barHead}>
                  <span>{c.name}</span>
                  <span>{money(c.amount)}</span>
                </div>
                <div className={x.track}>
                  <div
                    className={c.name === "Supplier bills" ? x.fillBills : x.fillExtra}
                    style={{ width: `${(c.amount / maxCategory) * 100}%` }}
                  />
                </div>
              </div>
            ))}
          </section>
        </div>
      ) : null}

      {loading && !rows.length ? (
        <SkeletonRows rows={6} cols={8} />
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Date</th>
                {multiProject ? <th>Project</th> : null}
                <th>Reference</th>
                <th>Details</th>
                <th>Added by</th>
                <th>Amount</th>
                <th>Status</th>
                <th>Verified by</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={`${row.kind}-${row.id}`} style={{ cursor: "pointer" }} onClick={() => setOpen(row)}>
                  <td>{fmtDate(row.date)}</td>
                  {multiProject ? <td>{projectName(row.project.id)}</td> : null}
                  <td className={styles.mono}>
                    {row.reference}
                    <span className={`${fields.note} ${row.kind === "expense" ? x.typeExpense : x.typeBill}`}>
                      {row.kind === "bill" ? "Supplier bill" : row.kind === "delivery" ? "Billed delivery" : "Additional expense"}
                    </span>
                  </td>
                  <td>
                    {row.title}
                    <span className={fields.note}>
                      {[
                        row.kind === "expense" || row.kind === "delivery" ? row.category : null,
                        row.kind === "expense" || row.kind === "delivery" ? row.party : null,
                      ]
                        .filter(Boolean)
                        .join(" · ")}
                    </span>
                  </td>
                  <td>
                    {row.added_by.name ?? "—"}
                    <span className={fields.note}>{row.added_by.role_label}</span>
                  </td>
                  <td>
                    <span className={fields.amount}>
                      {money(row.counted_amount ?? row.claimed_amount)}
                      {row.counted_amount !== null && row.counted_amount !== row.claimed_amount ? (
                        <span className={`${fields.note} ${fields.strike}`}>
                          claimed {money(row.claimed_amount)}
                        </span>
                      ) : null}
                    </span>
                  </td>
                  <td>
                    <span className={`${s.chip} ${CHIP[row.status]}`}>{row.status_label}</span>
                  </td>
                  <td>{row.verified_by ?? "—"}</td>
                </tr>
              ))}
              {!rows.length ? (
                <tr>
                  <td colSpan={multiProject ? 8 : 7} className={styles.emptyCell}>
                    {hasFilters ? "Nothing matches these filters." : "No expenses recorded yet."}
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      )}

      <Pager meta={data?.meta ?? EMPTY_META} noun="entries" loading={loading} onPage={setPage} />

      {open ? (
        <RowDrawer row={open} projectName={projectName(open.project.id)} onClose={() => setOpen(null)} />
      ) : null}
    </div>
  );
}

function ProjectPicker({
  projects,
  selected,
  onChange,
}: {
  projects: Array<{ id: number; name: string }>;
  selected: string[];
  onChange: (ids: string[]) => void;
}) {
  const label =
    selected.length === 0
      ? "All projects"
      : selected.length === 1
        ? (projects.find((p) => String(p.id) === selected[0])?.name ?? "1 project")
        : `${selected.length} projects`;

  function toggle(id: string) {
    onChange(selected.includes(id) ? selected.filter((v) => v !== id) : [...selected, id]);
  }

  return (
    <details className={x.picker}>
      <summary>
        <span>Project</span>
        <span className={x.pickerValue}>{label} ▾</span>
      </summary>
      <div className={x.pickerMenu}>
        {projects.map((p) => (
          <label key={p.id}>
            <input
              type="checkbox"
              checked={selected.includes(String(p.id))}
              onChange={() => toggle(String(p.id))}
            />
            {p.name}
          </label>
        ))}
        <div className={x.pickerFoot}>
          <Button variant="ghost" onClick={() => onChange([])}>
            All projects
          </Button>
        </div>
      </div>
    </details>
  );
}

function RowDrawer({
  row,
  projectName,
  onClose,
}: {
  row: RegisterRow;
  projectName: string;
  onClose: () => void;
}) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") onClose();
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [onClose]);

  return (
    <div className={styles.drawerBackdrop} onClick={onClose}>
      <aside
        className={`${styles.drawer} ${s.drawerWide}`}
        role="dialog"
        aria-modal="true"
        aria-label="Entry details"
        onClick={(e) => e.stopPropagation()}
      >
        <div className={styles.drawerHeader}>
          <div className={s.drawerTitleRow}>
            <h2>
              {row.reference} · {row.title}
            </h2>
            <span className={`${s.chip} ${CHIP[row.status]}`}>{row.status_label}</span>
          </div>
          <Button variant="ghost" onClick={onClose}>
            Close
          </Button>
        </div>

        <div className={styles.drawerBody}>
          <dl className={fields.details}>
            <dt>Project</dt>
            <dd>{projectName}</dd>
            <dt>Type</dt>
            <dd>
              {row.kind === "bill" ? "Supplier bill" : row.kind === "delivery" ? "Billed delivery" : "Additional expense"}
            </dd>
            <dt>Date</dt>
            <dd>{fmtDate(row.date)}</dd>
            <dt>{row.kind === "expense" ? "Category" : "Supplier"}</dt>
            <dd>{row.kind === "expense" ? row.category : row.kind === "delivery" ? row.party : row.title}</dd>
            {row.kind === "delivery" ? (
              <>
                <dt>Material</dt>
                <dd>{row.category}</dd>
              </>
            ) : null}
            {row.kind === "expense" ? (
              <>
                <dt>Paid to</dt>
                <dd>{row.party || "—"}</dd>
              </>
            ) : null}
            <dt>Claimed</dt>
            <dd>{money(row.claimed_amount)}</dd>
            <dt>Counted</dt>
            <dd>{row.counted_amount === null ? "Not counted" : money(row.counted_amount)}</dd>
            <dt>Added by</dt>
            <dd>
              {row.added_by.name ?? "—"} ({row.added_by.role_label})
            </dd>
            <dt>Decided by</dt>
            <dd>
              {row.verified_by ? `${row.verified_by} · ${fmtDateTime(row.verified_at)}` : "—"}
            </dd>
          </dl>

          <div>
            <strong>{row.kind === "bill" ? "Bill copy" : row.kind === "delivery" ? "Delivery photos" : "Receipts"}</strong>
            {row.receipts.length ? (
              row.receipts.some((u) => u.toLowerCase().endsWith(".pdf")) ? (
                <ul>
                  {row.receipts.map((url) => (
                    <li key={url}>
                      <a href={url} target="_blank" rel="noreferrer">
                        Open file
                      </a>
                    </li>
                  ))}
                </ul>
              ) : (
                <ImageGallery
                  images={row.receipts.map((url, i) => ({ id: url, url, alt: `Receipt ${i + 1}` }))}
                />
              )
            ) : (
              <p className={fields.noReceipt}>No file attached.</p>
            )}
          </div>

          <div>
            <strong>History</strong>
            <HistoryTimeline
              module={row.history_module}
              id={row.kind === "delivery" ? (row.delivery_id ?? row.id) : row.id}
              projectId={row.project.id}
            />
          </div>
        </div>
      </aside>
    </div>
  );
}
