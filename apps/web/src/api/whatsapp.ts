import { apiRequest } from "./client";
import { toQuery, type PageMeta } from "./paging";

export type UnmatchedMessage = {
  id: number;
  body: string | null;
  type: string;
  wa_id: string | null;
  profile_name: string | null;
  created_at: string | null;
};

export type WhatsAppLog = {
  id: number;
  event: string;
  to_phone: string | null;
  status: string;
  sent_at: string | null;
  error: string | null;
  created_at?: string | null;
};

type ListFilters = { q?: string; status?: string; page?: number; per_page?: number };

export function fetchUnmatchedWhatsApp(token: string, filters: ListFilters = {}) {
  return apiRequest<{ data: UnmatchedMessage[]; meta: PageMeta }>(
    `/whatsapp/unmatched${toQuery(filters)}`,
    { token },
  );
}

export function linkWhatsAppMessage(token: string, messageId: number, bookingId: number) {
  return apiRequest<{ data: { complaint_id: number; complaint_number: string } }>(
    `/whatsapp/messages/${messageId}/link`,
    {
      method: "POST",
      token,
      body: JSON.stringify({ booking_id: bookingId }),
    },
  );
}

export function fetchWhatsAppLogs(token: string, filters: ListFilters = {}) {
  return apiRequest<{ data: WhatsAppLog[]; meta: PageMeta }>(`/whatsapp/logs${toQuery(filters)}`, {
    token,
  });
}
