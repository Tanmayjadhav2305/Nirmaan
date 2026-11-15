export type ApiErrorLike = {
  message?: string;
  status?: number;
  errors?: Record<string, string[]>;
};

const FORBIDDEN_HINTS: Record<string, string> = {
  Forbidden: "You do not have permission for this action.",
  "Forbidden.": "You do not have permission for this action.",
  "Forbidden for this role.": "Your role cannot do this. Switch to the right account.",
};

export function humanizeApiError(err: unknown, fallback = "Something went wrong"): string {
  if (err instanceof TypeError && /fetch|network/i.test(err.message)) {
    return "Cannot reach the API. Check that the server is running.";
  }

  const e = err as ApiErrorLike & Error;
  const status = e.status;
  const raw = (e.message || "").trim();

  if (status === 401) {
    return "Session expired. Please sign in again.";
  }
  if (status === 403) {
    return FORBIDDEN_HINTS[raw] ?? (raw && raw !== "Forbidden." ? raw : FORBIDDEN_HINTS["Forbidden."]);
  }
  if (status === 404) {
    return raw || "Not found.";
  }
  if (status === 419) {
    return "Session expired. Refresh and try again.";
  }
  if (status === 422 && e.errors) {
    const first = Object.values(e.errors).flat()[0];
    if (first) return first;
  }
  if (status === 429) {
    return "Too many attempts. Wait a moment and try again.";
  }
  if (status && status >= 500) {
    return "Server error. Try again in a moment.";
  }

  if (raw && FORBIDDEN_HINTS[raw]) return FORBIDDEN_HINTS[raw];
  if (raw) return raw;
  return fallback;
}
