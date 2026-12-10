import { apiRequest } from "./client";
import type { DeliveryRow } from "./deliveries";
import { toQuery, type PageMeta } from "./paging";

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

export type BillStatus = "pending" | "approved" | "sent_back" | "cancelled";

export type BillLine = {
  material_id: number;
  material?: string;
  qty: number;
  delivered_qty: number | null;
  unit: string;
  rate_on_bill: number;
  amount: number;
};

export type BillDocument = { id: number; url: string; name: string | null; is_pdf: boolean };

/** Most invoice files on one bill; the server enforces the same. */
export const MAX_BILL_DOCUMENTS = 10;

export type BillRow = {
  id: number;
  bill_no: string;
  bill_date: string;
  deliveries_from: string | null;
  deliveries_to: string | null;
  gst_pct: number;
  billed_amount: number;
  approved_amount: number | null;
  status: BillStatus;
  send_back_reason: string | null;
  /** Invoice pages and photos, oldest first. */
  documents: BillDocument[];
  deliveries_count: number;
  entered_by: string | null;
  approved_by: string | null;
  approved_at: string | null;
  created_at: string | null;
  supplier: { id: number; name: string } | null;
  lines: BillLine[];
};

export type VerificationLine = {
  material_id: number;
  material: string;
  unit: string;
  delivered_qty: number;
  invoice_qty: number;
  qty_diff: number;
  qty_ok: boolean;
  rate_on_bill: number;
  amount: number;
  agreed_rate: number | null;
  agreed_unit: string | null;
  rate_ok: boolean | null;
  rate_diff: number | null;
};

export type Verification = {
  lines: VerificationLine[];
  blocking: string[];
  warnings: string[];
  qty_ok: boolean;
  rate_ok: boolean;
  documents: { invoice_uploaded: boolean; deliveries_missing_challan: string[] };
  totals: { subtotal: number; gst_pct: number; gst_amount: number; total: number };
  can_approve: boolean;
};

export type BillEvent = {
  id: number;
  action: "created" | "updated" | "resubmitted" | "sent_back" | "approved" | "cancelled";
  note: string | null;
  meta: Record<string, unknown> | null;
  user: string | null;
  at: string | null;
};

export type BillDetail = {
  data: BillRow;
  verification: Verification;
  deliveries: DeliveryRow[];
  events: BillEvent[];
  message?: string;
};

export type BillableSupplier = {
  id: number;
  name: string;
  deliveries_count: number;
  oldest_at: string | null;
  latest_at: string | null;
};

export type BillInput = {
  supplier_id: number;
  bill_no: string;
  bill_date: string;
  gst_pct: number;
  delivery_ids: number[];
  lines: Array<{ material_id: number; unit: string; qty: number; rate_on_bill: number }>;
  /** New invoice pages or photos to attach. */
  invoices?: File[];
  /** Saved invoice files to drop (editing only). */
  remove_document_ids?: number[];
};

export type AgreedRateFilters = {
  q?: string;
  supplier_id?: number | string;
  material_id?: number | string;
  page?: number;
  per_page?: number;
};

export function fetchAgreedRates(token: string, filters: AgreedRateFilters = {}) {
  return apiRequest<{ data: AgreedRateRow[]; meta: PageMeta }>(`/agreed-rates${toQuery(filters)}`, {
    token,
  });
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

export type BillFilters = {
  status?: string;
  q?: string;
  supplier_id?: string;
  from?: string;
  to?: string;
  page?: number;
  per_page?: number;
};

export function fetchBills(token: string, filters: BillFilters = {}) {
  return apiRequest<{ data: BillRow[]; meta: PageMeta; counts: Record<string, number> }>(
    `/supplier-bills${toQuery(filters)}`,
    { token },
  );
}

export function fetchBill(token: string, id: number) {
  return apiRequest<BillDetail>(`/supplier-bills/${id}`, { token });
}

export function fetchBillableSuppliers(token: string, billId?: number) {
  const qs = billId ? `?bill_id=${billId}` : "";
  return apiRequest<{ data: BillableSupplier[] }>(`/supplier-bills/billable-suppliers${qs}`, {
    token,
  });
}

export function fetchBillableDeliveries(token: string, supplierId: number, billId?: number) {
  const search = new URLSearchParams({ supplier_id: String(supplierId) });
  if (billId) search.set("bill_id", String(billId));
  return apiRequest<{ data: DeliveryRow[] }>(
    `/supplier-bills/billable-deliveries?${search.toString()}`,
    { token },
  );
}

/** Create a bill, or update an open one when billId is given (multipart for the invoice files). */
export function saveBill(token: string, input: BillInput, billId?: number) {
  const form = new FormData();
  form.set("supplier_id", String(input.supplier_id));
  form.set("bill_no", input.bill_no);
  form.set("bill_date", input.bill_date);
  form.set("gst_pct", String(input.gst_pct));
  input.delivery_ids.forEach((id, i) => form.set(`delivery_ids[${i}]`, String(id)));
  input.lines.forEach((line, i) => {
    form.set(`lines[${i}][material_id]`, String(line.material_id));
    form.set(`lines[${i}][unit]`, line.unit);
    form.set(`lines[${i}][qty]`, String(line.qty));
    form.set(`lines[${i}][rate_on_bill]`, String(line.rate_on_bill));
  });
  (input.invoices ?? []).forEach((file, i) => form.set(`invoices[${i}]`, file));
  (input.remove_document_ids ?? []).forEach((id, i) => form.set(`remove_document_ids[${i}]`, String(id)));
  // PHP only parses multipart bodies on POST, so updates are spoofed.
  if (billId) form.set("_method", "PATCH");

  return apiRequest<BillDetail>(billId ? `/supplier-bills/${billId}` : "/supplier-bills", {
    method: "POST",
    token,
    body: form,
  });
}

export function approveBill(token: string, id: number) {
  return apiRequest<BillDetail>(`/supplier-bills/${id}/approve`, {
    method: "POST",
    token,
  });
}

export function sendBackBill(token: string, id: number, reason: string) {
  return apiRequest<BillDetail>(`/supplier-bills/${id}/send-back`, {
    method: "POST",
    token,
    body: JSON.stringify({ reason }),
  });
}

export function cancelBill(token: string, id: number, reason: string) {
  return apiRequest<BillDetail>(`/supplier-bills/${id}/cancel`, {
    method: "POST",
    token,
    body: JSON.stringify({ reason }),
  });
}
