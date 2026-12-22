import { apiRequest, downloadFile } from "./client";
import { toQuery, type PageMeta } from "./paging";

export type RegisterRow = {
  kind: "bill" | "expense" | "delivery";
  id: number;
  project: { id: number };
  date: string;
  reference: string;
  title: string;
  party: string | null;
  category: string;
  status: "counted" | "waiting" | "rejected" | "closed";
  status_label: string;
  claimed_amount: number;
  /** Set only for items that count as expense. */
  counted_amount: number | null;
  added_by: { id: number | null; name: string | null; role: string | null; role_label: string };
  verified_by: string | null;
  verified_at: string | null;
  receipts: string[];
  history_module: "supplier_bill" | "project_expense" | "delivery";
  delivery_id?: number | null;
};

export type RegisterFilters = {
  project_ids?: string;
  kind?: string;
  status?: string;
  category?: string;
  supplier_id?: string;
  added_by?: string;
  added_by_role?: string;
  from?: string;
  to?: string;
  q?: string;
  page?: number;
  per_page?: number;
};

export type RegisterPayload = {
  data: RegisterRow[];
  meta: PageMeta;
  totals: {
    rows: number;
    claimed: number;
    counted: number;
    bills: number;
    additional: number;
    waiting: number;
  };
  by_project: Array<{ id: number; name: string; bills: number; additional: number; total: number }>;
  by_category: Array<{ name: string; amount: number }>;
  filters: {
    projects: Array<{ id: number; name: string; code: string }>;
    categories: string[];
    suppliers: Array<{ id: number; name: string }>;
    people: Array<{ id: number; name: string }>;
  };
};

export function fetchRegister(token: string, filters: RegisterFilters = {}) {
  return apiRequest<RegisterPayload>(`/expense-register${toQuery({ ...filters })}`, { token });
}

/** Downloads a CSV of every row matching the filters (not only the visible page). */
export function downloadRegister(filters: RegisterFilters = {}) {
  const { page: _page, per_page: _perPage, ...rest } = filters;
  return downloadFile(`/expense-register/export${toQuery({ ...rest })}`, "expense-register.csv");
}
