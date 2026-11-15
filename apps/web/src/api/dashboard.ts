import { apiRequest } from "./client";

export type DashboardPayload = {
  project: { id: number; name: string; code: string };
  date: string;
  kpis: {
    bills_waiting: { count: number; amount: number; oldest_age_days: number };
    savings_mtd: { amount: number; bills_corrected: number };
    follow_ups: { today: number; overdue: number };
    complaints: {
      past_fix_by: number;
      open: number;
      avg_fix_hours_mtd: number | null;
    };
    customer_money?: {
      pending_booking_approvals: number;
      pending_payment_approvals: number;
      pending_refunds: number;
      cancelled_mtd: number;
    };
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
