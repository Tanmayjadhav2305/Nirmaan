import { useEffect, useMemo, useState, type FormEvent } from "react";
import { Link, useNavigate, useParams, useSearchParams } from "react-router-dom";
import {
  BOOKING_STAGES,
  addBookingNote,
  addBookingPayment,
  addBookingRefund,
  approveBooking,
  approveBookingPayment,
  cancelBooking,
  createBooking,
  fetchBooking,
  fetchBookings,
  fetchEnquiry,
  fetchFlats,
  fetchPaymentModes,
  rejectBookingPayment,
  updateBookingStage,
  type Booking,
  type Flat,
  type PaymentMode,
} from "../api/customers";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { Input } from "../components/ui/Input";
import billStyles from "./BillsPage.module.css";
import board from "./CustomersBoard.module.css";
import styles from "./DeliveriesPage.module.css";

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
        <span className={badgeClass(booking.follow_up_badge)}>
          {booking.follow_up_badge ?? "done"}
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

export function BookingsPage() {
  const { token, projectId } = useAuth();
  const navigate = useNavigate();
  const [rows, setRows] = useState<Booking[]>([]);
  const [kanban, setKanban] = useState<Record<string, Booking[]>>({});
  const [summary, setSummary] = useState({ booked: 0, total: 0 });
  const [view, setView] = useState<"kanban" | "table">("kanban");
  const [error, setError] = useState<string | null>(null);

  async function load() {
    if (!token) return;
    try {
      const res = await fetchBookings(token);
      setRows(res.data);
      setKanban(res.kanban);
      setSummary(res.summary);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load bookings");
    }
  }

  useEffect(() => {
    void load();
  }, [token, projectId]);

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Customers</p>
          <h1 className={styles.title}>Bookings</h1>
          <p className={styles.lede}>
            {summary.booked} of {summary.total} flats booked.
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
          <Button onClick={() => navigate("/customers/bookings/new")}>+ New booking</Button>
        </div>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}

      {view === "kanban" ? (
        <div className={board.board}>
          {BOOKING_STAGES.map((stage) => {
            const cards = kanban[stage.key] ?? [];
            return (
              <section key={stage.key} className={board.column}>
                <div className={board.columnHeader}>
                  <h2>{stage.label}</h2>
                  <span>{cards.length}</span>
                </div>
                {cards.map((booking) => (
                  <BookingCard
                    key={booking.id}
                    booking={booking}
                    onOpen={(id) => navigate(`/customers/bookings/${id}`)}
                  />
                ))}
                {!cards.length ? <p className={styles.empty}>No cards</p> : null}
              </section>
            );
          })}
        </div>
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Customer</th>
                <th>Flat</th>
                <th>Stage</th>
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
                  <td>{row.stage.replaceAll("_", " ")}</td>
                  <td>₹{row.agreement_value.toLocaleString("en-IN")}</td>
                  <td>{row.booking_date}</td>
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
                    No bookings yet.{" "}
                    <Link to="/customers/bookings/new">Create one</Link>
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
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
  const canApprove = hasRole("mc", "ks");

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
      setError(err instanceof Error ? err.message : "Failed to load booking");
    }
  }

  useEffect(() => {
    void load();
  }, [token, id]);

  async function onStage(stage: string) {
    if (!token || !booking || stage === "cancelled") return;
    try {
      const res = await updateBookingStage(token, booking.id, stage);
      setBooking((prev) =>
        prev
          ? {
              ...prev,
              ...res.data,
              notes: prev.notes,
              payments: prev.payments,
              refunds: prev.refunds,
            }
          : res.data,
      );
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not move stage");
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
      setError(err instanceof Error ? err.message : "Could not save note");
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
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Customers / Bookings</p>
          <h1 className={styles.title}>{booking.customer_name}</h1>
          <p className={styles.lede}>
            {booking.flat?.label} · {booking.customer_mobile} · approval{" "}
            {booking.approval_status ?? "—"} · payment {booking.payment_status ?? "—"}
          </p>
        </div>
        <div className={board.actions}>
          {booking.stage !== "cancelled" ? (
            <select
              className={board.stageSelect}
              value={booking.stage}
              onChange={(e) => void onStage(e.target.value)}
            >
              {BOOKING_STAGES.filter((s) => s.key !== "cancelled").map((s) => (
                <option key={s.key} value={s.key}>
                  {s.label}
                </option>
              ))}
            </select>
          ) : (
            <span className={styles.empty}>Cancelled</span>
          )}
          <Button variant="ghost" onClick={() => navigate("/customers/bookings")}>
            Back
          </Button>
        </div>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}

      {canApprove && booking.approval_status === "pending" ? (
        <div className={billStyles.actions}>
          <Button
            onClick={async () => {
              if (!token) return;
              await approveBooking(token, booking.id);
              await load();
            }}
          >
            Approve booking
          </Button>
        </div>
      ) : null}

      {canApprove && booking.stage !== "cancelled" && booking.approval_status === "approved" ? (
        <div className={billStyles.actions}>
          <Button
            variant="ghost"
            onClick={async () => {
              if (!token) return;
              const reason = window.prompt("Cancel reason (required)?");
              if (!reason) return;
              await cancelBooking(token, booking.id, reason);
              await load();
            }}
          >
            Cancel booking
          </Button>
        </div>
      ) : null}

      <div className={board.detailLayout}>
        <section className={board.panel}>
          <h2>Payment ledger</h2>
          {booking.approval_status === "approved" && booking.stage !== "cancelled" ? (
            <form
              className={billStyles.grid}
              onSubmit={async (e) => {
                e.preventDefault();
                if (!token) return;
                try {
                  await addBookingPayment(token, booking.id, {
                    amount: Number(pay.amount),
                    payment_mode_id: Number(pay.payment_mode_id),
                    paid_on: pay.paid_on,
                    reference: pay.reference || null,
                    notes: pay.notes || null,
                  });
                  setPay((p) => ({ ...p, amount: "", reference: "", notes: "" }));
                  await load();
                } catch (err) {
                  setError(err instanceof Error ? err.message : "Could not add payment");
                }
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
              <Button type="submit">Add payment (needs approval)</Button>
            </form>
          ) : null}

          <div className={styles.tableWrap}>
            <table className={styles.table}>
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Amount</th>
                  <th>Mode</th>
                  <th>Status</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                {(booking.payments ?? []).map((p) => (
                  <tr key={p.id}>
                    <td>{p.paid_on}</td>
                    <td>₹{p.amount.toLocaleString("en-IN")}</td>
                    <td>{p.mode}</td>
                    <td>{p.approval_status}</td>
                    <td>
                      {canApprove && p.approval_status === "pending" ? (
                        <div className={billStyles.actions}>
                          <Button
                            onClick={async () => {
                              if (!token) return;
                              await approveBookingPayment(token, booking.id, p.id);
                              await load();
                            }}
                          >
                            Approve
                          </Button>
                          <Button
                            variant="ghost"
                            onClick={async () => {
                              if (!token) return;
                              const reason = window.prompt("Reason?");
                              if (!reason) return;
                              await rejectBookingPayment(token, booking.id, p.id, reason);
                              await load();
                            }}
                          >
                            Reject
                          </Button>
                        </div>
                      ) : null}
                    </td>
                  </tr>
                ))}
                {!booking.payments?.length ? (
                  <tr>
                    <td colSpan={5} className={styles.emptyCell}>
                      No ledger entries yet.
                    </td>
                  </tr>
                ) : null}
              </tbody>
            </table>
          </div>

          {booking.stage === "cancelled" && canApprove ? (
            <>
              <h2>Refunds (refundable ₹{(booking.refundable ?? 0).toLocaleString("en-IN")})</h2>
              <form
                className={billStyles.grid}
                onSubmit={async (e) => {
                  e.preventDefault();
                  if (!token) return;
                  try {
                    await addBookingRefund(token, booking.id, {
                      amount: Number(refund.amount),
                      payment_mode_id: refund.payment_mode_id
                        ? Number(refund.payment_mode_id)
                        : null,
                      comments: refund.comments || null,
                    });
                    setRefund({ amount: "", payment_mode_id: "", comments: "" });
                    await load();
                  } catch (err) {
                    setError(err instanceof Error ? err.message : "Could not create refund");
                  }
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
                  label="Comments / forfeiture note"
                  value={refund.comments}
                  onChange={(e) => setRefund({ ...refund, comments: e.target.value })}
                />
                <Button type="submit">Request refund</Button>
              </form>
              {(booking.refunds ?? []).map((r) => (
                <div key={r.id} className={styles.proof}>
                  <span>
                    ₹{r.amount.toLocaleString("en-IN")} · {r.status}
                  </span>
                  <span>{r.comments ?? r.rejection_reason ?? ""}</span>
                </div>
              ))}
            </>
          ) : null}

          <h2>Notes & timeline</h2>
          <form className={billStyles.grid} onSubmit={onNote}>
            <label className={billStyles.field} style={{ gridColumn: "1 / -1" }}>
              <span>New note after call</span>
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
              <p className={styles.empty}>No timeline entries yet.</p>
            ) : null}
          </div>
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
            <span>Approved received</span>
            <strong>
              ₹{(booking.received_approved ?? booking.booking_amount).toLocaleString("en-IN")} (
              {booking.received_pct ?? 0}%)
            </strong>
          </div>
          <div className={board.meta}>
            <span>Payment status</span>
            <strong>{booking.payment_status ?? "—"}</strong>
          </div>
          <div className={board.meta}>
            <span>Next follow-up</span>
            <strong>
              {booking.next_follow_up_at
                ? new Date(booking.next_follow_up_at).toLocaleDateString()
                : "Cleared"}
            </strong>
          </div>
          {booking.cancel_reason ? (
            <div className={board.meta}>
              <span>Cancel reason</span>
              <strong>{booking.cancel_reason}</strong>
            </div>
          ) : null}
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
  const [wing, setWing] = useState("B");
  const [flats, setFlats] = useState<Flat[]>([]);
  const [flatId, setFlatId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [form, setForm] = useState({
    customer_name: "",
    customer_mobile: "",
    agreement_value: "7850000",
    parking: "1 covered",
    booking_amount: "200000",
    paid_by: "",
    booking_date: new Date().toISOString().slice(0, 10),
    next_follow_up_at: "",
    next_follow_up_task: "Share draft agreement",
  });

  const selected = useMemo(
    () => flats.find((f) => f.id === flatId) ?? null,
    [flats, flatId],
  );

  useEffect(() => {
    if (!token) return;
    void (async () => {
      const res = await fetchFlats(token, wing);
      setWings(res.wings.length ? res.wings : [wing]);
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
      setError("Select an available flat.");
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
      setError(err instanceof Error ? err.message : "Could not save booking");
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
            onChange={(e) => setForm({ ...form, customer_mobile: e.target.value })}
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
          <div className={billStyles.grid}>
            {flats.map((flat) => {
              const taken = flat.status === "booked" || flat.status === "reserved";
              const active = flat.id === flatId;
              return (
                <button
                  key={flat.id}
                  type="button"
                  disabled={taken}
                  className={`${billStyles.tab} ${active ? billStyles.tabActive : ""}`}
                  onClick={() => setFlatId(flat.id)}
                >
                  {flat.wing}-{flat.number}
                  <div>
                    {flat.status === "booked"
                      ? "Booked"
                      : flat.status === "reserved"
                        ? "Reserved"
                        : flat.configuration}
                  </div>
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

        <Button type="submit">Save booking (awaits Accounts/Owner approval)</Button>
      </form>
    </div>
  );
}
