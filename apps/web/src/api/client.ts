import { humanizeApiError } from "./errors";

// In development Vite proxies /api to Laravel; in production the web app and API
// must share a site so the httpOnly session cookie is sent.
const API_URL = import.meta.env.DEV ? "/api" : (import.meta.env.VITE_API_URL ?? "/api");
const CSRF_URL = `${API_URL.replace(/\/api\/?$/, "")}/sanctum/csrf-cookie`;
const XSRF_COOKIE = "XSRF-TOKEN";
const SAFE_METHODS = new Set(["GET", "HEAD", "OPTIONS"]);

export type ApiError = {
  message: string;
  code?: string;
  errors?: Record<string, string[]>;
};

let defaultProjectId: number | null = null;

/** Used by AuthProvider so every API call scopes to the selected project. */
export function setDefaultProjectId(id: number | null) {
  defaultProjectId = id;
}

export type ApiEvent =
  | "nirmaan:api-start"
  | "nirmaan:api-end"
  | "nirmaan:api-401"
  | "nirmaan:password-change-required";

function emitApi(event: ApiEvent) {
  if (typeof window !== "undefined") {
    window.dispatchEvent(new Event(event));
  }
}

function readCookie(name: string): string | null {
  const match = document.cookie.split("; ").find((part) => part.startsWith(`${name}=`));
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

let csrfRequest: Promise<void> | null = null;

/** Fetches Laravel's XSRF-TOKEN cookie; needed before any state-changing request. */
export function ensureCsrfCookie(force = false): Promise<void> {
  if (!force && readCookie(XSRF_COOKIE)) return Promise.resolve();
  csrfRequest ??= fetch(CSRF_URL, { credentials: "include", headers: { Accept: "application/json" } })
    .then(() => undefined)
    .finally(() => {
      csrfRequest = null;
    });
  return csrfRequest;
}

/** Downloads a file the API generates (e.g. a CSV export) with the signed-in session. */
export async function downloadFile(path: string, fallbackName: string): Promise<void> {
  emitApi("nirmaan:api-start");
  try {
    const response = await fetch(`${API_URL}${path}`, {
      credentials: "include",
      headers: {
        Accept: "text/csv, application/json",
        "X-Requested-With": "XMLHttpRequest",
        ...(defaultProjectId ? { "X-Project-Id": String(defaultProjectId) } : {}),
      },
    });

    if (!response.ok) {
      if (response.status === 401) emitApi("nirmaan:api-401");
      const data = (await response.json().catch(() => ({}))) as ApiError;
      const err = Object.assign(new Error(data.message ?? "Download failed"), {
        status: response.status,
        errors: data.errors,
      });
      err.message = humanizeApiError(err, data.message ?? "Download failed");
      throw err;
    }

    const disposition = response.headers.get("Content-Disposition") ?? "";
    const name = /filename="?([^";]+)"?/i.exec(disposition)?.[1] ?? fallbackName;
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement("a");
    link.href = url;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 10_000);
  } catch (err) {
    if (err instanceof Error && !("status" in err)) {
      throw Object.assign(new Error(humanizeApiError(err)), { status: 0 });
    }
    throw err;
  } finally {
    emitApi("nirmaan:api-end");
  }
}

export async function apiRequest<T>(
  path: string,
  // `token` is accepted for call-site compatibility; auth travels in the session cookie.
  options: RequestInit & { token?: string | null; projectId?: number | null } = {},
): Promise<T> {
  const { token: _token, projectId, headers, ...rest } = options;
  const resolvedProjectId = projectId ?? defaultProjectId;
  const method = (rest.method ?? "GET").toUpperCase();
  const mutating = !SAFE_METHODS.has(method);

  const send = async () => {
    if (mutating) await ensureCsrfCookie();
    const xsrf = mutating ? readCookie(XSRF_COOKIE) : null;
    return fetch(`${API_URL}${path}`, {
      ...rest,
      credentials: "include",
      headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
        ...(rest.body instanceof FormData ? {} : { "Content-Type": "application/json" }),
        ...(xsrf ? { "X-XSRF-TOKEN": xsrf } : {}),
        ...(resolvedProjectId ? { "X-Project-Id": String(resolvedProjectId) } : {}),
        ...headers,
      },
    });
  };

  emitApi("nirmaan:api-start");
  try {
    let response = await send();
    if (response.status === 419 && mutating) {
      await ensureCsrfCookie(true);
      response = await send();
    }

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
      const error = data as ApiError;
      if (response.status === 401) {
        emitApi("nirmaan:api-401");
      }
      if (response.status === 403 && error.code === "password_change_required") {
        emitApi("nirmaan:password-change-required");
      }
      const err = Object.assign(new Error(error.message ?? "Request failed"), {
        status: response.status,
        code: error.code,
        errors: error.errors,
      });
      err.message = humanizeApiError(err, error.message ?? "Request failed");
      throw err;
    }

    return data as T;
  } catch (err) {
    if (err instanceof Error && !("status" in err)) {
      throw Object.assign(new Error(humanizeApiError(err)), { status: 0 });
    }
    throw err;
  } finally {
    emitApi("nirmaan:api-end");
  }
}
