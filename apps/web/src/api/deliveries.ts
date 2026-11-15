import { apiRequest } from "./client";

export type DeliverySummary = {
  material_id: number;
  material: string;
  unit: string;
  planned: number;
  received: number;
};

export type DeliveryRow = {
  id: number;
  number: string;
  status: string;
  quantity: number;
  unit: string;
  vehicle_no: string | null;
  challan_no: string | null;
  received_at: string;
  gps_inside_boundary: boolean | null;
  supplier?: { id: number; name: string };
  material?: { id: number; name: string };
  unload_location?: { id: number; name: string } | null;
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
  meta: { current_page: number; last_page: number; total: number };
};

export function fetchDeliveries(
  token: string,
  params: { projectId?: number; filter?: string; q?: string } = {},
) {
  const search = new URLSearchParams();
  if (params.filter) search.set("filter", params.filter);
  if (params.q) search.set("q", params.q);
  if (params.projectId) search.set("project_id", String(params.projectId));
  const qs = search.toString();
  return apiRequest<DeliveriesResponse>(`/deliveries${qs ? `?${qs}` : ""}`, {
    token,
    headers: params.projectId
      ? { "X-Project-Id": String(params.projectId) }
      : undefined,
  });
}

export function fetchDelivery(token: string, id: number, projectId?: number) {
  return apiRequest<{ data: DeliveryRow }>(`/deliveries/${id}`, {
    token,
    headers: projectId ? { "X-Project-Id": String(projectId) } : undefined,
  });
}
