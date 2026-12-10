import type { AuditEntry } from "../api/audit";

const FIELD_LABELS: Record<string, string> = {
  added_deliveries: "Deliveries added",
  removed_deliveries: "Deliveries removed",
  added_projects: "Projects added",
  removed_projects: "Projects removed",
  rate_on_bill: "Rate on bill",
  gst_pct: "GST %",
  qty: "Quantity",
  is_active: "Active",
  fix_by: "Fix by",
  must_change_password: "Must change password",
  role_id: "Role",
  assigned_engineer_id: "Engineer",
  labour_contractor_id: "Labour contractor",
  payment_mode_id: "Payment mode",
  unload_location_id: "Unload spot",
};

export const EVENT_LABELS: Record<string, string> = {
  created: "Created",
  updated: "Changed",
  deleted: "Deleted",
  deliveries_changed: "Deliveries changed",
  projects_changed: "Projects changed",
  password_reset: "Password reset",
};

export function fieldLabel(field: string) {
  if (FIELD_LABELS[field]) return FIELD_LABELS[field];
  const words = field.replace(/_id$/, "").replaceAll("_", " ");
  return words.charAt(0).toUpperCase() + words.slice(1);
}

const ISO_DATE = /^\d{4}-\d{2}-\d{2}([T ][\d:.]+(Z|[+-]\d{2}:?\d{2})?)?$/;

export function formatValue(value: unknown): string {
  if (value === null || value === undefined || value === "") return "—";
  if (typeof value === "boolean") return value ? "Yes" : "No";
  if (Array.isArray(value)) return value.length ? value.map(formatValue).join(", ") : "—";
  if (typeof value === "object") return JSON.stringify(value);
  const text = String(value);
  if (ISO_DATE.test(text)) {
    const hasTime = text.length > 10;
    const date = new Date(hasTime ? text.replace(" ", "T") : `${text}T00:00:00`);
    if (!Number.isNaN(date.getTime())) {
      return date.toLocaleString("en-IN", {
        day: "2-digit",
        month: "short",
        year: "numeric",
        ...(hasTime ? { hour: "2-digit", minute: "2-digit" } : {}),
      });
    }
  }
  const pretty = /^[a-z]+(_[a-z]+)+$/.test(text) ? text.replaceAll("_", " ") : text;
  return pretty.length > 120 ? `${pretty.slice(0, 117)}…` : pretty;
}

/** Plain-language summary, e.g. "Status: pending → approved". */
export function summarize(entry: AuditEntry, max = 3) {
  if (entry.event === "created") return null;
  if (entry.event === "deleted") return "Record removed";
  const parts = entry.changes.slice(0, max).map((c) => {
    if (entry.event === "deliveries_changed" || entry.event === "projects_changed") {
      const list = formatValue(c.to ?? c.from);
      return `${fieldLabel(c.field)}: ${list}`;
    }
    return `${fieldLabel(c.field)}: ${formatValue(c.from)} → ${formatValue(c.to)}`;
  });
  const more = entry.changes.length - max;
  return parts.join(" · ") + (more > 0 ? ` · +${more} more` : "");
}
