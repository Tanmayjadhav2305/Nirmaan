import { useCallback, useEffect, useState } from "react";
import { useSearchParams } from "react-router-dom";
import {
  approveExpense,
  fetchExpense,
  fetchExpenses,
  rejectExpense,
  type ExpenseList,
  type ExpenseStatus,
  type SiteExpense,
} from "../api/expenses";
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
import { ReasonDialog } from "../components/ui/ReasonDialog";
import dialog from "../components/ui/ReasonDialog.module.css";
import { SkeletonRows } from "../components/ui/Skeleton";
import { useToast } from "../components/ui/Toast";
import { fmtDate, fmtDateTime, money } from "./billingUi";
import billStyles from "./BillsPage.module.css";
import fields from "./BookingDialogs.module.css";
import styles from "./DeliveriesPage.module.css";
import x from "./ExpensesPage.module.css";
import s from "./SupplierBilling.module.css";

const TABS = [
  { key: "pending", label: "Waiting for verification" },
  { key: "approved", label: "Verified" },
  { key: "rejected", label: "Rejected" },
  { key: "withdrawn", label: "Withdrawn" },
  { key: "", label: "All" },
] as const;

const STATUS_CHIP: Record<ExpenseStatus, { label: string; className: string }> = {
  pending: { label: "Waiting", className: s.chipPending },
  approved: { label: "Verified", className: s.chipApproved },
  rejected: { label: "Rejected", className: s.chipSentBack },
  withdrawn: { label: "Withdrawn", className: s.chipMuted },
};

const EMPTY_FILTERS = {
  q: "",
  category_id: "",
  added_by_role: "",
  added_by: "",
  from: "",
  to: "",
};

function errorText(err: unknown, fallback: string) {
  if (!(err instanceof Error)) return fallback;
  const fieldErrors = (err as { errors?: Record<string, string[]> }).errors;
  return (fieldErrors ? Object.values(fieldErrors)[0]?.[0] : null) ?? err.message ?? fallback;
}

function StatusChip({ status }: { status: ExpenseStatus }) {
  const meta = STATUS_CHIP[status] ?? { label: status, className: s.chipMuted };
  return <span className={`${s.chip} ${meta.className}`}>{meta.label}</span>;
}

function RoleBadge({ expense }: { expense: SiteExpense }) {
  const role = expense.added_by.role;
  const tone = role === "gj" ? x.badgeSupervisor : role === "rm" ? x.badgeEngineer : "";
  return <span className={`${x.badge} ${tone}`}>{expense.added_by.role_label}</span>;
}

/** What the project is charged: the verified figure, with the claim struck through when it was reduced. */
function Amount({ expense }: { expense: SiteExpense }) {
  const reduced =
    expense.status === "approved" &&
    expense.counted_amount !== null &&
    expense.counted_amount !== expense.amount;
  return (
    <span className={x.amount}>
      {money(expense.status === "approved" ? (expense.counted_amount ?? expense.amount) : expense.amount)}
      {reduced ? (
        <span className={`${x.note} ${x.strike}`}>claimed {money(expense.amount)}</span>
      ) : null}
    </span>
  );
}

function ReceiptCell({ expense }: { expense: SiteExpense }) {
  if (expense.receipt_count > 0) {
    return <span>{expense.receipt_count} photo{expense.receipt_count === 1 ? "" : "s"}</span>;
  }
  return <span className={x.noReceipt}>No receipt</span>;
}

