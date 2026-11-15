import type { AuthUser } from "../auth/types";
import { apiRequest } from "./client";

type LoginResponse = {
  token: string;
  token_type: string;
  user: AuthUser;
};

export function loginRequest(email: string, password: string) {
  return apiRequest<LoginResponse>("/login", {
    method: "POST",
    body: JSON.stringify({ email, password }),
  });
}

export function meRequest(token: string) {
  return apiRequest<{ data?: AuthUser } & AuthUser>("/me", {
    method: "GET",
    token,
  });
}

export function logoutRequest(token: string) {
  return apiRequest<{ message: string }>("/logout", {
    method: "POST",
    token,
  });
}
