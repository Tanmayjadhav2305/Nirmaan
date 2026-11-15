import { apiRequest } from "./client";

export type SettingsOverview = {
  project: {
    id: number;
    name: string;
    code: string;
    geofence: {
      center_lat?: number;
      center_lng?: number;
      radius_m?: number;
    } | null;
    is_active: boolean;
  };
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
      is_active: boolean;
      geofence: SettingsOverview["project"]["geofence"];
    }>;
  }>("/settings/projects", { token });
}

export function createProject(token: string, body: Record<string, unknown>) {
  return apiRequest<{ data: SettingsOverview["project"] }>("/settings/projects", {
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
  return apiRequest<{ data: SettingsOverview["project"] }>(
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
      role: { code: string; name: string } | null;
      projects: Array<{ id: number; name: string }>;
    }>;
  }>("/settings/users", { token });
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