export function ExpensesPage() {
  const { token, projectId } = useAuth();
  const toast = useToast();
  const [searchParams] = useSearchParams();

  const [tab, setTab] = useState<string>(() => {
    const initial = searchParams.get("status");
    return TABS.some((t) => t.key === initial) ? (initial as string) : "pending";
  });
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [list, setList] = useState<ExpenseList | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [openId, setOpenId] = useState<number | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      setList(await fetchExpenses(token, { ...filters, status: tab, page }));
      setError(null);
    } catch (err) {
      setError(errorText(err, "Failed to load expenses"));
    } finally {
      setLoading(false);
    }
  }, [token, filters, tab, page]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  function patchFilters(next: Partial<typeof EMPTY_FILTERS>) {
    setFilters((prev) => ({ ...prev, ...next }));
    setPage(1);
  }

  const rows = list?.data ?? [];
  const counts = list?.counts ?? {};
  const hasFilters = Object.values(filters).some(Boolean);

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Accounts</p>
          <h1 className={styles.title}>Site expenses</h1>
          <p className={styles.lede}>
            Extra costs added from site by supervisors and engineers. Once you verify one, it counts
            as an additional expense for the project.
          </p>
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <section className={x.summary}>
        <div className={x.summaryItem}>
          <span>Waiting for verification</span>
          <strong>{counts.pending ?? 0}</strong>
          <span>{money(list?.totals.pending_amount ?? 0)}</span>
        </div>
        <div className={x.summaryItem}>
          <span>Verified (matching filters)</span>
          <strong>{money(list?.totals.approved_amount ?? 0)}</strong>
          <span>{counts.approved ?? 0} expenses</span>
        </div>
      </section>

      <div className={billStyles.tabs} role="tablist">
        {TABS.map((t) => (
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
            {t.label} ({counts[t.key || "all"] ?? 0})
          </button>
        ))}
      </div>

      <ListToolbar canClear={hasFilters} onClear={() => patchFilters(EMPTY_FILTERS)}>
        <SearchInput
          value={filters.q}
          onChange={(q) => patchFilters({ q })}
          placeholder="Search ID, title, vendor, person"
        />
        <FilterSelect
          label="Category"
          allLabel="All categories"
          value={filters.category_id}
          onChange={(category_id) => patchFilters({ category_id })}
          options={(list?.filters?.categories ?? []).map((c) => ({
            value: String(c.id),
            label: c.is_active ? c.name : `${c.name} (retired)`,
          }))}
        />
        <FilterSelect
          label="Added by"
          allLabel="Supervisor or engineer"
          value={filters.added_by_role}
          onChange={(added_by_role) => patchFilters({ added_by_role })}
          options={[
            { value: "gj", label: "Supervisors" },
            { value: "rm", label: "Engineers" },
          ]}
        />
        <FilterSelect
          label="Person"
          allLabel="Anyone"
          value={filters.added_by}
          onChange={(added_by) => patchFilters({ added_by })}
          options={(list?.filters?.submitters ?? []).map((u) => ({
            value: String(u.id),
            label: u.name,
          }))}
        />
        <FilterDate label="From" value={filters.from} max={filters.to} onChange={(from) => patchFilters({ from })} />
        <FilterDate label="To" value={filters.to} min={filters.from} onChange={(to) => patchFilters({ to })} />
      </ListToolbar>

      {loading && !rows.length ? (
        <SkeletonRows rows={6} cols={7} />
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>ID</th>
                <th>Date</th>
                <th>Expense</th>
                <th>Added by</th>
                <th>Amount</th>
                <th>Receipt</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id} style={{ cursor: "pointer" }} onClick={() => setOpenId(row.id)}>
                  <td className={styles.mono}>{row.number}</td>
                  <td>{fmtDate(row.expense_date)}</td>
                  <td>
                    {row.title}
                    <span className={x.note}>
                      {[row.category?.name, row.vendor_name].filter(Boolean).join(" · ")}
                    </span>
                  </td>
                  <td>
                    <div className={x.who}>
                      <span>{row.added_by.name ?? "—"}</span>
                      <RoleBadge expense={row} />
                    </div>
                  </td>
                  <td>
                    <Amount expense={row} />
                  </td>
                  <td>
                    <ReceiptCell expense={row} />
                  </td>
                  <td>
                    <StatusChip status={row.status} />
                  </td>
                </tr>
              ))}
              {!rows.length ? (
                <tr>
                  <td colSpan={7} className={styles.emptyCell}>
                    {hasFilters
                      ? "No expenses match these filters."
                      : tab === "pending"
                        ? "Nothing is waiting for verification."
                        : "No expenses here yet."}
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      )}

      <Pager meta={list?.meta ?? EMPTY_META} noun="expenses" loading={loading} onPage={setPage} />

      {openId !== null && token ? (
        <ExpenseDrawer
          token={token}
          id={openId}
          onClose={() => setOpenId(null)}
          onChanged={(message) => {
            toast.success(message);
            void load();
          }}
        />
      ) : null}
    </div>
  );
}

