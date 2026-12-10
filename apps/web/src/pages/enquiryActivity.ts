import { ENQUIRY_STATUSES } from "../api/customers";
import { formatDateTime } from "../components/formatDateTime";

const TYPE_LABELS: Record<string, string> = {
  created: "Enquiry created",
  note: "Note",
  status_change: "Status updated",
  follow_up: "Follow-up",
  site_visit: "Site visit",
  office_visit: "Office visit",
};

function statusLabel(key: string): string {
  const found = ENQUIRY_STATUSES.find((s) => s.key === key);
  if (found) return found.label;
  return key.replaceAll("_", " ");
}

/** Turn stored activity text into something a salesperson can read. */
export function formatEnquiryActivityBody(type: string, body: string | null | undefined): string {
  if (!body?.trim()) {
    return type === "created" ? "Enquiry created." : "";
  }

  let text = body.trim();

  if (type === "created" && /^Enquiry created by sales\.?$/i.test(text)) {
    return "Enquiry created.";
  }

  text = text.replace(
    /Status\s+([a-z_]+)\s*(?:→|->)\s*([a-z_]+)/gi,
    (_m, from: string, to: string) => `Moved from ${statusLabel(from)} to ${statusLabel(to)}`,
  );

  text = text.replace(
    /Booking\s+#(\d+)\s*\(([^)]+)\)/gi,
    (_m, id: string, label: string) => `Booking ${label} (#${id})`,
  );
  text = text.replace(/\bBooking\s+#(\d+)/gi, "Booking #$1");
  text = text.replace(/\bstatus_change\b/gi, "");

  for (const s of ENQUIRY_STATUSES) {
    text = text.replace(new RegExp(`\\b${s.key}\\b`, "gi"), s.label);
  }

  return text.replace(/\s{2,}/g, " ").replace(/\s+\./g, ".").trim();
}

export function enquiryActivityTitle(type: string): string {
  return TYPE_LABELS[type] ?? type.replaceAll("_", " ");
}

export function enquiryActivityWhen(iso: string | null | undefined): string {
  return formatDateTime(iso);
}
