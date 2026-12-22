import { apiRequest } from "./client";
import { toQuery, type PageMeta } from "./paging";

export type Enquiry = {
  id: number;
  name: string;
  mobile: string;
  looking_for: string[] | null;
  budget: string | null;
  interest: string | null;
  came_through: string | null;
  plans_to_visit_office: string | null;
  notes: string | null;
  status: string;
  /** Statuses this enquiry may move to next (server-enforced). */
  allowed_statuses?: string[];
  lost_reason?: string | null;
  site_visit_at: string | null;
  office_visit_at: string | null;
  next_follow_up_at?: string | null;
  next_follow_up_task?: string | null;
  follow_up_badge?: string;
  booking_id?: number | null;
  type?: "enquiry";
  activities?: Array<{
    id: number;
    type: string;
    body: string | null;
    user: string | null;
    created_at: string | null;
  }>;
};

export const ENQUIRY_STATUSES = [
  { key: "new", label: "New" },
  { key: "in_talks", label: "In talks" },
  { key: "visit_scheduled", label: "Visit scheduled" },
  { key: "visited", label: "Visited" },
  { key: "on_hold", label: "On hold" },
  { key: "lost", label: "Lost" },
  { key: "booked", label: "Booked" },
] as const;

export function enquiryStatusLabel(key: string | null | undefined) {
  return ENQUIRY_STATUSES.find((s) => s.key === key)?.label ?? key ?? "—";
}

export type Flat = {
  id: number;
  wing: string;
  number: string;
  floor: number | null;
  configuration: string | null;
  carpet_area: number | null;
  status: string;
};

export type BookingNote = {
  id: number;
  body: string;
  task: string | null;
  next_follow_up_at: string | null;
  user: string | null;
  created_at: string | null;
};

export type BookingPayment = {
  id: number;
  booking_id: number;
  amount: number;
  paid_on: string | null;
  reference: string | null;
  notes: string | null;
  approval_status: string;
  rejection_reason?: string | null;
  mode: string | null;
  payment_mode_id: number;
  created_by: string | null;
  approved_by?: string | null;
  approved_at?: string | null;
  overpayment_reason?: string | null;
  overpayment_authorized_by?: string | null;
  created_at: string | null;
};

export type BookingStageChange = {
  id: number;
  from_stage: string;
  to_stage: string;
  is_override: boolean;
  reason: string | null;
  user: string | null;
  created_at: string | null;
};

export type BookingRefund = {
  id: number;
  booking_id: number;
  amount: number;
  comments: string | null;
  status: string;
  rejection_reason?: string | null;
  mode: string | null;
  payment_mode_id: number | null;
  paid_on: string | null;
  reference: string | null;
  created_by: string | null;
  reviewed_by?: string | null;
  created_at: string | null;
};

export type Booking = {
  id: number;
  customer_name: string;
  customer_mobile: string;
  agreement_value: number;
  booking_amount: number;
  parking?: string | null;
  paid_by?: string | null;
  booking_date: string;
  stage: string;
  /** The only stage a normal move may go to; null when pending, cancelled or final. */
  next_stage?: string | null;
  agreement_registration_no?: string | null;
  agreement_registered_on?: string | null;
  possession_on?: string | null;
  approval_status?: string;
  payment_status?: string;
  received_approved?: number;
  /** Approved receipts minus paid refunds. */
  refundable?: number;
  /** Refundable minus amounts already reserved by pending refunds. */
  available_to_refund?: number;
  stage_history?: BookingStageChange[];
  cancel_reason?: string | null;
  cancelled_at?: string | null;
  next_follow_up_at: string | null;
  next_follow_up_task: string | null;
  follow_up_badge?: "overdue" | "due" | "upcoming" | "done";
  received_pct?: number;
  enquiry_id: number | null;
  type?: "booking";
  kind?: string;
  title?: string;
  href?: string;
  status?: string;
  latest_note?: { body: string; task: string | null; created_at: string | null } | null;
  notes?: BookingNote[];
  payments?: BookingPayment[];
  refunds?: BookingRefund[];
  flat: {
    id: number;
    label: string;
    wing: string;
    number: string;
    configuration: string | null;
    carpet_area: number | null;
  } | null;
};

export type FollowUpItem = Booking & {
  kind: "booking" | "enquiry";
  title?: string;
};

export type PaymentMode = {
  id: number;
  project_id: number;
  name: string;
  is_active: boolean;
};

export const BOOKING_STAGES = [
  { key: "booked", label: "Booked" },
  { key: "agreement_pending", label: "Agreement pending" },
  { key: "agreement_registered", label: "Agreement registered" },
  { key: "possession", label: "Possession" },
  { key: "cancelled", label: "Cancelled" },
] as const;

export function stageLabel(key: string | null | undefined) {
  return BOOKING_STAGES.find((s) => s.key === key)?.label ?? key ?? "—";
}