function ExpenseDrawer({
  token,
  id,
  onClose,
  onChanged,
}: {
  token: string;
  id: number;
  onClose: () => void;
  onChanged: (message: string) => void;
}) {
  const [expense, setExpense] = useState<SiteExpense | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [verifying, setVerifying] = useState(false);
  const [rejecting, setRejecting] = useState(false);
  const [version, setVersion] = useState(0);

  useEffect(() => {
    let live = true;
    fetchExpense(token, id)
      .then((res) => live && setExpense(res.data))
      .catch((err) => live && setError(errorText(err, "Could not load expense")));
    return () => {
      live = false;
    };
  }, [token, id, version]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape" && !verifying && !rejecting) onClose();
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [onClose, verifying, rejecting]);

  async function decided(message: string) {
    setVerifying(false);
    setRejecting(false);
    setVersion((v) => v + 1);
    onChanged(message);
  }

  const duplicates = expense?.possible_duplicates ?? [];

  return (
    <div className={styles.drawerBackdrop} onClick={onClose}>
      <aside
        className={`${styles.drawer} ${s.drawerWide}`}
        role="dialog"
        aria-modal="true"
        aria-label="Expense details"
        onClick={(e) => e.stopPropagation()}
      >
        <div className={styles.drawerHeader}>
          <div className={s.drawerTitleRow}>
            <h2>{expense ? `${expense.number} · ${expense.title}` : "Expense"}</h2>
            {expense ? <StatusChip status={expense.status} /> : null}
          </div>
          <Button variant="ghost" onClick={onClose}>
            Close
          </Button>
        </div>

        {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}
        {!expense && !error ? <SkeletonRows rows={4} cols={2} /> : null}

        {expense ? (
          <div className={styles.drawerBody}>
            {expense.status === "rejected" && expense.rejection_reason ? (
              <div className={x.rejected}>
                <strong>Rejected:</strong> {expense.rejection_reason}
                {expense.reviewed_by ? ` — ${expense.reviewed_by}` : ""}
              </div>
            ) : null}

            {expense.status === "pending" && duplicates.length ? (
              <div className={x.warn}>
                <strong>Possible duplicate</strong>
                <span>Same amount and date as:</span>
                <ul>
                  {duplicates.map((d) => (
                    <li key={d.id}>
                      {d.number} · {d.title} · {STATUS_CHIP[d.status]?.label ?? d.status}
                      {d.added_by ? ` · ${d.added_by}` : ""}
                    </li>
                  ))}
                </ul>
              </div>
            ) : null}

            <dl className={x.details}>
              <dt>Added by</dt>
              <dd>
                {expense.added_by.name ?? "—"} <RoleBadge expense={expense} />
              </dd>
              <dt>Submitted</dt>
              <dd>{fmtDateTime(expense.submitted_at)}</dd>
              <dt>Expense date</dt>
              <dd>{fmtDate(expense.expense_date)}</dd>
              <dt>Category</dt>
              <dd>{expense.category?.name ?? "—"}</dd>
              <dt>Vendor / paid to</dt>
              <dd>{expense.vendor_name || "—"}</dd>
              <dt>Claimed</dt>
              <dd>{money(expense.amount)}</dd>
              {expense.status === "approved" ? (
                <>
                  <dt>Counted</dt>
                  <dd>
                    {money(expense.counted_amount ?? expense.amount)}
                    {expense.adjustment_reason ? (
                      <span className={x.note}>Reduced: {expense.adjustment_reason}</span>
                    ) : null}
                  </dd>
                  <dt>Verified by</dt>
                  <dd>
                    {expense.reviewed_by ?? "—"} · {fmtDateTime(expense.reviewed_at)}
                  </dd>
                </>
              ) : null}
              <dt>Description</dt>
              <dd>{expense.description || "—"}</dd>
            </dl>

            <div>
              <strong>Receipts</strong>
              {expense.receipts.length ? (
                <ImageGallery
                  images={expense.receipts.map((r, i) => ({
                    id: r.id,
                    url: r.url,
                    alt: `Receipt ${i + 1}`,
                  }))}
                />
              ) : (
                <p className={x.noReceipt}>
                  No receipt{expense.no_receipt_reason ? `: ${expense.no_receipt_reason}` : "."}
                </p>
              )}
            </div>

            {expense.status === "pending" ? (
              <div className={x.actions}>
                <Button variant="danger" onClick={() => setRejecting(true)}>
                  Reject
                </Button>
                <Button onClick={() => setVerifying(true)}>Verify &amp; add to project</Button>
              </div>
            ) : null}

            <div>
              <strong>History</strong>
              <HistoryTimeline module="project_expense" id={expense.id} refreshKey={version} />
            </div>
          </div>
        ) : null}
      </aside>

      {expense && verifying ? (
        <VerifyDialog
          expense={expense}
          onClose={() => setVerifying(false)}
          onSubmit={async (amount, reason) => {
            await approveExpense(token, expense.id, {
              ...(amount !== expense.amount
                ? { approved_amount: amount, adjustment_reason: reason }
                : {}),
            });
            await decided(`${expense.number} verified and added to project expenses`);
          }}
        />
      ) : null}

      {expense && rejecting ? (
        <ReasonDialog
          title={`Reject ${expense.number}`}
          description={`${expense.added_by.name ?? "The submitter"} will see your reason and can correct and resubmit.`}
          confirmLabel="Reject expense"
          onClose={() => setRejecting(false)}
          onConfirm={async (reason) => {
            try {
              await rejectExpense(token, expense.id, reason);
              await decided(`${expense.number} rejected`);
            } catch (err) {
              setRejecting(false);
              setError(errorText(err, "Could not reject"));
            }
          }}
        />
      ) : null}
    </div>
  );
}

