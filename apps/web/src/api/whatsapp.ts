import { apiRequest } from "./client";

export type UnmatchedMessage = {
  id: number;
  body: string | null;
  type: string;
  wa_id: string | null;
  profile_name: string | null;
  created_at: string | null;
};

export function fetchUnmatchedWhatsApp(token: string) {
  return apiRequest<{ data: UnmatchedMessage[] }>("/whatsapp/unmatched", { token });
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

export function fetchWhatsAppLogs(token: string) {
  return apiRequest<{
    data: Array<{
      id: number;
      event: string;
      to_phone: string | null;
      status: string;
      sent_at: string | null;
      error: string | null;
    }>;
  }>("/whatsapp/logs", { token });
}
