import { apiRequest } from "./client";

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
  lost_reason?: string | null;
  site_visit_at: string | null;
  office_visit_at: string | null;
  next_follow_up_at?: string | null;
  next_follow_up_task?: string | null;
  follow_up_badge?: string;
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
  approval_status?: string;
  payment_status?: string;
  received_approved?: number;
  refundable?: number;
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

export function fetchEnquiries(token: string, status?: string) {
  const qs = status ? `?status=${encodeURIComponent(status)}` : "";
  return apiRequest<{ data: Enquiry[]; counts: Record<string, number> }>(
    `/enquiries${qs}`,
    { token },
  );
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

export function fetchFlats(token: string, wing?: string) {
  const qs = wing ? `?wing=${encodeURIComponent(wing)}` : "";
  return apiRequest<{ wings: string[]; data: Flat[] }>(`/flats${qs}`, { token });
}

export function fetchBookings(token: string) {
  return apiRequest<{
    summary: { booked: number; total: number };
    data: Booking[];
    kanban: Record<string, Booking[]>;
  }>("/bookings", { token });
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

export function updateBookingStage(token: string, id: number, stage: string) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/stage`, {
    method: "POST",
    token,
    body: JSON.stringify({ stage }),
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

export function fetchFollowUps(token: string) {
  return apiRequest<{
    data: {
      overdue: FollowUpItem[];
      today: FollowUpItem[];
      this_week: FollowUpItem[];
    };
  }>("/bookings/follow-ups", { token });
}

export function markFollowUpDone(token: string, id: number) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/follow-up-done`, {
    method: "POST",
    token,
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

export function cancelBooking(token: string, id: number, reason: string) {
  return apiRequest<{ data: Booking }>(`/bookings/${id}/cancel`, {
    method: "POST",
    token,
    body: JSON.stringify({ reason }),
  });
}

export function addBookingPayment(token: string, id: number, body: Record<string, unknown>) {
  return apiRequest<{ data: BookingPayment }>(`/bookings/${id}/payments`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function approveBookingPayment(token: string, bookingId: number, paymentId: number) {
  return apiRequest<{ data: BookingPayment }>(
    `/bookings/${bookingId}/payments/${paymentId}/approve`,
    { method: "POST", token },
  );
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

export function fetchCustomerMoney(token: string) {
  return apiRequest<{
    summary: {
      pending_booking_approvals: number;
      pending_payment_approvals: number;
      pending_refunds: number;
      cancelled: number;
    };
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
      flat: { id: number; label: string } | null;
    }>;
  }>("/customer-money", { token });
}