function VerifyDialog({
  expense,
  onSubmit,
  onClose,
}: {
  expense: SiteExpense;
  onSubmit: (amount: number, reason: string) => Promise<void>;
  onClose: () => void;
}) {
  const [amount, setAmount] = useState(String(expense.amount));
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const value = Number(amount);
  const valid = Number.isFinite(value) && value > 0 && value <= expense.amount;
  const reduced = valid && value < expense.amount;
  const ready = valid && (!reduced || reason.trim().length > 0);

  async function submit() {
    if (!ready) return;
    setBusy(true);
    setError(null);
    try {
      await onSubmit(value, reason.trim());
    } catch (err) {
      setError(errorText(err, "Could not verify"));
      setBusy(false);
    }
  }

  return (
    <div className={dialog.backdrop} onClick={busy ? undefined : (e) => { e.stopPropagation(); onClose(); }}>
      <section
        className={dialog.dialog}
        role="dialog"
        aria-modal="true"
        aria-label="Verify expense"
        onClick={(e) => e.stopPropagation()}
        onKeyDown={(e) => {
          if (e.key === "Escape" && !busy) onClose();
        }}
      >
        <h2>Verify {expense.number}</h2>
        <p className={dialog.description}>
          This adds the amount to the project&apos;s additional expenses. Claimed:{" "}
          {money(expense.amount)}.
        </p>
        <label className={`${dialog.field} ${fields.field}`}>
          <span>Amount to count (₹)</span>
          <input
            type="number"
            min="0.01"
            max={expense.amount}
            step="0.01"
            autoFocus
            value={amount}
            onChange={(e) => setAmount(e.target.value)}
          />
        </label>
        {reduced ? (
          <label className={dialog.field}>
            <span>Why is it lower? (required)</span>
            <textarea rows={2} maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} />
          </label>
        ) : (
          <p className={dialog.description}>
            Counting the full claimed amount. Lower it only if part of the claim is not accepted.
          </p>
        )}
        {amount !== "" && !valid ? (
          <p className={fields.error}>Enter an amount above 0 and up to {money(expense.amount)}.</p>
        ) : null}
        {error ? <p className={fields.error}>{error}</p> : null}
        <div className={dialog.actions}>
          <Button variant="ghost" onClick={onClose} disabled={busy}>
            Back
          </Button>
          <Button onClick={() => void submit()} disabled={!ready || busy}>
            {busy ? "Saving…" : "Verify expense"}
          </Button>
        </div>
      </section>
    </div>
  );
}