export type EnquiryFilters = {
  status?: string;
  q?: string;
  interest?: string;
  came_through?: string;
  page?: number;
  per_page?: number;
};

export function fetchEnquiries(token: string, filters: EnquiryFilters = {}) {
  return apiRequest<{
    data: Enquiry[];
    meta: PageMeta;
    counts: Record<string, number>;
    sources: string[];
  }>(`/enquiries${toQuery(filters)}`, { token });
}

export function fetchEnquiry(token: string, id: number) {
  return apiRequest<{ data: Enquiry }>(`/enquiries/${id}`, { token });
}

export function createEnquiry(token: string, body: Record<string, unknown>) {
  return apiRequest<{ data: Enquiry }>("/enquiries", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateEnquiryStatus(
  token: string,
  id: number,
  body: { status: string; lost_reason?: string },
) {
  return apiRequest<{ data: Enquiry }>(`/enquiries/${id}/status`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function addEnquiryNote(
  token: string,
  id: number,
  body: { body: string; next_follow_up_at?: string | null; task?: string | null },
) {
  return apiRequest<{ data: Enquiry }>(`/enquiries/${id}/notes`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function markEnquiryFollowUpDone(token: string, id: number) {
  return apiRequest<{ data: Enquiry }>(`/enquiries/${id}/follow-up-done`, {
    method: "POST",
    token,
  });
}

export function scheduleEnquiryFollowUp(
  token: string,
  id: number,
  body: { next_follow_up_at: string; task?: string | null },
) {
  return apiRequest<{ data: Enquiry }>(`/enquiries/${id}/follow-up`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function clearEnquiryFollowUp(token: string, id: number, reason?: string) {
  return apiRequest<{ data: Enquiry }>(`/enquiries/${id}/follow-up/clear`, {
    method: "POST",
    token,
    body: JSON.stringify({ reason: reason ?? null }),
  });
}

export function fetchFlats(token: string, wing?: string) {
  const qs = wing ? `?wing=${encodeURIComponent(wing)}` : "";
  return apiRequest<{ wings: string[]; configurations: string[]; data: Flat[] }>(`/flats${qs}`, {
    token,
  });
}

export type BookingFilters = {
  q?: string;
  stage?: string;
  wing?: string;
  queue?: string;
  page?: number;
  per_page?: number;
};

export function fetchBookings(token: string, filters: BookingFilters = {}) {
  return apiRequest<{
    summary: {
      booked: number;
      total: number;
      pending_bookings?: number;
      pending_payments?: number;
      pending_refunds?: number;
    };
    data: Booking[];
    meta: PageMeta;
    kanban: Record<string, Booking[]>;
    stage_counts: Record<string, number>;
    wings: string[];
  }>(`/bookings${toQuery(filters)}`, { token });
}

export function fetchBooking(token: string, id: number) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}`, { token });
}

export function createBooking(token: string, body: Record<string, unknown>) {
  return apiRequest<{ data: Booking }>("/bookings", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export type StageChange = {
  stage: string;
  override?: boolean;
  reason?: string;
  confirm?: boolean;
  agreement_registration_no?: string;
  agreement_registered_on?: string;
  possession_on?: string;
};

export function updateBookingStage(token: string, id: number, change: StageChange) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/stage`, {
    method: "POST",
    token,
    body: JSON.stringify(change),
  });
}

export function addBookingNote(
  token: string,
  id: number,
  body: { body: string; next_follow_up_at?: string | null; task?: string | null },
) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/notes`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export type FollowUpBucket = "overdue" | "today" | "this_week";

export type FollowUpFilters = {
  q?: string;
  kind?: "" | "booking" | "enquiry";
  bucket?: FollowUpBucket;
  page?: number;
  per_page?: number;
};

/** Without `bucket` every bucket returns its first page; with it, one bucket is paged. */
export function fetchFollowUps(token: string, filters: FollowUpFilters = {}) {
  return apiRequest<{
    data: Partial<Record<FollowUpBucket, FollowUpItem[]>>;
    counts: Record<FollowUpBucket | "total", number>;
    meta: Partial<Record<FollowUpBucket, PageMeta>>;
  }>(`/bookings/follow-ups${toQuery(filters)}`, { token });
}

export function markFollowUpDone(token: string, id: number) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/follow-up-done`, {
    method: "POST",
    token,
  });
}

export function scheduleBookingFollowUp(
  token: string,
  id: number,
  body: { next_follow_up_at: string; task?: string | null },
) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/follow-up`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function clearBookingFollowUp(token: string, id: number, reason?: string) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/follow-up/clear`, {
    method: "POST",
    token,
    body: JSON.stringify({ reason: reason ?? null }),
  });
}

export function approveBooking(token: string, id: number) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/approve`, {
    method: "POST",
    token,
  });
}

export function rejectBooking(token: string, id: number, reason: string) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/reject`, {
    method: "POST",
    token,
    body: JSON.stringify({ reason }),
  });
}

