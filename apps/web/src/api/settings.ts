import { apiRequest } from "./client";

export type SettingsOverview = {
  project: {
    id: number;
    name: string;
    code: string;
    building_number: string | null;
    address: string | null;
    geofence: {
      center_lat?: number;
      center_lng?: number;
      radius_m?: number;
    } | null;
    is_active: boolean;
  } | null;
  counts: Record<string, number>;
  roles: Array<{ id: number; code: string; name: string }>;
};

export function fetchSettingsOverview(token: string) {
  return apiRequest<SettingsOverview>("/settings/overview", { token });
}

export function fetchProjects(token: string) {
  return apiRequest<{
    data: Array<{
      id: number;
      name: string;
      code: string;
      building_number: string | null;
      address: string | null;
      is_active: boolean;
      geofence: NonNullable<SettingsOverview["project"]>["geofence"];
    }>;
  }>("/settings/projects", { token });
}

export function createProject(token: string, body: Record<string, unknown>) {
  return apiRequest<{ data: NonNullable<SettingsOverview["project"]> }>("/settings/projects", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateProject(
  token: string,
  id: number,
  body: Record<string, unknown>,
) {
  return apiRequest<{ data: NonNullable<SettingsOverview["project"]> }>(
    `/settings/projects/${id}`,
    { method: "PATCH", token, body: JSON.stringify(body) },
  );
}

export function fetchSettingsUsers(token: string) {
  return apiRequest<{
    data: Array<{
      id: number;
      name: string;
      email: string;
      phone: string | null;
      is_active: boolean;
      must_change_password: boolean;
      locked_until: string | null;
      last_login_at: string | null;
      role: { code: string; name: string } | null;
      projects: Array<{ id: number; name: string }>;
    }>;
  }>("/settings/users", { token });
}

export function signOutSettingsUser(token: string, id: number) {
  return apiRequest<{ message: string }>(`/settings/users/${id}/sign-out`, {
    method: "POST",
    token,
  });
}

export function unlockSettingsUser(token: string, id: number) {
  return apiRequest(`/settings/users/${id}/unlock`, { method: "POST", token });
}

export type LoginEventRow = {
  id: number;
  user: { id: number; name: string } | null;
  email: string;
  event: string;
  client: "web" | "app" | null;
  device: string;
  ip_address: string | null;
  created_at: string | null;
};

export function fetchLoginEvents(
  token: string,
  params: { user_id?: number | null; event?: string | null; page?: number },
) {
  const qs = new URLSearchParams();
  if (params.user_id) qs.set("user_id", String(params.user_id));
  if (params.event) qs.set("event", params.event);
  if (params.page) qs.set("page", String(params.page));
  return apiRequest<{
    data: LoginEventRow[];
    meta: { current_page: number; last_page: number; total: number };
  }>(`/settings/login-events?${qs.toString()}`, { token });
}

export function createSettingsUser(token: string, body: Record<string, unknown>) {
  return apiRequest("/settings/users", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateSettingsUser(
  token: string,
  id: number,
  body: Record<string, unknown>,
) {
  return apiRequest(`/settings/users/${id}`, {
    method: "PATCH",
    token,
    body: JSON.stringify(body),
  });
}

export function fetchSettingsSuppliers(token: string) {
  return apiRequest<{
    data: Array<{
      id: number;
      name: string;
      phone: string | null;
      gstin: string | null;
      is_active: boolean;
    }>;
  }>("/settings/suppliers", { token });
}

export function createSupplier(token: string, body: Record<string, unknown>) {
  return apiRequest("/settings/suppliers", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateSupplier(
  token: string,
  id: number,
  body: Record<string, unknown>,
) {
  return apiRequest(`/settings/suppliers/${id}`, {
    method: "PATCH",
    token,
    body: JSON.stringify(body),
  });
}

export function fetchSettingsMaterials(token: string) {
  return apiRequest<{
    data: Array<{
      id: number;
      name: string;
      default_unit: string;
      is_active: boolean;
    }>;
  }>("/settings/materials", { token });
}

export function createMaterial(token: string, body: Record<string, unknown>) {
  return apiRequest("/settings/materials", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateMaterial(
  token: string,
  id: number,
  body: Record<string, unknown>,
) {
  return apiRequest(`/settings/materials/${id}`, {
    method: "PATCH",
    token,
    body: JSON.stringify(body),
  });
}

export function fetchMaterialPlans(token: string) {
  return apiRequest<{
    data: Array<{
      id: number;
      planned_qty: number;
      unit: string;
      material: { id: number; name: string; default_unit: string } | null;
    }>;
  }>("/settings/material-plans", { token });
}

export function createMaterialPlan(token: string, body: Record<string, unknown>) {
  return apiRequest("/settings/material-plans", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function deleteMaterialPlan(token: string, id: number) {
  return apiRequest(`/settings/material-plans/${id}`, {
    method: "DELETE",
    token,
  });
}

export function fetchUnloadLocations(token: string) {
  return apiRequest<{
    data: Array<{ id: number; name: string; is_active: boolean }>;
  }>("/settings/unload-locations", { token });
}

export function createUnloadLocation(token: string, body: Record<string, unknown>) {
  return apiRequest("/settings/unload-locations", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateUnloadLocation(
  token: string,
  id: number,
  body: Record<string, unknown>,
) {
  return apiRequest(`/settings/unload-locations/${id}`, {
    method: "PATCH",
    token,
    body: JSON.stringify(body),
  });
}

export function fetchSettingsFlats(token: string) {
  return apiRequest<{
    data: Array<{
      id: number;
      wing: string;
      number: string;
      floor: number | null;
      configuration: string | null;
      carpet_area: number | null;
      status: string;
    }>;
  }>("/settings/flats", { token });
}

export function createFlat(token: string, body: Record<string, unknown>) {
  return apiRequest("/settings/flats", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function bulkCreateFlats(token: string, body: Record<string, unknown>) {
  return apiRequest<{ created: number }>("/settings/flats/bulk", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateFlat(token: string, id: number, body: Record<string, unknown>) {
  return apiRequest(`/settings/flats/${id}`, {
    method: "PATCH",
    token,
    body: JSON.stringify(body),
  });
}

export function fetchLabour(token: string) {
  return apiRequest<{
    data: Array<{
      id: number;
      name: string;
      trade: string | null;
      mobile: string | null;
      is_active: boolean;
    }>;
  }>("/settings/labour", { token });
}

export function createLabour(token: string, body: Record<string, unknown>) {
  return apiRequest("/settings/labour", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateLabour(
  token: string,
  id: number,
  body: Record<string, unknown>,
) {
  return apiRequest(`/settings/labour/${id}`, {
    method: "PATCH",
    token,
    body: JSON.stringify(body),
  });
}

export function fetchComplaintTypes(token: string) {
  return apiRequest<{
    data: Array<{
      id: number;
      name: string;
      default_sla_days: number;
      default_priority: string;
      is_active: boolean;
    }>;
  }>("/settings/complaint-types", { token });
}

export function createComplaintType(token: string, body: Record<string, unknown>) {
  return apiRequest("/settings/complaint-types", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateComplaintType(
  token: string,
  id: number,
  body: Record<string, unknown>,
) {
  return apiRequest(`/settings/complaint-types/${id}`, {
    method: "PATCH",
    token,
    body: JSON.stringify(body),
  });
}

export function fetchSettingsPaymentModes(token: string) {
  return apiRequest<{
    data: Array<{ id: number; name: string; is_active: boolean; project_id: number }>;
  }>("/settings/payment-modes", { token });
}

export function createSettingsPaymentMode(token: string, body: Record<string, unknown>) {
  return apiRequest("/settings/payment-modes", {
    method: "POST",
    token,
    body: JSON.stringify(body),
  });
}

export function updateSettingsPaymentMode(
  token: string,
  id: number,
  body: Record<string, unknown>,
) {
  return apiRequest(`/settings/payment-modes/${id}`, {
    method: "PATCH",
    token,
    body: JSON.stringify(body),
  });
}
