import { useCallback, useEffect, useMemo, useState, type FormEvent } from "react";
import { Link, useNavigate, useParams, useSearchParams } from "react-router-dom";
import {
  BOOKING_STAGES,
  addBookingNote,
  addBookingPayment,
  addBookingRefund,
  approveBooking,
  approveBookingPayment,
  approveBookingRefund,
  cancelBooking,
  clearBookingFollowUp,
  createBooking,
  fetchBooking,
  fetchBookings,
  fetchEnquiry,
  fetchFlats,
  fetchPaymentModes,
  isOverpaymentError,
  markFollowUpDone,
  rejectBooking,
  rejectBookingPayment,
  rejectBookingRefund,
  stageLabel,
  updateBookingStage,
  type Booking,
  type Flat,
  type PaymentMode,
  type StageChange,
} from "../api/customers";
import { ConfirmDialog } from "../components/ui/ConfirmDialog";
import { ReasonDialog } from "../components/ui/ReasonDialog";
import { CancelBookingDialog, StageDialog } from "./BookingDialogs";
import { EMPTY_META, type PageMeta } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { HistoryTimeline } from "../components/HistoryTimeline";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { Input } from "../components/ui/Input";
import { FilterSelect, ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { SkeletonRows } from "../components/ui/Skeleton";
import { fmtDate } from "./billingUi";
import billStyles from "./BillsPage.module.css";
import board from "./CustomersBoard.module.css";
import styles from "./DeliveriesPage.module.css";
import { toUserMessage } from "../api/errors";


function badgeClass(badge?: string) {
  if (badge === "overdue") return `${board.badge} ${board.badgeOverdue}`;
  if (badge === "due") return `${board.badge} ${board.badgeDue}`;
  if (badge === "upcoming") return `${board.badge} ${board.badgeUpcoming}`;
  return `${board.badge} ${board.badgeDone}`;
}

function BookingCard({
  booking,
  onOpen,
}: {
  booking: Booking;
  onOpen: (id: number) => void;
}) {
  return (
    <button type="button" className={board.card} onClick={() => onOpen(booking.id)}>
      <div className={board.cardTop}>
        <div>
          <p className={board.cardName}>{booking.customer_name}</p>
          <div className={board.flat}>{booking.flat?.label}</div>
        </div>
        <span className={badgeClass(booking.approval_status === "pending" ? "due" : booking.follow_up_badge)}>
          {booking.approval_status === "pending"
            ? "Waiting approval"
            : followUpLabel(booking.follow_up_badge)}
        </span>
      </div>
      <p className={board.note}>
        {booking.latest_note?.body || booking.next_follow_up_task || "No notes yet"}
      </p>
      <div className={board.meta}>
        <span>
          {booking.next_follow_up_at
            ? new Date(booking.next_follow_up_at).toLocaleDateString()
            : "No follow-up"}
        </span>
        <span>₹{booking.agreement_value.toLocaleString("en-IN")}</span>
      </div>
    </button>
  );
}

const EMPTY_BOOKING_FILTERS = { q: "", wing: "", stage: "", queue: "" };

const QUEUE_TABS = [
  { key: "", label: "All bookings" },
  { key: "any", label: "Needs attention" },
  { key: "booking", label: "Waiting approval" },
  { key: "payment", label: "Payments to confirm" },
  { key: "refund", label: "Refunds to pay" },
] as const;

const BOARD_STAGES = BOOKING_STAGES.filter((s) => s.key !== "cancelled");

function followUpLabel(badge?: string) {
  if (badge === "overdue") return "Overdue";
  if (badge === "due") return "Due today";
  if (badge === "upcoming") return "Upcoming";
  return "On track";
}

function approvalLabel(status?: string) {
  if (status === "approved") return "Approved";
  if (status === "rejected") return "Rejected";
  return "Waiting approval";
}

function collectionLabel(status?: string) {
  if (status === "paid") return "Paid in full";
  if (status === "partial") return "Part paid";
  if (status === "pending") return "Not received";
  return status ? status.replaceAll("_", " ") : "—";
}

function receiptLabel(status?: string) {
  if (status === "approved") return "Confirmed";
  if (status === "rejected") return "Rejected";
  if (status === "pending") return "Waiting confirmation";
  if (status === "paid") return "Paid";
  return status ? status.replaceAll("_", " ") : "—";
}

function chipClass(status?: string) {
  if (status === "approved" || status === "paid") return `${board.statusChip} ${board.statusOk}`;
  if (status === "rejected" || status === "cancelled") return `${board.statusChip} ${board.statusBad}`;
  if (status === "pending" || status === "partial") return `${board.statusChip} ${board.statusWait}`;
  return board.statusChip;
}

export function BookingsPage() {
  const { token, projectId, hasRole } = useAuth();
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const canApprove = hasRole("mc", "ks");
  const canCreate = hasRole("ps", "mc");
  const [rows, setRows] = useState<Booking[]>([]);
  const [meta, setMeta] = useState<PageMeta>(EMPTY_META);
  const [kanban, setKanban] = useState<Record<string, Booking[]>>({});
  const [stageCounts, setStageCounts] = useState<Record<string, number>>({});
  const [wings, setWings] = useState<string[]>([]);
  const [summary, setSummary] = useState({
    booked: 0,
    total: 0,
    pending_bookings: 0,
    pending_payments: 0,
    pending_refunds: 0,
  });
  const queueParam = searchParams.get("queue") ?? "";
  const [view, setView] = useState<"kanban" | "table">(queueParam ? "table" : "kanban");
  const [filters, setFilters] = useState({ ...EMPTY_BOOKING_FILTERS, queue: queueParam });
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      const res = await fetchBookings(token, { ...filters, page });
      setRows(res.data);
      setMeta(res.meta);
      setKanban(res.kanban);
      setStageCounts(res.stage_counts);
      setWings(res.wings);
      setSummary({
        booked: res.summary.booked,
        total: res.summary.total,
        pending_bookings: res.summary.pending_bookings ?? 0,
        pending_payments: res.summary.pending_payments ?? 0,
        pending_refunds: res.summary.pending_refunds ?? 0,
      });
      setError(null);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load bookings"));
    } finally {
      setLoading(false);
    }
  }, [token, filters, page]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  useEffect(() => {
    setPage(1);
  }, [projectId]);

  useEffect(() => {
    const nextQueue = searchParams.get("queue") ?? "";
    setFilters((prev) => (prev.queue === nextQueue ? prev : { ...prev, queue: nextQueue }));
    if (nextQueue) setView("table");
  }, [searchParams]);

  function patchFilters(next: Partial<typeof EMPTY_BOOKING_FILTERS>) {
    setFilters((prev) => ({ ...prev, ...next }));
    setPage(1);
    if ("queue" in next) {
      const params = new URLSearchParams(searchParams);
      if (next.queue) params.set("queue", next.queue);
      else params.delete("queue");
      setSearchParams(params, { replace: true });
    }
  }

  function viewAllInStage(stage: string) {
    setView("table");
    patchFilters({ stage });
  }

  const hasFilters = Object.values(filters).some(Boolean);

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Customers</p>
          <h1 className={styles.title}>Bookings</h1>
          <p className={styles.lede}>
            {summary.booked} of {summary.total} flats booked.
            {canApprove && (summary.pending_bookings || summary.pending_payments || summary.pending_refunds)
              ? ` ${summary.pending_bookings + summary.pending_payments + summary.pending_refunds} waiting for approval.`
              : ""}
          </p>
        </div>
        <div className={board.actions}>
          <div className={board.viewToggle}>
            <button
              type="button"
              className={`${billStyles.tab} ${view === "kanban" ? billStyles.tabActive : ""}`}
              onClick={() => setView("kanban")}
            >
              Board
            </button>
            <button
              type="button"
              className={`${billStyles.tab} ${view === "table" ? billStyles.tabActive : ""}`}
              onClick={() => setView("table")}
            >
              Table
            </button>
          </div>
          {canCreate ? <Button onClick={() => navigate("/customers/bookings/new")}>+ New booking</Button> : null}
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      {canApprove ? (
        <div className={billStyles.tabs} role="tablist">
          {QUEUE_TABS.map((tab) => {
            const count =
              tab.key === "any"
                ? summary.pending_bookings + summary.pending_payments + summary.pending_refunds
                : tab.key === "booking"
                  ? summary.pending_bookings
                  : tab.key === "payment"
                    ? summary.pending_payments
                    : tab.key === "refund"
                      ? summary.pending_refunds
                      : null;
            return (
              <button
                key={tab.key || "all"}
                type="button"
                role="tab"
                aria-selected={filters.queue === tab.key}
                className={`${billStyles.tab} ${filters.queue === tab.key ? billStyles.tabActive : ""}`}
                onClick={() => {
                  patchFilters({ queue: tab.key, stage: "" });
                  if (tab.key) setView("table");
                }}
              >
                {tab.label}
                {count !== null ? ` (${count})` : ""}
              </button>
            );
          })}
        </div>
      ) : null}

      <ListToolbar canClear={hasFilters} onClear={() => patchFilters(EMPTY_BOOKING_FILTERS)}>
        <SearchInput value={filters.q} onChange={(q) => patchFilters({ q })} placeholder="Search customer, mobile, flat no." />
        <FilterSelect
          label="Wing"
          allLabel="All wings"
          value={filters.wing}
          onChange={(wing) => patchFilters({ wing })}
          options={wings.map((w) => ({ value: w, label: `Wing ${w}` }))}
        />
        {view === "table" ? (
          <FilterSelect
            label="Stage"
            allLabel="All stages"
            value={filters.stage}
            onChange={(stage) => patchFilters({ stage })}
            options={BOOKING_STAGES.map((s) => ({ value: s.key, label: s.label }))}
          />
        ) : null}
      </ListToolbar>

      {loading && !rows.length && !Object.keys(kanban).length ? (
        <SkeletonRows rows={6} cols={6} />
      ) : view === "kanban" ? (
        <div className={board.board}>
          {BOARD_STAGES.map((stage) => {
            const cards = kanban[stage.key] ?? [];
            const total = stageCounts[stage.key] ?? cards.length;
            return (
              <section key={stage.key} className={board.column}>
                <div className={board.columnHeader}>
                  <h2>{stage.label}</h2>
                  <span>{total}</span>
                </div>
                {cards.map((booking) => (
                  <BookingCard
                    key={booking.id}
                    booking={booking}
                    onOpen={(id) => navigate(`/customers/bookings/${id}`)}
                  />
                ))}
                {!cards.length ? <p className={styles.empty}>None</p> : null}
                {total > cards.length ? (
                  <Button variant="ghost" onClick={() => viewAllInStage(stage.key)}>
                    View all {total}
                  </Button>
                ) : null}
              </section>
            );
          })}
        </div>
      ) : (
        <>
          <div className={styles.tableWrap}>
            <table className={styles.table}>
              <thead>
                <tr>
                  <th>Customer</th>
                  <th>Flat</th>
                  <th>Stage</th>
                  <th>Approval</th>
                  <th>Payment</th>
                  <th>Agreement</th>
                  <th>Booking date</th>
                  <th>Next follow-up</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row) => (
                  <tr
                    key={row.id}
                    style={{ cursor: "pointer" }}
                    onClick={() => navigate(`/customers/bookings/${row.id}`)}
                  >
                    <td>
                      {row.customer_name}
                      <div className={styles.empty}>{row.customer_mobile}</div>
                    </td>
                    <td className={styles.mono}>{row.flat?.label}</td>
                    <td>{stageLabel(row.stage)}</td>
                    <td>{approvalLabel(row.approval_status)}</td>
                    <td>{collectionLabel(row.payment_status)}</td>
                    <td>₹{row.agreement_value.toLocaleString("en-IN")}</td>
                    <td>{fmtDate(row.booking_date)}</td>
                    <td>
                      {row.next_follow_up_at
                        ? new Date(row.next_follow_up_at).toLocaleDateString("en-IN")
                        : "—"}
                    </td>
                  </tr>
                ))}
                {!rows.length ? (
                  <tr>
                    <td colSpan={8} className={styles.emptyCell}>
                      {filters.queue
                        ? "Nothing waiting in this list."
                        : hasFilters
                          ? "No bookings match these filters."
                          : canCreate
                            ? (
                              <>
                                No bookings yet. <Link to="/customers/bookings/new">Create one</Link>
                              </>
                              )
                            : "No bookings yet."}
                    </td>
                  </tr>
                ) : null}
              </tbody>
            </table>
          </div>
          <Pager meta={meta} noun="bookings" loading={loading} onPage={setPage} />
        </>
      )}
    </div>
  );
}

