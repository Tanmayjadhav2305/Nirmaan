import { humanizeApiError } from "./errors";

const API_URL = import.meta.env.VITE_API_URL ?? "http://127.0.0.1:8000/api";

export type ApiError = {
  message: string;
  errors?: Record<string, string[]>;
};

let defaultProjectId: number | null = null;

/** Used by AuthProvider so every API call scopes to the selected project. */
export function setDefaultProjectId(id: number | null) {
  defaultProjectId = id;
}

function emitApi(event: "nirmaan:api-start" | "nirmaan:api-end" | "nirmaan:api-401") {
  if (typeof window !== "undefined") {
    window.dispatchEvent(new Event(event));
  }
}

export async function apiRequest<T>(
  path: string,
  options: RequestInit & { token?: string | null; projectId?: number | null } = {},
): Promise<T> {
  const { token, projectId, headers, ...rest } = options;
  const resolvedProjectId = projectId ?? defaultProjectId;
  emitApi("nirmaan:api-start");
  try {
    const response = await fetch(`${API_URL}${path}`, {
      ...rest,
      headers: {
        Accept: "application/json",
        ...(rest.body instanceof FormData ? {} : { "Content-Type": "application/json" }),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...(resolvedProjectId ? { "X-Project-Id": String(resolvedProjectId) } : {}),
        ...headers,
      },
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
      if (response.status === 401) {
        emitApi("nirmaan:api-401");
      }
      const error = data as ApiError;
      const err = Object.assign(new Error(error.message ?? "Request failed"), {
        status: response.status,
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
