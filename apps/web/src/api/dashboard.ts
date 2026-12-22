import { apiRequest } from "./client";

export type DashboardPayload = {
  project: {
    id: number;
    name: string;
    code: string;
    building_number?: string | null;
    address?: string | null;
  };
  date: string;
  /** A section is null when the signed-in role has no screen for it. */
  kpis: {
    bills_waiting: { count: number; amount: number; oldest_age_days: number } | null;
    approved_mtd: { amount: number; count: number } | null;
    not_billed_deliveries: number | null;
    follow_ups: { today: number; overdue: number } | null;
    complaints: {
      past_fix_by: number;
      open: number;
      avg_fix_hours_mtd: number | null;
    } | null;
    expenses: {
      supplier_bills: { count: number; amount: number };
      additional: { count: number; amount: number; month_amount: number };
      waiting: { count: number; amount: number; oldest_age_days: number };
      total: number;
    } | null;
    customer_money: {
      pending_booking_approvals: number;
      pending_payment_approvals: number;
      pending_refunds: number;
      cancelled_mtd: number;
    } | null;
  };
  materials: Array<{
    material: string | null;
    unit: string;
    planned: number;
    received: number;
    pct: number;
  }>;
  feed: Array<{
    at: string;
    tag: string;
    title: string;
    detail: string;
  }>;
};

export function fetchDashboard(token: string) {
  return apiRequest<DashboardPayload>("/dashboard", { token });
}