export function BookingDetailPage() {
  const { token, hasRole } = useAuth();
  const navigate = useNavigate();
  const { id } = useParams();
  const [booking, setBooking] = useState<Booking | null>(null);
  const [modes, setModes] = useState<PaymentMode[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [note, setNote] = useState({ body: "", next_follow_up_at: "", task: "" });
  const [pay, setPay] = useState({
    amount: "",
    payment_mode_id: "",
    paid_on: new Date().toISOString().slice(0, 10),
    reference: "",
    notes: "",
  });
  const [refund, setRefund] = useState({ amount: "", payment_mode_id: "", comments: "" });
  const [saving, setSaving] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [stageDialog, setStageDialog] = useState<"next" | "override" | null>(null);
  const [cancelOpen, setCancelOpen] = useState(false);
  const [clearOpen, setClearOpen] = useState(false);
  const [overpay, setOverpay] = useState<{ paymentId: number; message: string } | null>(null);
  const [rejecting, setRejecting] = useState<{
    title: string;
    description?: string;
    confirm: string;
    run: (reason: string) => Promise<void>;
  } | null>(null);
  const [confirm, setConfirm] = useState<{
    description: string;
    confirmLabel: string;
    tone?: "primary" | "danger";
    run: () => Promise<void>;
  } | null>(null);
  const canApprove = hasRole("mc", "ks");
  const canSales = hasRole("ps", "mc");

  async function load() {
    if (!token || !id) return;
    try {
      const [res, modesRes] = await Promise.all([
        fetchBooking(token, Number(id)),
        fetchPaymentModes(token),
      ]);
      setBooking(res.data);
      setModes(modesRes.data);
      if (modesRes.data[0] && !pay.payment_mode_id) {
        setPay((p) => ({ ...p, payment_mode_id: String(modesRes.data[0].id) }));
      }
    } catch (err) {
      setError(toUserMessage(err, "Failed to load booking"));
    }
  }

  useEffect(() => {
    void load();
  }, [token, id]);

  /** Errors propagate so the dialog can show them next to the fields. */
  async function onStage(change: StageChange) {
    if (!token || !booking) return;
    await updateBookingStage(token, booking.id, change);
    setStageDialog(null);
    setNotice(`Moved to ${stageLabel(change.stage)}.`);
    await load();
  }

  async function onApprovePayment(paymentId: number, overpaymentReason?: string) {
    if (!token || !booking) return;
    setError(null);
    try {
      await approveBookingPayment(token, booking.id, paymentId, overpaymentReason);
      setOverpay(null);
      setNotice("Payment confirmed.");
      await load();
    } catch (err) {
      if (isOverpaymentError(err) && !overpaymentReason) {
        setConfirm(null);
        setOverpay({ paymentId, message: err.message });
        return;
      }
      setOverpay(null);
      throw new Error(toUserMessage(err, "Could not approve payment"));
    }
  }

  async function onFollowUpDone() {
    if (!token || !booking) return;
    try {
      await markFollowUpDone(token, booking.id);
      setConfirm(null);
      await load();
    } catch (err) {
      setError(toUserMessage(err, "Could not mark follow-up done"));
      throw err;
    }
  }

  async function onNote(e: FormEvent) {
    e.preventDefault();
    if (!token || !booking || !note.body.trim()) return;
    setSaving(true);
    setError(null);
    try {
      const res = await addBookingNote(token, booking.id, {
        body: note.body.trim(),
        next_follow_up_at: note.next_follow_up_at || null,
        task: note.task || null,
      });
      setBooking(res.data);
      setNote({ body: "", next_follow_up_at: "", task: "" });
    } catch (err) {
      setError(toUserMessage(err, "Could not save note"));
    } finally {
      setSaving(false);
    }
  }

  if (!booking) {
    return (
      <div className={styles.page}>
        <p className={styles.lede}>{error ?? "Loading booking…"}</p>
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <header className={`${styles.header} ${board.detailHeader}`}>
        <div>
          <p className={styles.eyebrow}>Customers / Bookings</p>
          <h1 className={styles.title}>{booking.customer_name}</h1>
          <p className={styles.lede}>
            {booking.flat?.label} · {booking.customer_mobile}
          </p>
          <div className={board.statusRow}>
            <span className={chipClass(booking.stage)}>{stageLabel(booking.stage)}</span>
            <span className={chipClass(booking.approval_status)}>{approvalLabel(booking.approval_status)}</span>
            <span className={chipClass(booking.payment_status)}>{collectionLabel(booking.payment_status)}</span>
          </div>
        </div>
        <Button variant="ghost" onClick={() => navigate("/customers/bookings")}>
          Back
        </Button>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}
      {notice ? <p className={board.noticeBanner}>{notice}</p> : null}

      {booking.next_stage || (canApprove && booking.stage !== "cancelled" && booking.approval_status === "approved") ? (
        <div className={board.actionBar}>
          {booking.next_stage ? (
            <Button onClick={() => setStageDialog("next")}>
              Move to {stageLabel(booking.next_stage)}
            </Button>
          ) : null}
          {canApprove && booking.stage !== "cancelled" && booking.approval_status === "approved" ? (
            <Button variant="secondary" onClick={() => setStageDialog("override")}>
              Override stage
            </Button>
          ) : null}
          {canApprove && booking.stage !== "cancelled" && booking.approval_status === "approved" ? (
            <div className={board.actionBarEnd}>
              <Button variant="danger" onClick={() => setCancelOpen(true)}>
                Cancel booking
              </Button>
            </div>
          ) : null}
        </div>
      ) : null}

      {stageDialog ? (
        <StageDialog
          booking={booking}
          override={stageDialog === "override"}
          onSubmit={onStage}
          onClose={() => setStageDialog(null)}
        />
      ) : null}

      {cancelOpen ? (
        <CancelBookingDialog
          hasEnquiry={!!booking.enquiry_id}
          customerName={booking.customer_name}
          flatLabel={booking.flat?.label}
          onClose={() => setCancelOpen(false)}
          onSubmit={async (reason, followUp) => {
            if (!token) return;
            const res = await cancelBooking(token, booking.id, reason, followUp);
            setCancelOpen(false);
            setNotice(
              res.enquiry_reopened
                ? "Booking cancelled. The flat is available and the enquiry is back to In talks."
                : "Booking cancelled. The flat is available.",
            );
            await load();
          }}
        />
      ) : null}

      {overpay ? (
        <ReasonDialog
          title="Are you sure?"
          description={`${overpay.message} Authorize this overpayment?`}
          confirmLabel="Yes, authorize payment"
          onClose={() => setOverpay(null)}
          onConfirm={(reason) => onApprovePayment(overpay.paymentId, reason)}
        />
      ) : null}

      {clearOpen ? (
        <ReasonDialog
          title="Are you sure?"
          description="Clear this follow-up? It will no longer appear on the board."
          confirmLabel="Yes, clear follow-up"
          onClose={() => setClearOpen(false)}
          onConfirm={async (reason) => {
            if (!token) return;
            try {
              await clearBookingFollowUp(token, booking.id, reason);
              setClearOpen(false);
              await load();
            } catch (err) {
              setError(toUserMessage(err, "Could not clear follow-up"));
              setClearOpen(false);
            }
          }}
        />
      ) : null}

      {canApprove && booking.approval_status === "pending" ? (
        <div className={board.pendingBar}>
          <p>This booking is waiting for approval.</p>
          <div className={board.pendingActions}>
            <Button
              onClick={() =>
                setConfirm({
                  description: `Approve the booking for ${booking.customer_name}${booking.flat?.label ? ` on ${booking.flat.label}` : ""}? The flat will be marked as booked.`,
                  confirmLabel: "Yes, approve booking",
                  run: async () => {
                    if (!token) return;
                    try {
                      await approveBooking(token, booking.id);
                      setConfirm(null);
                      setNotice("Booking approved. The flat is now booked.");
                      await load();
                    } catch (err) {
                      setError(toUserMessage(err, "Could not approve booking"));
                      throw err;
                    }
                  },
                })
              }
            >
              Approve booking
            </Button>
            <Button
              variant="danger"
              onClick={() =>
                setRejecting({
                  title: "Are you sure?",
                  description: `Reject the booking for ${booking.customer_name}? The flat will become available again.`,
                  confirm: "Yes, reject booking",
                  run: async (reason) => {
                    if (!token) return;
                    await rejectBooking(token, booking.id, reason);
                    setRejecting(null);
                    setNotice("Booking rejected. The flat is available again.");
                    await load();
                  },
                })
              }
            >
              Reject booking
            </Button>
          </div>
        </div>
      ) : null}

      {rejecting ? (
        <ReasonDialog
          title={rejecting.title}
          description={rejecting.description}
          confirmLabel={rejecting.confirm}
          onClose={() => setRejecting(null)}
          onConfirm={async (reason) => {
            try {
              await rejecting.run(reason);
            } catch (err) {
              setError(toUserMessage(err, "Could not complete this action"));
              setRejecting(null);
            }
          }}
        />
      ) : null}

      {confirm ? (
        <ConfirmDialog
          description={confirm.description}
          confirmLabel={confirm.confirmLabel}
          tone={confirm.tone}
          onClose={() => setConfirm(null)}
          onConfirm={confirm.run}
        />
      ) : null}

      <div className={board.detailLayout}>
        <section className={board.panel}>
          <h2>Payment ledger</h2>
          {booking.approval_status === "approved" && booking.stage !== "cancelled" ? (
            <form
              className={board.payForm}
              onSubmit={(e) => {
                e.preventDefault();
                const amount = Number(pay.amount);
                const mode = modes.find((m) => String(m.id) === pay.payment_mode_id)?.name ?? "the selected mode";
                setConfirm({
                  description: `Record a payment of ₹${amount.toLocaleString("en-IN")} by ${mode} on ${pay.paid_on}?`,
                  confirmLabel: "Yes, record payment",
                  run: async () => {
                    if (!token) return;
                    try {
                      await addBookingPayment(token, booking.id, {
                        amount,
                        payment_mode_id: Number(pay.payment_mode_id),
                        paid_on: pay.paid_on,
                        reference: pay.reference || null,
                        notes: pay.notes || null,
                      });
                      setPay((p) => ({ ...p, amount: "", reference: "", notes: "" }));
                      setConfirm(null);
                      setNotice("Payment recorded. Waiting for confirmation.");
                      await load();
                    } catch (err) {
                      setError(toUserMessage(err, "Could not add payment"));
                      throw err;
                    }
                  },
                });
              }}
            >
              <Input
                label="Amount"
                type="number"
                value={pay.amount}
                onChange={(e) => setPay({ ...pay, amount: e.target.value })}
                required
              />
              <label className={billStyles.field}>
                <span>Payment mode</span>
                <select
                  value={pay.payment_mode_id}
                  onChange={(e) => setPay({ ...pay, payment_mode_id: e.target.value })}
                  required
                >
                  {modes.map((m) => (
                    <option key={m.id} value={m.id}>
                      {m.name}
                    </option>
                  ))}
                </select>
              </label>
              <Input
                label="Paid on"
                type="date"
                value={pay.paid_on}
                onChange={(e) => setPay({ ...pay, paid_on: e.target.value })}
                required
              />
              <Input
                label="Reference"
                value={pay.reference}
                onChange={(e) => setPay({ ...pay, reference: e.target.value })}
              />
              <div className={board.payFormActions}>
                <Button type="submit">Record payment</Button>
              </div>
            </form>
          ) : null}

          <div className={styles.tableWrap}>
            <table className={board.ledgerTable}>
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Amount</th>
                  <th>Mode</th>
                  <th>Status</th>
                  {canApprove && booking.payments?.some((p) => p.approval_status === "pending") ? (
                    <th></th>
                  ) : null}
                </tr>
              </thead>
              <tbody>
                {(booking.payments ?? []).map((p) => (
                  <tr key={p.id}>
                    <td>{fmtDate(p.paid_on)}</td>
                    <td>₹{p.amount.toLocaleString("en-IN")}</td>
                    <td>{p.mode}</td>
                    <td>
                      {receiptLabel(p.approval_status)}
                      {p.rejection_reason ? (
                        <div className={board.note}>{p.rejection_reason}</div>
                      ) : null}
                      {p.overpayment_reason ? (
                        <div className={board.note}>
                          Overpayment approved by {p.overpayment_authorized_by ?? "accounts"}:{" "}
                          {p.overpayment_reason}
                        </div>
                      ) : null}
                    </td>
                    {canApprove && booking.payments?.some((row) => row.approval_status === "pending") ? (
                      <td>
                        {p.approval_status === "pending" ? (
                          <div className={board.pendingActions}>
                            <Button
                              onClick={() =>
                                setConfirm({
                                  description: `Confirm payment of ₹${p.amount.toLocaleString("en-IN")}${p.mode ? ` by ${p.mode}` : ""}?`,
                                  confirmLabel: "Yes, confirm payment",
                                  run: async () => {
                                    await onApprovePayment(p.id);
                                    setConfirm(null);
                                  },
                                })
                              }
                            >
                              Approve
                            </Button>
                            <Button
                              variant="danger"
                              onClick={() =>
                                setRejecting({
                                  title: "Are you sure?",
                                  description: `Reject this payment of ₹${p.amount.toLocaleString("en-IN")}?`,
                                  confirm: "Yes, reject payment",
                                  run: async (reason) => {
                                    if (!token) return;
                                    await rejectBookingPayment(token, booking.id, p.id, reason);
                                    setRejecting(null);
                                    await load();
                                  },
                                })
                              }
                            >
                              Reject
                            </Button>
                          </div>
                        ) : null}
                      </td>
                    ) : null}
                  </tr>
                ))}
                {!booking.payments?.length ? (
                  <tr>
                    <td colSpan={4} className={styles.emptyCell}>
                      No payments recorded yet.
                    </td>
                  </tr>
                ) : null}
              </tbody>
            </table>
          </div>

          {booking.stage === "cancelled" &&
          canApprove &&
          ((booking.available_to_refund ?? booking.refundable ?? 0) > 0 ||
            (booking.refunds ?? []).length > 0) ? (
            <>
              <h2>
                Refunds (available ₹
                {(booking.available_to_refund ?? booking.refundable ?? 0).toLocaleString("en-IN")}
                {booking.available_to_refund !== undefined &&
                booking.refundable !== undefined &&
                booking.available_to_refund < booking.refundable
                  ? ` · ₹${(booking.refundable - booking.available_to_refund).toLocaleString("en-IN")} reserved by pending refunds`
                  : ""}
                )
              </h2>
              {(booking.available_to_refund ?? booking.refundable ?? 0) > 0 ? (
              <form
                className={board.payForm}
                onSubmit={(e) => {
                  e.preventDefault();
                  const amount = Number(refund.amount);
                  setConfirm({
                    description: `Request a refund of ₹${amount.toLocaleString("en-IN")} for ${booking.customer_name}?`,
                    confirmLabel: "Yes, request refund",
                    tone: "danger",
                    run: async () => {
                      if (!token) return;
                      try {
                        await addBookingRefund(token, booking.id, {
                          amount,
                          payment_mode_id: refund.payment_mode_id
                            ? Number(refund.payment_mode_id)
                            : null,
                          comments: refund.comments || null,
                        });
                        setRefund({ amount: "", payment_mode_id: "", comments: "" });
                        setConfirm(null);
                        await load();
                      } catch (err) {
                        setError(toUserMessage(err, "Could not create refund"));
                        throw err;
                      }
                    },
                  });
                }}
              >
                <Input
                  label="Refund amount"
                  type="number"
                  value={refund.amount}
                  onChange={(e) => setRefund({ ...refund, amount: e.target.value })}
                  required
                />
                <label className={billStyles.field}>
                  <span>Mode</span>
                  <select
                    value={refund.payment_mode_id}
                    onChange={(e) => setRefund({ ...refund, payment_mode_id: e.target.value })}
                  >
                    <option value="">Select</option>
                    {modes.map((m) => (
                      <option key={m.id} value={m.id}>
                        {m.name}
                      </option>
                    ))}
                  </select>
                </label>
                <Input
                  label="Comments"
                  value={refund.comments}
                  onChange={(e) => setRefund({ ...refund, comments: e.target.value })}
                />
                <div className={board.payFormActions}>
                  <Button type="submit">Request refund</Button>
                </div>
              </form>
              ) : null}
              {(booking.refunds ?? []).map((r) => (
                <div key={r.id} className={styles.proof}>
                  <span>
                    ₹{r.amount.toLocaleString("en-IN")} · {receiptLabel(r.status)}
                  </span>
                  <span>{r.comments ?? r.rejection_reason ?? ""}</span>
                  {canApprove && r.status === "pending" ? (
                    <div className={board.pendingActions}>
                      <Button
                        onClick={() =>
                          setConfirm({
                            description: `Mark the refund of ₹${r.amount.toLocaleString("en-IN")} as paid?`,
                            confirmLabel: "Yes, mark paid",
                            run: async () => {
                              if (!token) return;
                              try {
                                await approveBookingRefund(token, booking.id, r.id, {
                                  paid_on: new Date().toISOString().slice(0, 10),
                                });
                                setConfirm(null);
                                await load();
                              } catch (err) {
                                setError(toUserMessage(err, "Could not mark refund paid"));
                                throw err;
                              }
                            },
                          })
                        }
                      >
                        Mark paid
                      </Button>
                      <Button
                        variant="danger"
                        onClick={() =>
                          setRejecting({
                            title: "Are you sure?",
                            description: `Reject this refund of ₹${r.amount.toLocaleString("en-IN")}?`,
                            confirm: "Yes, reject refund",
                            run: async (reason) => {
                              if (!token) return;
                              await rejectBookingRefund(token, booking.id, r.id, reason);
                              setRejecting(null);
                              await load();
                            },
                          })
                        }
                      >
                        Reject
                      </Button>
                    </div>
                  ) : null}
                </div>
              ))}
            </>
          ) : null}

          <h2>Activity</h2>
          {canSales ? (
          <form className={billStyles.grid} onSubmit={onNote}>
            <label className={billStyles.field} style={{ gridColumn: "1 / -1" }}>
              <span>Note</span>
              <textarea
                rows={3}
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
            <div style={{ alignSelf: "end" }}>
              <Button type="submit" disabled={saving}>
                {saving ? "Saving…" : "Add note"}
              </Button>
            </div>
          </form>
          ) : null}

          <div className={board.timeline}>
            {(booking.notes ?? []).map((n) => (
              <article key={n.id} className={board.timelineItem}>
                <div className={board.timelineMeta}>
                  <span>{n.user ?? "Sales"}</span>
                  <span>{n.created_at ? new Date(n.created_at).toLocaleString() : ""}</span>
                </div>
                <p style={{ margin: 0 }}>{n.body}</p>
                {n.task ? <p className={board.note}>Task: {n.task}</p> : null}
              </article>
            ))}
            {!booking.notes?.length ? (
              <p className={styles.empty}>No notes yet.</p>
            ) : null}
          </div>

          <h2>History</h2>
          <HistoryTimeline module="booking" id={booking.id} refreshKey={booking} />
        </section>

        <aside className={board.panel}>
          <h2>Flat summary</h2>
          <div className={board.meta}>
            <span>Configuration</span>
            <strong>{booking.flat?.configuration ?? "—"}</strong>
          </div>
          <div className={board.meta}>
            <span>Carpet</span>
            <strong>
              {booking.flat?.carpet_area ? `${booking.flat.carpet_area} sq ft` : "—"}
            </strong>
          </div>
          <div className={board.meta}>
            <span>Agreement value</span>
            <strong>₹{booking.agreement_value.toLocaleString("en-IN")}</strong>
          </div>
          <div className={board.meta}>
            <span>Received</span>
            <strong>
              ₹{(booking.received_approved ?? booking.booking_amount).toLocaleString("en-IN")} (
              {booking.received_pct ?? 0}%)
            </strong>
          </div>
          <div className={board.meta}>
            <span>Payment status</span>
            <strong>{collectionLabel(booking.payment_status)}</strong>
          </div>
          <div className={board.meta}>
            <span>Next follow-up</span>
            <strong>
              {booking.next_follow_up_at
                ? `${new Date(booking.next_follow_up_at).toLocaleDateString("en-IN")}${booking.next_follow_up_task ? ` · ${booking.next_follow_up_task}` : ""}`
                : "None scheduled"}
            </strong>
          </div>
          {canSales && booking.next_follow_up_at && booking.stage !== "cancelled" ? (
            <div className={board.pendingActions}>
              <Button
                onClick={() =>
                  setConfirm({
                    description: "Mark this follow-up as done?",
                    confirmLabel: "Yes, mark done",
                    run: onFollowUpDone,
                  })
                }
              >
                Mark done
              </Button>
              <Button variant="secondary" onClick={() => setClearOpen(true)}>
                Clear follow-up
              </Button>
            </div>
          ) : null}
          {booking.agreement_registration_no ? (
            <div className={board.meta}>
              <span>Registration</span>
              <strong>
                {booking.agreement_registration_no}
                {booking.agreement_registered_on ? ` · ${fmtDate(booking.agreement_registered_on)}` : ""}
              </strong>
            </div>
          ) : null}
          {booking.possession_on ? (
            <div className={board.meta}>
              <span>Possession</span>
              <strong>{fmtDate(booking.possession_on)}</strong>
            </div>
          ) : null}
          {booking.cancel_reason ? (
            <div className={board.meta}>
              <span>Cancel reason</span>
              <strong>{booking.cancel_reason}</strong>
            </div>
          ) : null}

          <h2>Stage history</h2>
          <div className={board.timeline}>
            {(booking.stage_history ?? []).map((c) => (
              <article key={c.id} className={board.timelineItem}>
                <div className={board.timelineMeta}>
                  <span>{c.user ?? "—"}</span>
                  <span>{c.created_at ? new Date(c.created_at).toLocaleString("en-IN") : ""}</span>
                </div>
                <p style={{ margin: 0 }}>
                  {stageLabel(c.from_stage)} → {stageLabel(c.to_stage)}
                  {c.is_override ? " (override)" : ""}
                </p>
                {c.reason ? <p className={board.note}>{c.reason}</p> : null}
              </article>
            ))}
            {!booking.stage_history?.length ? (
              <p className={styles.empty}>No stage changes yet.</p>
            ) : null}
          </div>
        </aside>
      </div>
    </div>
  );
}


export function NewBookingPage() {
  const { token } = useAuth();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const enquiryId = params.get("enquiry_id");

  const [wings, setWings] = useState<string[]>([]);
  const [wing, setWing] = useState("");
  const [flats, setFlats] = useState<Flat[]>([]);
  const [flatId, setFlatId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [form, setForm] = useState({
    customer_name: "",
    customer_mobile: "",
    agreement_value: "",
    parking: "",
    booking_amount: "",
    paid_by: "",
    booking_date: new Date().toISOString().slice(0, 10),
    next_follow_up_at: "",
    next_follow_up_task: "",
  });

  const selected = useMemo(
    () => flats.find((f) => f.id === flatId) ?? null,
    [flats, flatId],
  );

  useEffect(() => {
    if (!token) return;
    void (async () => {
      const res = await fetchFlats(token, wing || undefined);
      const nextWings = res.wings.length ? res.wings : [];
      setWings(nextWings);
      if (!wing && nextWings[0]) {
        setWing(nextWings[0]);
        return;
      }
      setFlats(res.data);
      setFlatId(null);
    })();
  }, [token, wing]);

  useEffect(() => {
    if (!token || !enquiryId) return;
    void (async () => {
      const res = await fetchEnquiry(token, Number(enquiryId));
      setForm((f) => ({
        ...f,
        customer_name: res.data.name,
        customer_mobile: res.data.mobile,
      }));
    })();
  }, [token, enquiryId]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    if (!token || !flatId) {
              setError("Choose an available flat.");
      return;
    }
    setError(null);
    try {
      const res = await createBooking(token, {
        enquiry_id: enquiryId ? Number(enquiryId) : null,
        flat_id: flatId,
        ...form,
        agreement_value: Number(form.agreement_value),
        booking_amount: Number(form.booking_amount),
        next_follow_up_at: form.next_follow_up_at || null,
      });
      navigate(`/customers/bookings/${res.data.id}`);
    } catch (err) {
      setError(toUserMessage(err, "Could not save booking"));
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Customers / Bookings</p>
          <h1 className={styles.title}>New booking</h1>
        </div>
        <Button variant="ghost" onClick={() => navigate("/customers/bookings")}>
          Back
        </Button>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}

      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <div className={billStyles.grid}>
          <Input
            label="Customer name"
            name="customer_name"
            value={form.customer_name}
            onChange={(e) => setForm({ ...form, customer_name: e.target.value })}
            required
          />
          <Input
            label="Mobile"
            name="customer_mobile"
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
            title="Mobile number"
            required
          />
          <label className={billStyles.field}>
            <span>Wing</span>
            <select value={wing} onChange={(e) => setWing(e.target.value)}>
              {wings.map((w) => (
                <option key={w} value={w}>
                  {w}
                </option>
              ))}
            </select>
          </label>
          <Input
            label="Agreement value"
            name="agreement_value"
            type="number"
            value={form.agreement_value}
            onChange={(e) => setForm({ ...form, agreement_value: e.target.value })}
            required
          />
          <Input
            label="Booking amount"
            name="booking_amount"
            type="number"
            value={form.booking_amount}
            onChange={(e) => setForm({ ...form, booking_amount: e.target.value })}
            required
          />
          <Input
            label="Parking"
            name="parking"
            value={form.parking}
            onChange={(e) => setForm({ ...form, parking: e.target.value })}
          />
          <Input
            label="Paid by"
            name="paid_by"
            value={form.paid_by}
            onChange={(e) => setForm({ ...form, paid_by: e.target.value })}
          />
          <Input
            label="Booking date"
            name="booking_date"
            type="date"
            value={form.booking_date}
            onChange={(e) => setForm({ ...form, booking_date: e.target.value })}
            required
          />
          <Input
            label="Next follow-up"
            name="next_follow_up_at"
            type="date"
            value={form.next_follow_up_at}
            onChange={(e) => setForm({ ...form, next_follow_up_at: e.target.value })}
          />
          <Input
            label="Follow-up task"
            name="next_follow_up_task"
            value={form.next_follow_up_task}
            onChange={(e) => setForm({ ...form, next_follow_up_task: e.target.value })}
          />
        </div>

        <div>
          <h2>
            Wing {wing} availability
            {selected ? ` · selected ${selected.wing}-${selected.number}` : ""}
          </h2>
          <p className={board.flatLegend}>
            <span>
              <i className={board.legendAvailable} /> Available
            </span>
            <span>
              <i className={board.legendReserved} /> Reserved
            </span>
            <span>
              <i className={board.legendBooked} /> Booked
            </span>
          </p>
          <div className={board.flatGrid}>
            {flats.map((flat) => {
              const booked = flat.status === "booked";
              const reserved = flat.status === "reserved";
              const taken = booked || reserved;
              const active = flat.id === flatId;
              const tileClass = [
                board.flatTile,
                booked
                  ? board.flatTileBooked
                  : reserved
                    ? board.flatTileReserved
                    : board.flatTileAvailable,
                active ? board.flatTileSelected : "",
              ]
                .filter(Boolean)
                .join(" ");
              return (
                <button
                  key={flat.id}
                  type="button"
                  disabled={taken}
                  aria-disabled={taken}
                  aria-pressed={active}
                  title={
                    booked
                      ? `${flat.wing}-${flat.number} is booked`
                      : reserved
                        ? `${flat.wing}-${flat.number} is reserved`
                        : `Select ${flat.wing}-${flat.number}`
                  }
                  className={tileClass}
                  onClick={() => setFlatId(flat.id)}
                >
                  <strong>
                    {flat.wing}-{flat.number}
                  </strong>
                  <span>
                    {booked ? "Booked" : reserved ? "Reserved" : flat.configuration}
                  </span>
                </button>
              );
            })}
          </div>
          {selected ? (
            <p className={styles.lede}>
              {selected.configuration} · {selected.carpet_area} sq ft
            </p>
          ) : null}
        </div>

        <Button type="submit">Save booking</Button>
      </form>
    </div>
  );
}
