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

/** Raw / framework messages that should never be shown to end users. */
const TECHNICAL =
  /SQLSTATE|SQL syntax|Integrity constraint|stack trace|TypeError|ReferenceError|ECONNREFUSED|ENOTFOUND|CORS|Illuminate\\|Symfony\\|Fatal error|Undefined (variable|index|offset|property)|Call to (undefined|a member)|at [\w$.]+\(|exception|timed?\s*out waiting|cURL error|PDOException/i;

function looksTechnical(message: string): boolean {
  return TECHNICAL.test(message) || message.length > 280;
}

function firstValidationError(errors?: Record<string, string[]>): string | null {
  if (!errors) return null;
  const first = Object.values(errors).flat()[0];
  return first?.trim() || null;
}

export function humanizeApiError(err: unknown, fallback = "Something went wrong. Please try again."): string {
  if (err instanceof TypeError && /fetch|network|failed to fetch|load failed/i.test(err.message)) {
    return "Unable to connect. Check your internet connection and try again.";
  }

  const e = err as ApiErrorLike & Error;
  const status = e.status;
  const raw = (e.message || "").trim();
  const validation = firstValidationError(e.errors);

  if (status === 401) {
    if (validation) return validation;
    return raw && raw !== "Unauthenticated." && !looksTechnical(raw)
      ? raw
      : "Session expired. Please sign in again.";
  }
  if (status === 403) {
    if (validation) return validation;
    return FORBIDDEN_HINTS[raw] ?? (raw && !looksTechnical(raw) && raw !== "Forbidden." ? raw : FORBIDDEN_HINTS["Forbidden."]);
  }
  if (status === 404) {
    return validation || (raw && !looksTechnical(raw) ? raw : "That item could not be found.");
  }
  if (status === 419) {
    return "Session expired. Refresh the page and try again.";
  }
  if (status === 422) {
    return validation || (raw && !looksTechnical(raw) ? raw : "Please check the form and try again.");
  }
  if (status === 429) {
    return validation || (raw && !looksTechnical(raw) ? raw : "Too many attempts. Wait a moment and try again.");
  }
  if (status && status >= 500) {
    return "Something went wrong on our side. Please try again in a moment.";
  }

  if (validation) return validation;
  if (raw && FORBIDDEN_HINTS[raw]) return FORBIDDEN_HINTS[raw];
  if (raw && !looksTechnical(raw)) return raw;
  return fallback;
}

/** Safe message for UI banners from any thrown value. */
export function toUserMessage(err: unknown, fallback = "Something went wrong. Please try again."): string {
  if (err instanceof Error && err.message.trim() && !looksTechnical(err.message)) {
    return err.message.trim();
  }
  return humanizeApiError(err, fallback);
}
