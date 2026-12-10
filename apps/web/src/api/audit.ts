import { apiRequest } from "./client";
import { toQuery, type PageMeta } from "./paging";

export type AuditChange = { field: string; from: unknown; to: unknown };

export type AuditEntry = {
  id: number;
  created_at: string | null;
  event: string;
  user: { id: number; name: string } | null;
  module: string;
  module_label: string;
  record_id: number;
  subject: { type: string; id: number };
  label: string | null;
  changes: AuditChange[];
  ip_address: string | null;
};

export type AuditFilters = {
  scope?: "project" | "all";
  user_id?: string;
  module?: string;
  event?: string;
  from?: string;
  to?: string;
  q?: string;
  page?: number;
  per_page?: number;
};

export function fetchAuditLogs(token: string, filters: AuditFilters = {}) {
  return apiRequest<{
    data: AuditEntry[];
    meta: PageMeta;
    filters: {
      modules: Array<{ key: string; label: string }>;
      users: Array<{ id: number; name: string }>;
    };
  }>(`/audit-logs${toQuery(filters)}`, { token });
}

export function fetchHistory(token: string, module: string, id: number, projectId?: number) {
  return apiRequest<{ data: AuditEntry[] }>(`/history/${module}/${id}`, { token, projectId });
}
