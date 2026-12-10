import { useCallback, useEffect, useState, type ReactNode } from "react";
import { useNavigate } from "react-router-dom";
import {
  approveBooking,
  approveBookingPayment,
  approveBookingRefund,
  fetchCustomerMoney,
  fetchCustomerMoneySection,
  rejectBooking,
  rejectBookingPayment,
  rejectBookingRefund,
  isOverpaymentError,
  type MoneySectionKey,
  type MoneySections,
} from "../api/customers";
import { EMPTY_META, type PageMeta } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { ReasonDialog } from "../components/ui/ReasonDialog";
import { useToast } from "../components/ui/Toast";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";
import { fmtDate, todayIso } from "./billingUi";
import { toUserMessage } from "../api/errors";


type MoneyData = Awaited<ReturnType<typeof fetchCustomerMoney>>;

const PREVIEW_ROWS = 5;

const SUMMARY_KEYS: Array<{ section: MoneySectionKey; summary: keyof MoneyData["summary"]; label: string }> = [
  { section: "pending_bookings", summary: "pending_booking_approvals", label: "Booking approvals" },
  { section: "pending_payments", summary: "pending_payment_approvals", label: "Payment approvals" },
  { section: "pending_refunds", summary: "pending_refunds", label: "Refunds pending" },
  { section: "cancelled", summary: "cancelled", label: "Cancelled" },
];

type Rejecting = {
  title: string;
  description?: string;
  confirm: string;
  run: (reason: string) => Promise<void>;
};

const inr = (n: number) => `₹${n.toLocaleString("en-IN")}`;

