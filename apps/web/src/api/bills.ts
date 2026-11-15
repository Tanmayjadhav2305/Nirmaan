import { apiRequest } from "./client";

export type AgreedRateRow = {
  id: number;
  supplier: { id: number; name: string };
  material: { id: number; name: string };
  rate: number;
  unit: string;
  allowed_variance_pct: number;
  applies_from: string;
  set_by: string | null;
};

export type BillRow = {
  id: number;
  bill_no: string;
  bill_date: string;
  period_from: string;
  period_to: string;
  gst_pct: number;
  billed_amount: number;
  approved_amount: number | null;
  saved_amount: number | null;
  status: string;
  send_back_reason: string | null;
  deliveries_count: number;
  supplier: { id: number; name: string } | null;
  lines: Array<{
    material_id: number;
    material?: string;
    qty: number;
    unit: string;
    rate_on_bill: number;
    amount: number;
  }>;
};

export type MatchResult = {
  qty_on_bill: number;
  qty_matched: number;
  qty_ok: boolean;
  agreed_rate: number | null;
  bill_rate: number | null;
  rate_ok: boolean;
  payable_at_agreed: number;
  billed_total: number;
  saved_if_agreed: number;
  deliveries: Array<{
    id: number;
    number: string;
    quantity: number;
    unit: string;
    received_at: string;
    vehicle_no: string | null;
    challan_no: string | null;
  }>;
};

export function fetchAgreedRates(token: string) {
  return apiRequest<{ data: AgreedRateRow[] }>("/agreed-rates", { token });
}

export function createAgreedRate(
  token: string,
  body: {
    supplier_id: number;
    material_id: number;
    rate: number;
    unit: string;
    allowed_variance_pct?: number;
    applies_from: string;
  },
) {
  return apiRequest<{ data: AgreedRateRow }>("/agreed-rates", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function fetchBills(token: string, status?: string) {
  const qs = status ? `?status=${encodeURIComponent(status)}` : "";
  return apiRequest<{ data: BillRow[]; counts: Record<string, number> }>(
    `/supplier-bills${qs}`,
    { token },
  );
}

export function fetchBill(token: string, id: number) {
  return apiRequest<{ data: BillRow; match: MatchResult }>(`/supplier-bills/${id}`, {
    token,
  });
}

export function createBill(
  token: string,
  body: Record<string, unknown>,
) {
  return apiRequest<{ data: BillRow; match: MatchResult }>("/supplier-bills", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function approveBill(token: string, id: number) {
  return apiRequest<{ data: BillRow }>(`/supplier-bills/${id}/approve-at-agreed`, {
    method: "POST",
    token,
  });
}

export function sendBackBill(token: string, id: number, reason: string) {
  return apiRequest<{ data: BillRow }>(`/supplier-bills/${id}/send-back`, {
    method: "POST",
    token,
    body: JSON.stringify({ reason }),
  });
}
