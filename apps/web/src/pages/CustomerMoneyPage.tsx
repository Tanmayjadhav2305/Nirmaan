import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import {
  approveBooking,
  approveBookingPayment,
  approveBookingRefund,
  fetchCustomerMoney,
  rejectBooking,
  rejectBookingPayment,
  rejectBookingRefund,
} from "../api/customers";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";

type MoneyData = Awaited<ReturnType<typeof fetchCustomerMoney>>;

export function CustomerMoneyPage() {
  const { token, projectId, hasRole } = useAuth();
  const navigate = useNavigate();
  const [data, setData] = useState<MoneyData | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function load() {
    if (!token) return;
    try {
      setData(await fetchCustomerMoney(token));
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load");
    }
  }

  useEffect(() => {
    void load();
  }, [token, projectId]);

  if (!hasRole("ks", "mc")) {
    return (
      <div className={styles.page}>
        <p className={styles.lede}>Accounts / Owner only.</p>
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Accounts</p>
          <h1 className={styles.title}>Customer money</h1>
          <p className={styles.lede}>
            Approve bookings & payments, manage cancellations and refunds.
          </p>
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <div className={styles.summaries}>
        <div className={styles.summaryCard}>
          <div className={styles.summaryTop}>
            <span>Booking approvals</span>
            <strong>{data?.summary.pending_booking_approvals ?? 0}</strong>
          </div>
        </div>
        <div className={styles.summaryCard}>
          <div className={styles.summaryTop}>
            <span>Payment approvals</span>
            <strong>{data?.summary.pending_payment_approvals ?? 0}</strong>
          </div>
        </div>
        <div className={styles.summaryCard}>
          <div className={styles.summaryTop}>
            <span>Refunds pending</span>
            <strong>{data?.summary.pending_refunds ?? 0}</strong>
          </div>
        </div>
        <div className={styles.summaryCard}>
          <div className={styles.summaryTop}>
            <span>Cancelled</span>
            <strong>{data?.summary.cancelled ?? 0}</strong>
          </div>
        </div>
      </div>

      <section className={billStyles.formCard}>
        <h2>Pending booking approvals</h2>
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Flat</th>
                <th>Agreement</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {(data?.pending_bookings ?? []).map((b) => (
                <tr key={b.id}>
                  <td>
                    {b.customer_name}
                    <div className={styles.empty}>{b.customer_mobile}</div>
                  </td>
                  <td>{b.flat?.label ?? "—"}</td>
                  <td>₹{b.agreement_value.toLocaleString("en-IN")}</td>
                  <td>
                    <div className={billStyles.actions}>
                      <Button
                        onClick={async () => {
                          if (!token) return;
                          await approveBooking(token, b.id);
                          await load();
                        }}
                      >
                        Approve
                      </Button>
                      <Button
                        variant="ghost"
                        onClick={async () => {
                          if (!token) return;
                          const reason = window.prompt("Rejection reason?");
                          if (!reason) return;
                          await rejectBooking(token, b.id, reason);
                          await load();
                        }}
                      >
                        Reject
                      </Button>
                      <Button variant="ghost" onClick={() => navigate(`/customers/bookings/${b.id}`)}>
                        Open
                      </Button>
                    </div>
                  </td>
                </tr>
              ))}
              {!data?.pending_bookings.length ? (
                <tr>
                  <td colSpan={4} className={styles.emptyCell}>
                    None pending.
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      </section>

      <section className={billStyles.formCard}>
        <h2>Pending payment approvals</h2>
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Amount</th>
                <th>Mode</th>
                <th>Date</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {(data?.pending_payments ?? []).map((p) => (
                <tr key={p.id}>
                  <td>{p.customer_name}</td>
                  <td>₹{p.amount.toLocaleString("en-IN")}</td>
                  <td>{p.mode ?? "—"}</td>
                  <td>{p.paid_on ?? "—"}</td>
                  <td>
                    <div className={billStyles.actions}>
                      <Button
                        onClick={async () => {
                          if (!token) return;
                          await approveBookingPayment(token, p.booking_id, p.id);
                          await load();
                        }}
                      >
                        Approve
                      </Button>
                      <Button
                        variant="ghost"
                        onClick={async () => {
                          if (!token) return;
                          const reason = window.prompt("Rejection reason?");
                          if (!reason) return;
                          await rejectBookingPayment(token, p.booking_id, p.id, reason);
                          await load();
                        }}
                      >
                        Reject
                      </Button>
                    </div>
                  </td>
                </tr>
              ))}
              {!data?.pending_payments.length ? (
                <tr>
                  <td colSpan={5} className={styles.emptyCell}>
                    None pending.
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      </section>

      <section className={billStyles.formCard}>
        <h2>Pending refunds</h2>
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Amount</th>
                <th>Comments</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              {(data?.pending_refunds ?? []).map((r) => (
                <tr key={r.id}>
                  <td>{r.customer_name}</td>
                  <td>₹{r.amount.toLocaleString("en-IN")}</td>
                  <td>{r.comments ?? "—"}</td>
                  <td>
                    <div className={billStyles.actions}>
                      <Button
                        onClick={async () => {
                          if (!token) return;
                          await approveBookingRefund(token, r.booking_id, r.id, {
                            paid_on: new Date().toISOString().slice(0, 10),
                          });
                          await load();
                        }}
                      >
                        Mark paid
                      </Button>
                      <Button
                        variant="ghost"
                        onClick={async () => {
                          if (!token) return;
                          const reason = window.prompt("Rejection reason?");
                          if (!reason) return;
                          await rejectBookingRefund(token, r.booking_id, r.id, reason);
                          await load();
                        }}
                      >
                        Reject
                      </Button>
                    </div>
                  </td>
                </tr>
              ))}
              {!data?.pending_refunds.length ? (
                <tr>
                  <td colSpan={4} className={styles.emptyCell}>
                    None pending.
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      </section>

      <section className={billStyles.formCard}>
        <h2>Cancelled bookings</h2>
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Flat</th>
                <th>Reason</th>
                <th>Refundable</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              {(data?.cancelled ?? []).map((b) => (
                <tr key={b.id}>
                  <td>{b.customer_name}</td>
                  <td>{b.flat?.label ?? "—"}</td>
                  <td>{b.cancel_reason ?? "—"}</td>
                  <td>₹{b.refundable.toLocaleString("en-IN")}</td>
                  <td>
                    <Button variant="ghost" onClick={() => navigate(`/customers/bookings/${b.id}`)}>
                      Open / refund
                    </Button>
                  </td>
                </tr>
              ))}
              {!data?.cancelled.length ? (
                <tr>
                  <td colSpan={5} className={styles.emptyCell}>
                    No cancellations.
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
