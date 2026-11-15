import { apiRequest } from "./client";

export type Complaint = {
  id: number;
  number: string;
  customer_name: string;
  customer_mobile: string | null;
  received_by: string | null;
  type: string;
  location: string | null;
  priority: string;
  description: string;
  status: string;
  fix_by: string;
  is_overdue: boolean;
  reopen_count: number;
  age_days: number | null;
  flat: { id: number; label: string } | null;
  engineer: { id: number; name: string } | null;
  labour: { id: number; name: string; trade: string | null } | null;
  work_on_at: string | null;
  labour_instruction: string | null;
  resolution_notes: string | null;
  done_by: string | null;
  ponding_test: string | null;
  resolved_at: string | null;
  closed_at: string | null;
  created_at: string | null;
  attachments?: Array<{ id: number; kind: string; url: string | null }>;
  events?: Array<{
    id: number;
    type: string;
    body: string | null;
    user: string | null;
    created_at: string | null;
  }>;
};

export type ComplaintMasters = {
  types: Array<string | { name: string; default_sla_days?: number; default_priority?: string }>;
  priorities: string[];
  received_by: string[];
  engineers: Array<{ id: number; name: string }>;
  labour: Array<{ id: number; name: string; trade: string | null; mobile: string | null }>;
  bookings: Array<{
    id: number;
    customer_name: string;
    customer_mobile: string;
    flat_id: number;
    flat_label: string | null;
  }>;
};

export function fetchComplaintMasters(token: string) {
  return apiRequest<ComplaintMasters>("/complaints/masters", { token });
}

export function fetchComplaints(token: string, tab?: string, q?: string) {
  const params = new URLSearchParams();
  if (tab) params.set("tab", tab);
  if (q) params.set("q", q);
  params.set("mine", "0");
  const qs = params.toString() ? `?${params}` : "";
  return apiRequest<{ data: Complaint[]; counts: Record<string, number> }>(
    `/complaints${qs}`,
    { token },
  );
}

export function fetchComplaint(token: string, id: number) {
  return apiRequest<{ data: Complaint }>(`/complaints/${id}`, { token });
}

export function createComplaint(token: string, body: Record<string, unknown>) {
  return apiRequest<{ data: Complaint }>("/complaints", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function closeComplaint(token: string, id: number) {
  return apiRequest<{ data: Complaint }>(`/complaints/${id}/close`, {
    method: "POST",
    token,
  });
}

export function reopenComplaint(
  token: string,
  id: number,
  body: { reason: string; fix_by: string; assigned_engineer_id?: number | null },
) {
  return apiRequest<{ data: Complaint }>(`/complaints/${id}/reopen`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}
