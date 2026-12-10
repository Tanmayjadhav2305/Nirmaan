import { apiRequest } from "./client";
import { toQuery, type PageMeta } from "./paging";

export type ExpenseStatus = "pending" | "approved" | "rejected" | "withdrawn";

export type SiteExpense = {
  id: number;
  number: string;
  title: string;
  vendor_name: string | null;
  amount: number;
  approved_amount: number | null;
  /** Only set once approved; this is the figure that enters project totals. */
  counted_amount: number | null;
  expense_date: string;
  status: ExpenseStatus;
  category: { id: number; name: string } | null;
  added_by: {
    id: number;
    name: string | null;
    role: string | null;
    role_label: string;
  };
  submitted_at: string | null;
  no_receipt: boolean;
  no_receipt_reason: string | null;
  receipt_count: number;
  receipts: Array<{ id: number; url: string }>;
  rejection_reason: string | null;
  adjustment_reason: string | null;
  reviewed_at: string | null;
  can_edit: boolean;
  // Detail only
  description?: string | null;
  reviewed_by?: string | null;
  possible_duplicates?: Array<{
    id: number;
    number: string;
    title: string;
    status: ExpenseStatus;
    added_by: string | null;
  }>;
};

export type ExpenseFilters = {
  status?: string;
  q?: string;
  category_id?: string;
  added_by?: string;
  added_by_role?: string;
  from?: string;
  to?: string;
  page?: number;
  per_page?: number;
};

export type ExpenseList = {
  data: SiteExpense[];
  meta: PageMeta;
  counts: Record<string, number>;
  totals: { pending_amount: number; approved_amount: number };
  filters?: {
    categories: Array<{ id: number; name: string; is_active: boolean }>;
    submitters: Array<{ id: number; name: string }>;
  };
};

export function fetchExpenses(token: string, filters: ExpenseFilters = {}) {
  return apiRequest<ExpenseList>(`/expenses${toQuery(filters)}`, { token });
}

export function fetchExpense(token: string, id: number) {
  return apiRequest<{ data: SiteExpense }>(`/expenses/${id}`, { token });
}

export function approveExpense(
  token: string,
  id: number,
  body: { approved_amount?: number; adjustment_reason?: string } = {},
) {
  return apiRequest<{ data: SiteExpense }>(`/expenses/${id}/approve`, {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function rejectExpense(token: string, id: number, reason: string) {
  return apiRequest<{ data: SiteExpense }>(`/expenses/${id}/reject`, {
    method: "POST",
    token,
    body: JSON.stringify({ reason }),
  });
}

export type ExpenseCategory = {
  id: number;
  name: string;
  is_active: boolean;
  project_id?: number;
};

export function fetchSettingsExpenseCategories(token: string) {
  return apiRequest<{ data: ExpenseCategory[] }>("/settings/expense-categories", { token });
}

export function createSettingsExpenseCategory(token: string, body: { name: string }) {
  return apiRequest("/settings/expense-categories", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateSettingsExpenseCategory(
  token: string,
  id: number,
  body: { name?: string; is_active?: boolean },
) {
  return apiRequest(`/settings/expense-categories/${id}`, {
    method: "PATCH",
    token,
    body: JSON.stringify(body),
  });
}
