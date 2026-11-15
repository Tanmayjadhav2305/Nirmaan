import { apiRequest } from "./client";

export type ReconRow = {
  material_id: number;
  material: string;
  planned: number | null;
  recorded_on_site: number;
  billed: number;
  amount_in_tally: number | null;
  avg_rate: number | null;
  qty_implied_by_tally: number | null;
  check: string;
  alert: string | null;
  unit: string | null;
};

export type ReconResponse = {
  project: { id: number; name: string };
  tally_as_of: string | null;
  data: ReconRow[];
};

const API_URL = import.meta.env.VITE_API_URL ?? "http://127.0.0.1:8000/api";

export function fetchReconciliation(token: string) {
  return apiRequest<ReconResponse>("/reconciliation", { token });
}

export function importTally(
  token: string,
  body: {
    as_of: string;
    rows: Array<{ material_id: number; amount: number; avg_rate?: number }>;
  },
) {
  return apiRequest<ReconResponse & { message: string }>(
    "/reconciliation/import-tally",
    {
      method: "POST",
      token,
      body: JSON.stringify(body),
    },
  );
}

export function markPostedInTally(token: string) {
  return apiRequest<{ message: string; updated: number }>(
    "/reconciliation/mark-posted",
    { method: "POST", token },
  );
}

export async function downloadTallyExport(token: string) {
  const response = await fetch(`${API_URL}/reconciliation/export-tally`, {
    headers: {
      Accept: "text/csv",
      Authorization: `Bearer ${token}`,
    },
  });
  if (!response.ok) {
    throw new Error("Export failed");
  }
  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = `nirmaan-tally-export-${Date.now()}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}