export function CustomerMoneyPage() {
  const { token, projectId, hasRole } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  const [data, setData] = useState<MoneyData | null>(null);
  const [q, setQ] = useState("");
  const [expanded, setExpanded] = useState<MoneySectionKey | null>(null);
  const [expandedRows, setExpandedRows] = useState<unknown[]>([]);
  const [expandedMeta, setExpandedMeta] = useState<PageMeta>(EMPTY_META);
  const [expandedPage, setExpandedPage] = useState(1);
  const [busyId, setBusyId] = useState<string | null>(null);
  const [rejecting, setRejecting] = useState<Rejecting | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    try {
      setData(await fetchCustomerMoney(token, { q, limit: PREVIEW_ROWS }));
      setError(null);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load"));
    }
  }, [token, q]);

  const loadExpanded = useCallback(async () => {
    if (!token || !expanded) return;
    try {
      const res = await fetchCustomerMoneySection(token, expanded, { q, page: expandedPage });
      setExpandedRows(res.data);
      setExpandedMeta(res.meta);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load"));
    }
  }, [token, expanded, q, expandedPage]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  useEffect(() => {
    void loadExpanded();
  }, [loadExpanded, projectId]);

  useEffect(() => {
    setExpanded(null);
  }, [projectId]);

  function rowsFor<K extends MoneySectionKey>(key: K): MoneySections[K] {
    if (expanded === key) return expandedRows as MoneySections[K];
    return (data?.[key] ?? []) as MoneySections[K];
  }

  function toggle(key: MoneySectionKey) {
    setExpandedPage(1);
    setExpandedRows([]);
    setExpanded((cur) => (cur === key ? null : key));
  }

  async function run(id: string, action: () => Promise<unknown>, success: string) {
    setBusyId(id);
    try {
      await action();
      toast.success(success);
      await Promise.all([load(), loadExpanded()]);
    } catch (err) {
      toast.error(toUserMessage(err, "Action failed"));
    } finally {
      setBusyId(null);
    }
  }

  /** Approves; if the payment would exceed the agreement value, asks for an authorization reason first. */
  async function approvePayment(id: string, bookingId: number, paymentId: number) {
    if (!token) return;
    setBusyId(id);
    try {
      await approveBookingPayment(token, bookingId, paymentId);
      toast.success("Payment approved");
      await Promise.all([load(), loadExpanded()]);
    } catch (err) {
      if (isOverpaymentError(err)) {
        setRejecting({
          title: "Authorize overpayment",
          description: err.message,
          confirm: "Authorize and approve",
          run: async (reason) => {
            await run(
              id,
              () => approveBookingPayment(token, bookingId, paymentId, reason),
              "Payment approved with overpayment authorization",
            );
            setRejecting(null);
          },
        });
      } else {
        toast.error(toUserMessage(err, "Action failed"));
      }
    } finally {
      setBusyId(null);
    }
  }

  function askReject(title: string, id: string, action: (reason: string) => Promise<unknown>, success: string) {
    setRejecting({
      title,
      confirm: "Reject",
      run: async (reason) => {
        await run(id, () => action(reason), success);
        setRejecting(null);
      },
    });
  }

  if (!hasRole("ks", "mc")) {
    return (
      <div className={styles.page}>
        <p className={styles.lede}>You do not have access to this page.</p>
      </div>
    );
  }

  function section(key: MoneySectionKey, title: string, total: number, emptyText: string, table: ReactNode) {
    const isExpanded = expanded === key;
    return (
      <section className={billStyles.formCard} id={key}>
        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
          <h2>
            {title} <span className={styles.empty}>({total})</span>
          </h2>
          {total > PREVIEW_ROWS || isExpanded ? (
            <Button variant="ghost" onClick={() => toggle(key)}>
              {isExpanded ? "Show less" : `View all ${total}`}
            </Button>
          ) : null}
        </div>
        {total === 0 ? <p className={styles.empty}>{q ? "Nothing matches this search." : emptyText}</p> : table}
        {isExpanded ? (
          <Pager meta={expandedMeta} noun="rows" onPage={setExpandedPage} />
        ) : null}
      </section>
    );
  }

  const summary = data?.summary;

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Accounts</p>
          <h1 className={styles.title}>Customer money</h1>
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <div className={styles.summaries}>
        {SUMMARY_KEYS.map((k) => (
          <a key={k.section} href={`#${k.section}`} className={styles.summaryCard} style={{ textDecoration: "none" }}>
            <div className={styles.summaryTop}>
              <span>{k.label}</span>
              <strong>{summary?.[k.summary] ?? 0}</strong>
            </div>
          </a>
        ))}
      </div>

      <ListToolbar>
        <SearchInput
          value={q}
          onChange={(next) => {
            setQ(next);
            setExpandedPage(1);
          }}
          placeholder="Search customer, mobile, flat, reference"
        />
      </ListToolbar>

      {section(
        "pending_bookings",
        "Pending booking approvals",
        summary?.pending_booking_approvals ?? 0,
        "No bookings waiting for approval.",
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Flat</th>
                <th>Agreement</th>
                <th>Booking amount</th>
                <th>Booked on</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {rowsFor("pending_bookings").map((b) => {
                const id = `b${b.id}`;
                return (
                  <tr key={b.id}>
                    <td>
                      {b.customer_name}
                      <div className={styles.empty}>{b.customer_mobile}</div>
                    </td>
                    <td>{b.flat?.label ?? "—"}</td>
                    <td>{inr(b.agreement_value)}</td>
                    <td>{inr(b.booking_amount)}</td>
                    <td>{fmtDate(b.booking_date)}</td>
                    <td>
                      <div className={billStyles.actions}>
                        <Button
                          disabled={busyId === id}
                          onClick={() => token && void run(id, () => approveBooking(token, b.id), "Booking approved")}
                        >
                          Approve
                        </Button>
                        <Button
                          variant="ghost"
                          disabled={busyId === id}
                          onClick={() =>
                            token &&
                            askReject(
                              `Reject booking for ${b.customer_name}?`,
                              id,
                              (reason) => rejectBooking(token, b.id, reason),
                              "Booking rejected",
                            )
                          }
                        >
                          Reject
                        </Button>
                        <Button variant="ghost" onClick={() => navigate(`/customers/bookings/${b.id}`)}>
                          Open
                        </Button>
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>,
      )}

      {section(
        "pending_payments",
        "Pending payment approvals",
        summary?.pending_payment_approvals ?? 0,
        "No payments waiting for approval.",
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Amount</th>
                <th>Mode</th>
                <th>Reference</th>
                <th>Paid on</th>
                <th>Entered by</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {rowsFor("pending_payments").map((p) => {
                const id = `p${p.id}`;
                return (
                  <tr key={p.id}>
                    <td>{p.customer_name}</td>
                    <td>{inr(p.amount)}</td>
                    <td>{p.mode ?? "—"}</td>
                    <td className={styles.mono}>{p.reference ?? "—"}</td>
                    <td>{fmtDate(p.paid_on)}</td>
                    <td>{p.created_by ?? "—"}</td>
                    <td>
                      <div className={billStyles.actions}>
                        <Button
                          disabled={busyId === id}
                          onClick={() =>
                            token &&
                            void approvePayment(id, p.booking_id, p.id)
                          }
                        >
                          Approve
                        </Button>
                        <Button
                          variant="ghost"
                          disabled={busyId === id}
                          onClick={() =>
                            token &&
                            askReject(
                              `Reject ${inr(p.amount)} from ${p.customer_name ?? "customer"}?`,
                              id,
                              (reason) => rejectBookingPayment(token, p.booking_id, p.id, reason),
                              "Payment rejected",
                            )
                          }
                        >
                          Reject
                        </Button>
                        <Button variant="ghost" onClick={() => navigate(`/customers/bookings/${p.booking_id}`)}>
                          Open
                        </Button>
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>,
      )}

      {section(
        "pending_refunds",
        "Pending refunds",
        summary?.pending_refunds ?? 0,
        "No refunds pending.",
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Amount</th>
                <th>Mode</th>
                <th>Comments</th>
                <th>Requested by</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {rowsFor("pending_refunds").map((r) => {
                const id = `r${r.id}`;
                return (
                  <tr key={r.id}>
                    <td>{r.customer_name}</td>
                    <td>{inr(r.amount)}</td>
                    <td>{r.mode ?? "—"}</td>
                    <td>{r.comments ?? "—"}</td>
                    <td>{r.created_by ?? "—"}</td>
                    <td>
                      <div className={billStyles.actions}>
                        <Button
                          disabled={busyId === id}
                          onClick={() =>
                            token &&
                            void run(
                              id,
                              () => approveBookingRefund(token, r.booking_id, r.id, { paid_on: todayIso() }),
                              "Refund marked paid",
                            )
                          }
                        >
                          Mark paid
                        </Button>
                        <Button
                          variant="ghost"
                          disabled={busyId === id}
                          onClick={() =>
                            token &&
                            askReject(
                              `Reject refund of ${inr(r.amount)}?`,
                              id,
                              (reason) => rejectBookingRefund(token, r.booking_id, r.id, reason),
                              "Refund rejected",
                            )
                          }
                        >
                          Reject
                        </Button>
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>,
      )}

      {section(
        "cancelled",
        "Cancelled bookings",
        summary?.cancelled ?? 0,
        "No cancellations.",
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Flat</th>
                <th>Reason</th>
                <th>Cancelled</th>
                <th>Available to refund</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              {rowsFor("cancelled").map((b) => (
                <tr key={b.id}>
                  <td>{b.customer_name}</td>
                  <td>{b.flat?.label ?? "—"}</td>
                  <td>{b.cancel_reason ?? "—"}</td>
                  <td>{fmtDate(b.cancelled_at)}</td>
                  <td>{inr(b.available_to_refund ?? b.refundable)}</td>
                  <td>
                    <Button variant="ghost" onClick={() => navigate(`/customers/bookings/${b.id}`)}>
                      Open / refund
                    </Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>,
      )}

      {rejecting ? (
        <ReasonDialog
          title={rejecting.title}
          description={rejecting.description ?? "The reason is saved in the record's history."}
          confirmLabel={rejecting.confirm}
          onConfirm={rejecting.run}
          onClose={() => setRejecting(null)}
        />
      ) : null}
    </div>
  );
}
