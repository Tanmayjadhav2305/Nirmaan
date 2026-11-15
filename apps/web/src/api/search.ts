import { apiRequest } from "./client";

export type SearchHit = {
  type: string;
  id: number;
  title: string;
  subtitle: string;
  href: string;
};

export function globalSearch(token: string, q: string) {
  const qs = new URLSearchParams({ q });
  return apiRequest<{ data: SearchHit[]; q: string }>(`/search?${qs}`, { token });
}
