import type { AuthUser } from "../auth/types";
import { apiRequest, ensureCsrfCookie } from "./client";

export type DeviceSession = {
  id: string;
  client: "web" | "app";
  device: string;
  ip_address: string | null;
  last_active_at: string | null;
  expires_at: string | null;
  current: boolean;
};

export async function loginRequest(email: string, password: string) {
  await ensureCsrfCookie(true);
  return apiRequest<{ user: AuthUser }>("/login", {
    method: "POST",
    body: JSON.stringify({ email, password }),
  });
}

export function meRequest() {
  return apiRequest<{ user: AuthUser }>("/me");
}

export function logoutRequest() {
  return apiRequest<{ message: string }>("/logout", { method: "POST" });
}

export function changePasswordRequest(body: {
  current_password: string;
  password: string;
  password_confirmation: string;
}) {
  return apiRequest<{ message: string; user: AuthUser }>("/auth/password", {
    method: "POST",
    body: JSON.stringify(body),
  });
}

export function fetchMySessions() {
  return apiRequest<{ data: DeviceSession[] }>("/auth/sessions");
}

export function revokeMySession(id: string) {
  return apiRequest<{ message: string }>(`/auth/sessions/${encodeURIComponent(id)}`, {
    method: "DELETE",
  });
}

export function revokeMyOtherSessions() {
  return apiRequest<{ message: string }>("/auth/sessions/revoke-others", { method: "POST" });
}
