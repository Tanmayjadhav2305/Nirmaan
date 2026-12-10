export type PageMeta = {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
};

export const EMPTY_META: PageMeta = { current_page: 1, last_page: 1, per_page: 25, total: 0 };

/** Builds a query string, skipping empty values. */
export function toQuery(params: Record<string, string | number | boolean | null | undefined>) {
  const search = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined || value === null || value === "" || value === false) continue;
    search.set(key, value === true ? "1" : String(value));
  }
  const qs = search.toString();
  return qs ? `?${qs}` : "";
}
