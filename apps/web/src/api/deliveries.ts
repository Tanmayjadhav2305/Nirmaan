import { apiRequest } from "./client";
import type { PageMeta } from "./paging";

export type DeliverySummary = {
  material_id: number;
  material: string;
  unit: string;
  planned: number;
  received: number;
  /** Latest agreed rate for this material+unit, if any. */
  rate?: number | null;
  received_amount?: number | null;
  remaining_amount?: number | null;
  planned_amount?: number | null;
};

export type DeliveryBillingStatus = "not_billed" | "billed";

export type DeliveryLine = {
  id: number;
  material_id: number;
  material?: { id: number; name: string } | null;
  quantity: number;
  unit: string;
  status: DeliveryBillingStatus;
  rate: number | null;
  amount: number | null;
  suggested_rate?: number | null;
  billed_at: string | null;
};

export type DeliveryRow = {
  id: number;
  number: string;
  status: DeliveryBillingStatus;
  quantity: number;
  unit: string;
  vehicle_no: string | null;
  challan_no: string | null;
  remarks: string | null;
  received_at: string;
  gps_inside_boundary: boolean | null;
  supplier?: { id: number; name: string };
  material?: { id: number; name: string };
  lines?: DeliveryLine[];
  unload_location?: { id: number; name: string } | null;
  logger?: { id: number; name: string };
  bill?: { id: number; bill_no: string; status: string } | null;
  proof_count?: number;
  attachments?: Array<{
    id: number;
    type: string;
    url: string | null;
  }>;
};

export type DeliveriesResponse = {
  project: { id: number; name: string };
  summaries: DeliverySummary[];
  data: DeliveryRow[];
  meta: PageMeta;
};

export type DeliveryFilters = {
  billing?: DeliveryBillingStatus | "";
  supplierId?: string;
  materialId?: string;
  from?: string;
  to?: string;
  q?: string;
  page?: number;
};

export function fetchDeliveries(token: string, filters: DeliveryFilters = {}) {
  const search = new URLSearchParams();
  if (filters.billing) search.set("billing", filters.billing);
  if (filters.supplierId) search.set("supplier_id", filters.supplierId);
  if (filters.materialId) search.set("material_id", filters.materialId);
  if (filters.from) search.set("from", filters.from);
  if (filters.to) search.set("to", filters.to);
  if (filters.q) search.set("q", filters.q);
  if (filters.page && filters.page > 1) search.set("page", String(filters.page));
  search.set("per_page", "25");
  return apiRequest<DeliveriesResponse>(`/deliveries?${search.toString()}`, { token });
}

export function fetchDelivery(token: string, id: number) {
  return apiRequest<{ data: DeliveryRow }>(`/deliveries/${id}`, { token });
}

export function tickDeliveryLines(token: string, lineIds: number[]) {
  return apiRequest<{ data: DeliveryRow[]; message: string }>("/deliveries/tick", {
    token,
    method: "POST",
    body: JSON.stringify({ line_ids: lineIds }),
  });
}

export function materialLabel(row: DeliveryRow) {
  const names = (row.lines ?? []).map((line) => line.material?.name).filter(Boolean);
  if (names.length) return names.join(", ");
  return row.material?.name ?? "Material";
}

export function quantityLabel(row: DeliveryRow) {
  const lines = row.lines ?? [];
  if (lines.length > 1) return `${lines.length} materials`;
  if (lines.length === 1) return `${lines[0].quantity} ${lines[0].unit}`;
  return `${row.quantity} ${row.unit}`;
}

export function billingLabel(status: string) {
  return status === "billed" ? "Billed" : "Not billed";
}