export function cancelBooking(
  token: string,
  id: number,
  reason: string,
  enquiryFollowUp?: { at: string; task?: string },
) {
  return apiRequest<{ data: Booking; enquiry_reopened: boolean }>(`/bookings/${id}/cancel`, {
    method: "POST",
    token,
    body: JSON.stringify({
      reason,
      enquiry_follow_up_at: enquiryFollowUp?.at || null,
      enquiry_follow_up_task: enquiryFollowUp?.task || null,
    }),
  });
}

export function addBookingPayment(token: string, id: number, body: Record<string, unknown>) {
  return apiRequest<{ data: BookingPayment }>(`/bookings/${id}/payments`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export const OVERPAYMENT_CODE = "overpayment_requires_authorization";

/** Rejected with `code === OVERPAYMENT_CODE` when the payment would exceed the agreement value. */
export function approveBookingPayment(
  token: string,
  bookingId: number,
  paymentId: number,
  overpaymentReason?: string,
) {
  return apiRequest<{ data: BookingPayment }>(
    `/bookings/${bookingId}/payments/${paymentId}/approve`,
    {
      method: "POST",
      token,
      body: JSON.stringify(
        overpaymentReason
          ? { authorize_overpayment: true, overpayment_reason: overpaymentReason }
          : {},
      ),
    },
  );
}

export function isOverpaymentError(err: unknown): err is Error & { code: string } {
  return err instanceof Error && (err as { code?: string }).code === OVERPAYMENT_CODE;
}

export function rejectBookingPayment(
  token: string,
  bookingId: number,
  paymentId: number,
  reason: string,
) {
  return apiRequest<{ data: BookingPayment }>(
    `/bookings/${bookingId}/payments/${paymentId}/reject`,
    { method: "POST", token, body: JSON.stringify({ reason }) },
  );
}

export function addBookingRefund(token: string, id: number, body: Record<string, unknown>) {
  return apiRequest<{ data: BookingRefund }>(`/bookings/${id}/refunds`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function approveBookingRefund(
  token: string,
  bookingId: number,
  refundId: number,
  body: Record<string, unknown> = {},
) {
  return apiRequest<{ data: BookingRefund }>(
    `/bookings/${bookingId}/refunds/${refundId}/approve`,
    { method: "POST", token, body: JSON.stringify(body) },
  );
}

export function rejectBookingRefund(
  token: string,
  bookingId: number,
  refundId: number,
  reason: string,
) {
  return apiRequest<{ data: BookingRefund }>(
    `/bookings/${bookingId}/refunds/${refundId}/reject`,
    { method: "POST", token, body: JSON.stringify({ reason }) },
  );
}

export function fetchPaymentModes(token: string, all = false) {
  const qs = all ? "?all=1" : "";
  return apiRequest<{ data: PaymentMode[] }>(`/payment-modes${qs}`, { token });
}

export type MoneySections = {
  pending_bookings: Array<{
    id: number;
    customer_name: string;
    customer_mobile: string;
    agreement_value: number;
    booking_amount: number;
    approval_status: string;
    stage: string;
    booking_date: string | null;
    flat: { id: number; label: string } | null;
  }>;
  pending_payments: Array<{
    id: number;
    booking_id: number;
    customer_name: string | null;
    amount: number;
    paid_on: string | null;
    mode: string | null;
    reference: string | null;
    created_by: string | null;
  }>;
  pending_refunds: Array<{
    id: number;
    booking_id: number;
    customer_name: string | null;
    amount: number;
    comments: string | null;
    status: string;
    mode: string | null;
    created_by: string | null;
  }>;
  cancelled: Array<{
    id: number;
    customer_name: string;
    cancel_reason: string | null;
    cancelled_at: string | null;
    refundable: number;
    available_to_refund?: number;
    flat: { id: number; label: string } | null;
  }>;
};

export type MoneySectionKey = keyof MoneySections;

/** Each queue capped at `limit` rows; summary holds the true totals. */
export function fetchCustomerMoney(token: string, filters: { q?: string; limit?: number } = {}) {
  return apiRequest<
    {
      summary: {
        pending_booking_approvals: number;
        pending_payment_approvals: number;
        pending_refunds: number;
        cancelled: number;
      };
    } & MoneySections
  >(`/customer-money${toQuery(filters)}`, { token });
}

/** One queue, fully paged ("View all"). */
export function fetchCustomerMoneySection<K extends MoneySectionKey>(
  token: string,
  section: K,
  filters: { q?: string; page?: number; per_page?: number } = {},
) {
  return apiRequest<{ data: MoneySections[K]; meta: PageMeta }>(
    `/customer-money${toQuery({ ...filters, section })}`,
    { token },
  );
}
