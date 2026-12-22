import { useEffect, useState, type FormEvent } from "react";
import {
  createSettingsExpenseCategory,
  fetchSettingsExpenseCategories,
  updateSettingsExpenseCategory,
  type ExpenseCategory,
} from "../api/expenses";
import {
  bulkCreateFlats,
  createComplaintType,
  createLabour,
  createMaterial,
  createMaterialPlan,
  createProject,
  createSettingsUser,
  createSupplier,
  createUnloadLocation,
  createSettingsPaymentMode,
  fetchComplaintTypes,
  fetchLabour,
  fetchMaterialPlans,
  fetchProjects,
  fetchSettingsFlats,
  fetchSettingsMaterials,
  fetchSettingsOverview,
  fetchSettingsPaymentModes,
  fetchSettingsSuppliers,
  fetchSettingsUsers,
  fetchUnloadLocations,
  signOutSettingsUser,
  unlockSettingsUser,
  updateComplaintType,
  updateFlat,
  updateLabour,
  updateMaterial,
  updateProject,
  updateSettingsPaymentMode,
  updateSettingsUser,
  updateSupplier,
  updateUnloadLocation,
  type SettingsOverview,
} from "../api/settings";
import { useAuth } from "../auth/AuthContext";
import type { RoleCode } from "../auth/types";
import { PASSWORD_RULE_HINT } from "../components/ChangePasswordForm";
import { formatDateTime } from "../components/formatDateTime";
import { LoginHistoryPanel } from "../components/LoginHistoryPanel";
import { Button } from "../components/ui/Button";
import { Input } from "../components/ui/Input";
import { ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { PhoneInput } from "../components/ui/PhoneInput";
import { SkeletonCards, SkeletonRows } from "../components/ui/Skeleton";
import { Switch } from "../components/ui/Switch";
import { isValidMobile } from "../lib/phone";
import { EmptyState } from "../components/ui/EmptyState";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";
import { toUserMessage } from "../api/errors";


type Tab =
  | "project"
  | "users"
  | "suppliers"
  | "materials"
  | "plans"
  | "unload"
  | "flats"
  | "labour"
  | "complaint_types"
  | "payment_modes"
  | "expense_categories"
  | "security";

/** Accounts can only manage suppliers and material plans; everything else is the owner's. */
const TABS: Array<{ key: Tab; label: string; roles: RoleCode[] }> = [
  { key: "project", label: "Project", roles: ["mc"] },
  { key: "users", label: "Users", roles: ["mc"] },
  { key: "suppliers", label: "Suppliers", roles: ["mc", "ks"] },
  { key: "materials", label: "Materials", roles: ["mc"] },
  { key: "plans", label: "Material plans", roles: ["mc", "ks"] },
  { key: "unload", label: "Unload spots", roles: ["mc"] },
  { key: "flats", label: "Flats", roles: ["mc"] },
  { key: "labour", label: "Labour", roles: ["mc"] },
  { key: "complaint_types", label: "Complaint types", roles: ["mc"] },
  { key: "payment_modes", label: "Payment modes", roles: ["mc"] },
  { key: "expense_categories", label: "Expense categories", roles: ["mc"] },
  { key: "security", label: "Login history", roles: ["mc"] },
];

export function SettingsPage() {
  const { token, hasRole, projectId } = useAuth();
  const visibleTabs = TABS.filter((t) => hasRole(...t.roles));
  const isOwner = hasRole("mc");
  const [chosenTab, setTab] = useState<Tab>("project");
  // Fall back to the first tab this role may open (accounts cannot open "project").
  const tab: Tab = visibleTabs.some((t) => t.key === chosenTab)
    ? chosenTab
    : (visibleTabs[0]?.key ?? "project");
  const [overview, setOverview] = useState<SettingsOverview | null>(null);
  const [booting, setBooting] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  async function refreshOverview() {
    if (!token) return;
    const res = await fetchSettingsOverview(token);
    setOverview(res);
  }

  useEffect(() => {
    if (!token || !hasRole("mc", "ks")) return;
    setBooting(true);
    void refreshOverview()
      .catch((err) =>
        setError(toUserMessage(err, "Failed to load settings")),
      )
      .finally(() => setBooting(false));
  }, [token, projectId]);

  if (!hasRole("mc", "ks")) {
    return (
      <div className={styles.page}>
        <p className={styles.lede}>You do not have access to this page.</p>
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Settings</p>
          <h1 className={styles.title}>{isOwner ? "Users & masters" : "Suppliers & plans"}</h1>
        </div>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}
      {notice ? <p className={styles.lede}>{notice}</p> : null}

      {booting ? <SkeletonCards count={4} /> : null}
      {!booting && overview ? (
        <div className={styles.summaries}>
          {Object.entries(overview.counts).map(([key, value]) => (
            <div key={key} className={styles.summaryCard}>
              <div className={styles.summaryTop}>
                <span>{key.replaceAll("_", " ")}</span>
                <strong>{value}</strong>
              </div>
            </div>
          ))}
        </div>
      ) : null}

      <div className={billStyles.tabs}>
        {visibleTabs.map((t) => (
          <button
            key={t.key}
            type="button"
            className={`${billStyles.tab} ${tab === t.key ? billStyles.tabActive : ""}`}
            onClick={() => {
              setTab(t.key);
              setNotice(null);
              setError(null);
            }}
          >
            {t.label}
          </button>
        ))}
      </div>

      {tab === "project" && token && hasRole("mc") ? (
        <ProjectPanel
          overview={overview}
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {!projectId && tab !== "project" && tab !== "security" ? (
        <EmptyState
          title="Create a project first"
          description={
            hasRole("mc")
              ? "Users, materials, flats, and the other masters belong to a site. Create the project with building number and address, then continue."
              : "The owner has not created a project yet. Ask them to add the first site."
          }
          action={
            hasRole("mc") ? (
              <Button onClick={() => setTab("project")}>Create project</Button>
            ) : undefined
          }
        />
      ) : null}
      {projectId && tab === "users" && token && hasRole("mc") ? (
        <UsersPanel
          token={token}
          roles={overview?.roles ?? []}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {tab === "security" && token && hasRole("mc") ? <LoginHistoryPanel token={token} /> : null}
      {projectId && tab === "suppliers" && token ? (
        <SuppliersPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {projectId && tab === "materials" && token && hasRole("mc") ? (
        <MaterialsPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {projectId && tab === "plans" && token ? (
        <PlansPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {projectId && tab === "unload" && token && hasRole("mc") ? (
        <UnloadPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {projectId && tab === "flats" && token && hasRole("mc") ? (
        <FlatsPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {projectId && tab === "labour" && token && hasRole("mc") ? (
        <LabourPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {projectId && tab === "complaint_types" && token && hasRole("mc") ? (
        <ComplaintTypesPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {projectId && tab === "payment_modes" && token && hasRole("mc") ? (
        <PaymentModesPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {projectId && tab === "expense_categories" && token && hasRole("mc") ? (
        <ExpenseCategoriesPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
    </div>
  );
}

type ProjectRow = {
  id: number;
  name: string;
  code: string;
  building_number: string | null;
  address: string | null;
  is_active: boolean;
  geofence: NonNullable<SettingsOverview["project"]>["geofence"];
};

function ProjectPanel({
  token,
  onSaved,
  onError,
}: {
  overview: SettingsOverview | null;
  token: string;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const { refreshUserProjects, setProjectId, projectId } = useAuth();
  const [projects, setProjects] = useState<ProjectRow[]>([]);
  const [loadingProjects, setLoadingProjects] = useState(true);
  const [saving, setSaving] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [createForm, setCreateForm] = useState({
    name: "",
    code: "",
    building_number: "",
    address: "",
  });
  const [form, setForm] = useState({
    name: "",
    building_number: "",
    address: "",
    center_lat: "",
    center_lng: "",
    radius_m: "150",
  });

  async function loadProjects() {
    setLoadingProjects(true);
    try {
      const res = await fetchProjects(token);
      setProjects(res.data);
      refreshUserProjects(
        res.data.map((p) => ({
          id: p.id,
          name: p.name,
          code: p.code,
          building_number: p.building_number,
          address: p.address,
        })),
      );
    } finally {
      setLoadingProjects(false);
    }
  }

  useEffect(() => {
    void loadProjects().catch((err) => {
      setLoadingProjects(false);
      onError(toUserMessage(err, "Could not load projects"));
    });
  }, [token]);

  function startEdit(p: ProjectRow) {
    setEditingId(p.id);
    setForm({
      name: p.name,
      building_number: p.building_number ?? "",
      address: p.address ?? "",
      center_lat: String(p.geofence?.center_lat ?? ""),
      center_lng: String(p.geofence?.center_lng ?? ""),
      radius_m: String(p.geofence?.radius_m ?? "150"),
    });
  }

  async function onCreate(e: FormEvent) {
    e.preventDefault();
    setSaving(true);
    try {
      const code =
        createForm.code.trim() ||
        createForm.name
          .trim()
          .toLowerCase()
          .replace(/[^a-z0-9]+/g, "-")
          .replace(/^-|-$/g, "");
      const created = await createProject(token, {
        name: createForm.name.trim(),
        code,
        building_number: createForm.building_number.trim(),
        address: createForm.address.trim(),
      });
      setCreateForm({ name: "", code: "", building_number: "", address: "" });
      await loadProjects();
      setProjectId(created.data.id);
      await onSaved(`Created ${created.data.name}. Switched sidebar to this project.`);
    } catch (err) {
      onError(toUserMessage(err, "Could not create project"));
    } finally {
      setSaving(false);
    }
  }

  async function onSaveEdit(e: FormEvent) {
    e.preventDefault();
    if (!editingId) return;
    setSaving(true);
    try {
      await updateProject(token, editingId, {
        name: form.name,
        building_number: form.building_number.trim() || null,
        address: form.address.trim() || null,
        geofence: {
          center_lat: form.center_lat ? Number(form.center_lat) : null,
          center_lng: form.center_lng ? Number(form.center_lng) : null,
          radius_m: form.radius_m ? Number(form.radius_m) : null,
        },
      });
      setEditingId(null);
      await loadProjects();
      await onSaved("Project updated.");
    } catch (err) {
      onError(toUserMessage(err, "Could not save project"));
    } finally {
      setSaving(false);
    }
  }

  const editing = projects.find((p) => p.id === editingId) ?? null;

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onCreate}>
        <h2>New project</h2>
        <div className={billStyles.grid}>
          <Input
            label="Project name"
            value={createForm.name}
            onChange={(e) => setCreateForm({ ...createForm, name: e.target.value })}
            required
          />
          <Input
            label="Code"
            value={createForm.code}
            onChange={(e) =>
              setCreateForm({
                ...createForm,
                code: e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ""),
              })
            }
          />
          <Input
            label="Building number"
            value={createForm.building_number}
            onChange={(e) => setCreateForm({ ...createForm, building_number: e.target.value })}
            required
          />
          <Input
            label="Address"
            value={createForm.address}
            onChange={(e) => setCreateForm({ ...createForm, address: e.target.value })}
            required
          />
        </div>
        <Button type="submit" loading={saving && !editingId}>
          Create project
        </Button>
      </form>

      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>Name</th>
              <th>Code</th>
              <th>Building</th>
              <th>Address</th>
              <th>Active</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {!loadingProjects
              ? projects.map((p) => (
                  <tr key={p.id}>
                    <td>
                      {p.name}
                      {p.id === projectId ? (
                        <span className={styles.empty}> · selected</span>
                      ) : null}
                    </td>
                    <td className={styles.mono}>{p.code}</td>
                    <td>{p.building_number || "—"}</td>
                    <td>{p.address || "—"}</td>
                    <td>
                      <Switch
                        checked={p.is_active}
                        aria-label={p.is_active ? "Project active" : "Project inactive"}
                        disabled={saving}
                        onChange={(next) => {
                          void (async () => {
                            setSaving(true);
                            try {
                              await updateProject(token, p.id, { is_active: next });
                              await loadProjects();
                              await onSaved(next ? `${p.name} activated.` : `${p.name} deactivated.`);
                            } catch (err) {
                              onError(toUserMessage(err, "Could not update project"));
                            } finally {
                              setSaving(false);
                            }
                          })();
                        }}
                      />
                    </td>
                    <td>
                      <Button
                        variant="secondary"
                        onClick={() => startEdit(p)}
                        disabled={saving}
                      >
                        Edit
                      </Button>
                    </td>
                  </tr>
                ))
              : null}
            {!loadingProjects && !projects.length ? (
              <tr>
                <td colSpan={6} className={styles.emptyCell}>
                  No projects yet. Create the first site above with building number and address.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>
      {loadingProjects ? <SkeletonRows rows={3} cols={6} /> : null}

      {editing ? (
        <form className={billStyles.formCard} onSubmit={onSaveEdit}>
          <h2>
            Edit · {editing.name}{" "}
            <span className={styles.empty}>({editing.code})</span>
          </h2>
          <div className={billStyles.grid}>
            <Input
              label="Project name"
              value={form.name}
              onChange={(e) => setForm({ ...form, name: e.target.value })}
              required
            />
            <Input
              label="Building number"
              value={form.building_number}
              onChange={(e) => setForm({ ...form, building_number: e.target.value })}
            />
            <Input
              label="Address"
              value={form.address}
              onChange={(e) => setForm({ ...form, address: e.target.value })}
            />
            <Input
              label="Geofence lat"
              value={form.center_lat}
              onChange={(e) => setForm({ ...form, center_lat: e.target.value })}
            />
            <Input
              label="Geofence lng"
              value={form.center_lng}
              onChange={(e) => setForm({ ...form, center_lng: e.target.value })}
            />
            <Input
              label="Radius (m)"
              type="number"
              value={form.radius_m}
              onChange={(e) => setForm({ ...form, radius_m: e.target.value })}
            />
          </div>
          <div style={{ display: "flex", gap: 8 }}>
            <Button type="submit" loading={saving}>
              Save project
            </Button>
            <Button
              type="button"
              variant="ghost"
              onClick={() => setEditingId(null)}
              disabled={saving}
            >
              Cancel
            </Button>
          </div>
        </form>
      ) : null}
    </>
  );
}

function UsersPanel({
  token,
  roles,
  onSaved,
  onError,
}: {
  token: string;
  roles: Array<{ code: string; name: string }>;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const [rows, setRows] = useState<Awaited<ReturnType<typeof fetchSettingsUsers>>["data"]>([]);
  const [projects, setProjects] = useState<Array<{ id: number; name: string; code: string }>>([]);
  const [editingProjectsFor, setEditingProjectsFor] = useState<number | null>(null);
  const [draftProjectIds, setDraftProjectIds] = useState<number[]>([]);
  const [resetFor, setResetFor] = useState<number | null>(null);
  const [resetPassword, setResetPassword] = useState("");
  const [userQ, setUserQ] = useState("");
  const [form, setForm] = useState({
    name: "",
    email: "",
    phone: "",
    password: "",
    role_code: "ps",
  });
  const userNeedle = userQ.toLowerCase();
  const visibleUsers = rows.filter(
    (r) =>
      !userNeedle ||
      [r.name, r.email, r.role?.name ?? ""].some((v) => v.toLowerCase().includes(userNeedle)),
  );

  function passwordLooksValid(value: string) {
    return value.length >= 8 && /[A-Za-z]/.test(value) && /\d/.test(value);
  }

  async function load() {
    const [usersRes, projectsRes] = await Promise.all([
      fetchSettingsUsers(token),
      fetchProjects(token),
    ]);
    setRows(usersRes.data);
    setProjects(projectsRes.data.map((p) => ({ id: p.id, name: p.name, code: p.code })));
  }

  useEffect(() => {
    void load().catch((err) => onError(toUserMessage(err, "Load failed")));
  }, [token]);

  useEffect(() => {
    if (resetFor == null) return;
    document.getElementById("user-password-panel")?.scrollIntoView({ behavior: "smooth", block: "nearest" });
  }, [resetFor]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    if (!isValidMobile(form.phone)) {
      onError("Phone must be a 10-digit mobile number.");
      return;
    }
    if (!passwordLooksValid(form.password)) {
      onError(PASSWORD_RULE_HINT);
      return;
    }
    try {
      // API assigns all active projects when project_ids is omitted.
      await createSettingsUser(token, {
        ...form,
        phone: form.phone || null,
      });
      setForm({ name: "", email: "", phone: "", password: "", role_code: "ps" });
      await load();
      await onSaved(
        "User created. Share the temporary password — they will choose their own at first sign-in.",
      );
    } catch (err) {
      onError(toUserMessage(err, "Could not create user"));
    }
  }

  function startEditProjects(row: (typeof rows)[number]) {
    setEditingProjectsFor(row.id);
    setDraftProjectIds(row.projects.map((p) => p.id));
  }

  async function saveProjects(userId: number) {
    try {
      await updateSettingsUser(token, userId, { project_ids: draftProjectIds });
      setEditingProjectsFor(null);
      await load();
      await onSaved("Projects updated. User must re-login on mobile to see the change.");
    } catch (err) {
      onError(toUserMessage(err, "Could not update projects"));
    }
  }

  async function runAction(action: () => Promise<unknown>, message: string, fallback: string) {
    try {
      await action();
      await load();
      await onSaved(message);
      return true;
    } catch (err) {
      onError(toUserMessage(err, fallback));
      return false;
    }
  }

  async function saveReset(row: (typeof rows)[number]) {
    const next = resetPassword.trim();
    if (!passwordLooksValid(next)) {
      onError(PASSWORD_RULE_HINT);
      return;
    }
    const firstTime = row.must_change_password || !row.last_login_at;
    const ok = await runAction(
      () => updateSettingsUser(token, row.id, { password: next }),
      firstTime
        ? `Password set for ${row.name}. Share it with them — they will sign in and choose their own password.`
        : `Password reset for ${row.name}. They have been signed out everywhere and must choose a new password at next sign-in.`,
      "Could not save the password",
    );
    if (ok) {
      setResetFor(null);
      setResetPassword("");
    }
  }

  function toggleActive(row: (typeof rows)[number]) {
    if (row.is_active && !window.confirm(`Deactivate ${row.name}? They will be signed out of every device immediately.`)) {
      return;
    }
    void runAction(
      () => updateSettingsUser(token, row.id, { is_active: !row.is_active }),
      row.is_active ? `${row.name} deactivated and signed out.` : `${row.name} activated.`,
      "Update failed",
    );
  }

  function userStatus(row: (typeof rows)[number]): { label: string; className: string } {
    if (!row.is_active) return { label: "Inactive", className: styles.statusNew };
    if (row.locked_until) return { label: "Locked", className: styles.statusNew };
    if (row.must_change_password) return { label: "Must set password", className: styles.statusUnbilled };
    return { label: "Active", className: styles.statusBilled };
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>Add user</h2>
        <div className={billStyles.grid}>
          <Input label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          <Input label="Email" type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required />
          <PhoneInput label="Phone" value={form.phone} onChange={(phone) => setForm({ ...form, phone })} />
          <Input
            label="Temporary password"
            type="password"
            revealable
            autoComplete="new-password"
            hint={PASSWORD_RULE_HINT}
            minLength={8}
            value={form.password}
            onChange={(e) => setForm({ ...form, password: e.target.value })}
            required
          />
          <label className={billStyles.field}>
            <span>Role</span>
            <select value={form.role_code} onChange={(e) => setForm({ ...form, role_code: e.target.value })}>
              {roles.map((r) => (
                <option key={r.code} value={r.code}>
                  {r.name} ({r.code})
                </option>
              ))}
            </select>
          </label>
        </div>
        <Button type="submit">Create user</Button>
      </form>

      {(() => {
        const target = rows.find((r) => r.id === resetFor);
        if (!target) return null;
        const firstTime = target.must_change_password || !target.last_login_at;
        return (
          <form
            id="user-password-panel"
            className={billStyles.formCard}
            onSubmit={(e) => {
              e.preventDefault();
              void saveReset(target);
            }}
          >
            <h2>
              {firstTime ? "Set password" : "Reset password"} — {target.name}
            </h2>
            <p style={{ margin: "0 0 12px", color: "var(--text-muted)", fontSize: 13, lineHeight: 1.45 }}>
              {firstTime
                ? "Create a temporary password, share it with this user, then they sign in and choose their own."
                : "This signs them out everywhere. They must choose a new password at next sign-in."}
            </p>
            <div className={billStyles.grid}>
              <Input
                label="Temporary password"
                type="password"
                revealable
                autoComplete="new-password"
                minLength={8}
                hint={PASSWORD_RULE_HINT}
                value={resetPassword}
                onChange={(e) => setResetPassword(e.target.value)}
                required
                autoFocus
              />
            </div>
            <div style={{ display: "flex", flexWrap: "wrap", gap: 8 }}>
              <Button type="submit">{firstTime ? "Save password" : "Reset password"}</Button>
              <Button
                type="button"
                variant="ghost"
                onClick={() => {
                  setResetFor(null);
                  setResetPassword("");
                }}
              >
                Cancel
              </Button>
            </div>
          </form>
        );
      })()}

      <ListToolbar>
        <SearchInput value={userQ} onChange={setUserQ} placeholder="Search name, email, role" delay={150} />
      </ListToolbar>

      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>Name</th>
              <th>Email</th>
              <th>Role</th>
              <th>Projects</th>
              <th>Status</th>
              <th>Last sign-in</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {visibleUsers.map((row) => {
              const needsPassword = row.must_change_password || !row.last_login_at;
              return (
              <tr key={row.id}>
                <td>{row.name}</td>
                <td>{row.email}</td>
                <td>{row.role?.name}</td>
                <td>
                  {editingProjectsFor === row.id ? (
                    <div style={{ display: "grid", gap: 6, whiteSpace: "normal" }}>
                      {projects.map((p) => {
                        const checked = draftProjectIds.includes(p.id);
                        return (
                          <label key={p.id} style={{ display: "flex", gap: 8, alignItems: "center" }}>
                            <input
                              type="checkbox"
                              checked={checked}
                              onChange={() =>
                                setDraftProjectIds((prev) =>
                                  checked ? prev.filter((id) => id !== p.id) : [...prev, p.id],
                                )
                              }
                            />
                            <span>{p.name}</span>
                          </label>
                        );
                      })}
                      <div style={{ display: "flex", gap: 8 }}>
                        <Button type="button" onClick={() => void saveProjects(row.id)}>
                          Save
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => setEditingProjectsFor(null)}>
                          Cancel
                        </Button>
                      </div>
                    </div>
                  ) : (
                    <div style={{ display: "grid", gap: 4, whiteSpace: "normal" }}>
                      <span>
                        {row.projects.length
                          ? row.projects.map((p) => p.name).join(", ")
                          : "None"}
                      </span>
                      <Button type="button" variant="ghost" onClick={() => startEditProjects(row)}>
                        Edit projects
                      </Button>
                    </div>
                  )}
                </td>
                <td>
                  <span className={`${styles.status} ${userStatus(row).className}`}>
                    {userStatus(row).label}
                  </span>
                </td>
                <td>{row.last_login_at ? formatDateTime(row.last_login_at) : "Never"}</td>
                <td>
                    <div style={{ display: "flex", flexWrap: "wrap", gap: 4, whiteSpace: "normal" }}>
                      <Button
                        variant="ghost"
                        onClick={() => {
                          setResetFor(row.id);
                          setResetPassword("");
                        }}
                      >
                        {needsPassword ? "Set password" : "Reset password"}
                      </Button>
                      {row.locked_until ? (
                        <Button
                          variant="ghost"
                          onClick={() =>
                            void runAction(
                              () => unlockSettingsUser(token, row.id),
                              `${row.name} can sign in again.`,
                              "Could not unlock",
                            )
                          }
                        >
                          Unlock
                        </Button>
                      ) : null}
                      <Button
                        variant="ghost"
                        onClick={() =>
                          void runAction(
                            () => signOutSettingsUser(token, row.id),
                            `${row.name} has been signed out of all devices.`,
                            "Could not sign out",
                          )
                        }
                      >
                        Sign out everywhere
                      </Button>
                      <Switch
                        checked={row.is_active}
                        aria-label={row.is_active ? "User active" : "User inactive"}
                        onChange={() => toggleActive(row)}
                      />
                    </div>
                </td>
              </tr>
            );
            })}
          </tbody>
        </table>
      </div>
    </>
  );
}

function SuppliersPanel({
  token,
  onSaved,
  onError,
}: {
  token: string;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const [rows, setRows] = useState<Awaited<ReturnType<typeof fetchSettingsSuppliers>>["data"]>([]);
  const [form, setForm] = useState({ name: "", phone: "", gstin: "" });
  const [editingId, setEditingId] = useState<number | null>(null);

  async function load() {
    setRows((await fetchSettingsSuppliers(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(toUserMessage(err, "Load failed")));
  }, [token]);

  function resetForm() {
    setForm({ name: "", phone: "", gstin: "" });
    setEditingId(null);
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    if (!isValidMobile(form.phone)) {
      onError("Phone must be a 10-digit mobile number.");
      return;
    }
    try {
      const body = {
        name: form.name.trim(),
        phone: form.phone || null,
        gstin: form.gstin.trim() || null,
      };
      if (editingId) {
        await updateSupplier(token, editingId, body);
        resetForm();
        await load();
        await onSaved("Supplier updated.");
      } else {
        await createSupplier(token, body);
        resetForm();
        await load();
        await onSaved("Supplier added.");
      }
    } catch (err) {
      onError(toUserMessage(err, "Could not save"));
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>{editingId ? "Edit supplier" : "Add supplier"}</h2>
        <div className={billStyles.grid}>
          <Input label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          <PhoneInput label="Phone" value={form.phone} onChange={(phone) => setForm({ ...form, phone })} />
          <Input label="GSTIN" value={form.gstin} onChange={(e) => setForm({ ...form, gstin: e.target.value })} />
        </div>
        <div className={billStyles.actions}>
          <Button type="submit">{editingId ? "Save changes" : "Add supplier"}</Button>
          {editingId ? (
            <Button type="button" variant="ghost" onClick={resetForm}>
              Cancel
            </Button>
          ) : null}
        </div>
      </form>
      <MasterTable
        headers={["Name", "Phone", "GSTIN"]}
        rows={rows.map((r) => ({
          key: r.id,
          cells: [r.name, r.phone ?? "—", r.gstin ?? "—"],
          searchText: `${r.name} ${r.phone ?? ""} ${r.gstin ?? ""}`,
          active: r.is_active,
        }))}
        onToggleActive={async (i, next) => {
          const row = rows[i];
          await updateSupplier(token, row.id, { is_active: next });
          await load();
          await onSaved(next ? "Supplier activated." : "Supplier deactivated.");
        }}
        onEdit={(i) => {
          const row = rows[i];
          setEditingId(row.id);
          setForm({ name: row.name, phone: row.phone ?? "", gstin: row.gstin ?? "" });
        }}
      />
    </>
  );
}

function MaterialsPanel({
  token,
  onSaved,
  onError,
}: {
  token: string;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const [rows, setRows] = useState<Awaited<ReturnType<typeof fetchSettingsMaterials>>["data"]>([]);
  const [form, setForm] = useState({ name: "", default_unit: "brass" });
  const [editingId, setEditingId] = useState<number | null>(null);

  async function load() {
    setRows((await fetchSettingsMaterials(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(toUserMessage(err, "Load failed")));
  }, [token]);

  function resetForm() {
    setForm({ name: "", default_unit: "brass" });
    setEditingId(null);
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      const body = { name: form.name.trim(), default_unit: form.default_unit.trim() };
      if (editingId) {
        await updateMaterial(token, editingId, body);
        resetForm();
        await load();
        await onSaved("Material updated.");
      } else {
        await createMaterial(token, body);
        resetForm();
        await load();
        await onSaved("Material added.");
      }
    } catch (err) {
      onError(toUserMessage(err, "Could not save"));
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>{editingId ? "Edit material" : "Add material"}</h2>
        <div className={billStyles.grid}>
          <Input label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          <Input
            label="Default unit"
            value={form.default_unit}
            onChange={(e) => setForm({ ...form, default_unit: e.target.value })}
            required
          />
        </div>
        <div className={billStyles.actions}>
          <Button type="submit">{editingId ? "Save changes" : "Add material"}</Button>
          {editingId ? (
            <Button type="button" variant="ghost" onClick={resetForm}>
              Cancel
            </Button>
          ) : null}
        </div>
      </form>
      <MasterTable
        headers={["Name", "Unit"]}
        rows={rows.map((r) => ({
          key: r.id,
          cells: [r.name, r.default_unit],
          searchText: `${r.name} ${r.default_unit}`,
          active: r.is_active,
        }))}
        onToggleActive={async (i, next) => {
          const row = rows[i];
          await updateMaterial(token, row.id, { is_active: next });
          await load();
          await onSaved(next ? "Material activated." : "Material deactivated.");
        }}
        onEdit={(i) => {
          const row = rows[i];
          setEditingId(row.id);
          setForm({ name: row.name, default_unit: row.default_unit });
        }}
      />
    </>
  );
}

function PlansPanel({
  token,
  onSaved,
  onError,
}: {
  token: string;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const [rows, setRows] = useState<Awaited<ReturnType<typeof fetchMaterialPlans>>["data"]>([]);
  const [materials, setMaterials] = useState<Awaited<ReturnType<typeof fetchSettingsMaterials>>["data"]>([]);
  const [form, setForm] = useState({ material_id: "", planned_qty: "", unit: "brass" });

  async function load() {
    const [plans, mats] = await Promise.all([
      fetchMaterialPlans(token),
      fetchSettingsMaterials(token),
    ]);
    setRows(plans.data);
    setMaterials(mats.data);
    if (!form.material_id && mats.data[0]) {
      setForm((f) => ({
        ...f,
        material_id: String(mats.data[0].id),
        unit: mats.data[0].default_unit,
      }));
    }
  }

  useEffect(() => {
    void load().catch((err) => onError(toUserMessage(err, "Load failed")));
  }, [token]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      await createMaterialPlan(token, {
        material_id: Number(form.material_id),
        planned_qty: Number(form.planned_qty),
        unit: form.unit,
      });
      await load();
      await onSaved("Plan saved.");
    } catch (err) {
      onError(toUserMessage(err, "Could not save"));
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>Set planned qty (this project)</h2>
        <div className={billStyles.grid}>
          <label className={billStyles.field}>
            <span>Material</span>
            <select
              value={form.material_id}
              onChange={(e) => {
                const mat = materials.find((m) => String(m.id) === e.target.value);
                setForm({
                  ...form,
                  material_id: e.target.value,
                  unit: mat?.default_unit ?? form.unit,
                });
              }}
            >
              {materials.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.name}
                </option>
              ))}
            </select>
          </label>
          <Input
            label="Planned qty"
            type="number"
            value={form.planned_qty}
            onChange={(e) => setForm({ ...form, planned_qty: e.target.value })}
            required
          />
          <Input label="Unit" value={form.unit} onChange={(e) => setForm({ ...form, unit: e.target.value })} required />
        </div>
        <Button type="submit">Save plan</Button>
      </form>
      <MasterTable
        headers={["Material", "Planned", "Unit"]}
        rows={rows.map((r) => ({
          key: r.id,
          cells: [r.material?.name ?? "—", String(r.planned_qty), r.unit],
          searchText: `${r.material?.name ?? ""} ${r.planned_qty} ${r.unit}`,
        }))}
      />
    </>
  );
}

function UnloadPanel({
  token,
  onSaved,
  onError,
}: {
  token: string;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const [rows, setRows] = useState<Awaited<ReturnType<typeof fetchUnloadLocations>>["data"]>([]);
  const [name, setName] = useState("");
  const [editingId, setEditingId] = useState<number | null>(null);

  async function load() {
    setRows((await fetchUnloadLocations(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(toUserMessage(err, "Load failed")));
  }, [token]);

  function resetForm() {
    setName("");
    setEditingId(null);
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      if (editingId) {
        await updateUnloadLocation(token, editingId, { name: name.trim() });
        resetForm();
        await load();
        await onSaved("Unload location updated.");
      } else {
        await createUnloadLocation(token, { name: name.trim() });
        resetForm();
        await load();
        await onSaved("Unload location added.");
      }
    } catch (err) {
      onError(toUserMessage(err, "Could not save"));
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>{editingId ? "Edit unload location" : "Add unload location"}</h2>
        <Input label="Name" value={name} onChange={(e) => setName(e.target.value)} required />
        <div className={billStyles.actions}>
          <Button type="submit">{editingId ? "Save changes" : "Add"}</Button>
          {editingId ? (
            <Button type="button" variant="ghost" onClick={resetForm}>
              Cancel
            </Button>
          ) : null}
        </div>
      </form>
      <MasterTable
        headers={["Name"]}
        rows={rows.map((r) => ({
          key: r.id,
          cells: [r.name],
          searchText: r.name,
          active: r.is_active,
        }))}
        onToggleActive={async (i, next) => {
          const row = rows[i];
          await updateUnloadLocation(token, row.id, { is_active: next });
          await load();
          await onSaved(next ? "Unload spot activated." : "Unload spot deactivated.");
        }}
        onEdit={(i) => {
          const row = rows[i];
          setEditingId(row.id);
          setName(row.name);
        }}
      />
    </>
  );
}

type FlatUnitLayout = { configuration: string; carpet_area: string };

const DEFAULT_FLAT_UNITS: FlatUnitLayout[] = [
  { configuration: "2 BHK", carpet_area: "742" },
  { configuration: "2 BHK", carpet_area: "742" },
  { configuration: "3 BHK", carpet_area: "980" },
  { configuration: "3 BHK", carpet_area: "980" },
];

function resizeFlatUnits(count: number, prev: FlatUnitLayout[]): FlatUnitLayout[] {
  const next: FlatUnitLayout[] = [];
  for (let i = 0; i < count; i++) {
    next.push(
      prev[i] ??
        DEFAULT_FLAT_UNITS[i] ?? {
          configuration: i % 2 === 0 ? "2 BHK" : "3 BHK",
          carpet_area: i % 2 === 0 ? "742" : "980",
        },
    );
  }
  return next;
}

function FlatsPanel({
  token,
  onSaved,
  onError,
}: {
  token: string;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const [rows, setRows] = useState<Awaited<ReturnType<typeof fetchSettingsFlats>>["data"]>([]);
  const [bulk, setBulk] = useState({
    wing: "B",
    floor_from: "8",
    floor_to: "11",
    units_per_floor: "4",
  });
  const [units, setUnits] = useState<FlatUnitLayout[]>(() => resizeFlatUnits(4, DEFAULT_FLAT_UNITS));

  async function load() {
    setRows((await fetchSettingsFlats(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(toUserMessage(err, "Load failed")));
  }, [token]);

  function setUnitsPerFloor(value: string) {
    const n = Math.min(12, Math.max(1, Number(value) || 1));
    setBulk((b) => ({ ...b, units_per_floor: String(n) }));
    setUnits((prev) => resizeFlatUnits(n, prev));
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      const res = await bulkCreateFlats(token, {
        wing: bulk.wing.trim(),
        floor_from: Number(bulk.floor_from),
        floor_to: Number(bulk.floor_to),
        units_per_floor: Number(bulk.units_per_floor),
        units: units.map((u) => ({
          configuration: u.configuration.trim() || null,
          carpet_area: u.carpet_area.trim() ? Number(u.carpet_area) : null,
        })),
      });
      await load();
      await onSaved(`Created ${res.created} flats.`);
    } catch (err) {
      onError(toUserMessage(err, "Could not create flats"));
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>Bulk create wing inventory</h2>
        <div className={billStyles.grid}>
          <Input label="Wing" value={bulk.wing} onChange={(e) => setBulk({ ...bulk, wing: e.target.value })} required />
          <Input label="Floor from" type="number" value={bulk.floor_from} onChange={(e) => setBulk({ ...bulk, floor_from: e.target.value })} required />
          <Input label="Floor to" type="number" value={bulk.floor_to} onChange={(e) => setBulk({ ...bulk, floor_to: e.target.value })} required />
          <Input
            label="Units / floor"
            type="number"
            min={1}
            max={12}
            value={bulk.units_per_floor}
            onChange={(e) => setUnitsPerFloor(e.target.value)}
            required
          />
        </div>

        <div className={billStyles.grid} style={{ marginTop: 12 }}>
          {units.map((unit, index) => {
            const label = `Flat ${String(index + 1).padStart(2, "0")}`;
            return (
              <div key={index} style={{ display: "contents" }}>
                <Input
                  label={`${label} type`}
                  value={unit.configuration}
                  onChange={(e) =>
                    setUnits((prev) =>
                      prev.map((u, i) => (i === index ? { ...u, configuration: e.target.value } : u)),
                    )
                  }
                  placeholder="2 BHK"
                  required
                />
                <Input
                  label={`${label} carpet (sq ft)`}
                  type="number"
                  value={unit.carpet_area}
                  onChange={(e) =>
                    setUnits((prev) =>
                      prev.map((u, i) => (i === index ? { ...u, carpet_area: e.target.value } : u)),
                    )
                  }
                  placeholder="742"
                  required
                />
              </div>
            );
          })}
        </div>

        <Button type="submit">Generate flats</Button>
      </form>
      <MasterTable
        headers={["Flat", "Config", "Carpet", "Status"]}
        rows={rows.map((r) => ({
          key: r.id,
          cells: [
            `${r.wing}-${r.number}`,
            r.configuration ?? "—",
            r.carpet_area != null ? String(r.carpet_area) : "—",
            r.status,
          ],
          searchText: `${r.wing}-${r.number} ${r.configuration ?? ""} ${r.status}`,
        }))}
        onEdit={(i) => {
          const row = rows[i];
          const configuration = window.prompt("Configuration", row.configuration ?? "") ?? null;
          if (configuration === null) return;
          const carpet = window.prompt(
            "Carpet area",
            row.carpet_area != null ? String(row.carpet_area) : "",
          );
          if (carpet === null) return;
          void (async () => {
            try {
              await updateFlat(token, row.id, {
                configuration: configuration.trim() || null,
                carpet_area: carpet.trim() ? Number(carpet) : null,
              });
              await load();
              await onSaved("Flat updated.");
            } catch (err) {
              onError(toUserMessage(err, "Could not update flat"));
            }
          })();
        }}
      />
    </>
  );
}

function LabourPanel({
  token,
  onSaved,
  onError,
}: {
  token: string;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const [rows, setRows] = useState<Awaited<ReturnType<typeof fetchLabour>>["data"]>([]);
  const [form, setForm] = useState({ name: "", trade: "Plumbing", mobile: "" });
  const [editingId, setEditingId] = useState<number | null>(null);

  async function load() {
    setRows((await fetchLabour(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(toUserMessage(err, "Load failed")));
  }, [token]);

  function resetForm() {
    setForm({ name: "", trade: "Plumbing", mobile: "" });
    setEditingId(null);
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    if (!isValidMobile(form.mobile)) {
      onError("Mobile must be a 10-digit number.");
      return;
    }
    try {
      const body = {
        name: form.name.trim(),
        trade: form.trade.trim() || null,
        mobile: form.mobile || null,
      };
      if (editingId) {
        await updateLabour(token, editingId, body);
        resetForm();
        await load();
        await onSaved("Labour contractor updated.");
      } else {
        await createLabour(token, body);
        resetForm();
        await load();
        await onSaved("Labour contractor added.");
      }
    } catch (err) {
      onError(toUserMessage(err, "Could not save"));
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>{editingId ? "Edit labour / contractor" : "Add labour / contractor"}</h2>
        <div className={billStyles.grid}>
          <Input label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          <Input label="Trade" value={form.trade} onChange={(e) => setForm({ ...form, trade: e.target.value })} />
          <PhoneInput label="Mobile" value={form.mobile} onChange={(mobile) => setForm({ ...form, mobile })} />
        </div>
        <div className={billStyles.actions}>
          <Button type="submit">{editingId ? "Save changes" : "Add"}</Button>
          {editingId ? (
            <Button type="button" variant="ghost" onClick={resetForm}>
              Cancel
            </Button>
          ) : null}
        </div>
      </form>
      <MasterTable
        headers={["Name", "Trade", "Mobile"]}
        rows={rows.map((r) => ({
          key: r.id,
          cells: [r.name, r.trade ?? "—", r.mobile ?? "—"],
          searchText: `${r.name} ${r.trade ?? ""} ${r.mobile ?? ""}`,
          active: r.is_active,
        }))}
        onToggleActive={async (i, next) => {
          const row = rows[i];
          await updateLabour(token, row.id, { is_active: next });
          await load();
          await onSaved(next ? "Labour activated." : "Labour deactivated.");
        }}
        onEdit={(i) => {
          const row = rows[i];
          setEditingId(row.id);
          setForm({ name: row.name, trade: row.trade ?? "", mobile: row.mobile ?? "" });
        }}
      />
    </>
  );
}

function ComplaintTypesPanel({
  token,
  onSaved,
  onError,
}: {
  token: string;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const [rows, setRows] = useState<Awaited<ReturnType<typeof fetchComplaintTypes>>["data"]>([]);
  const [form, setForm] = useState({
    name: "",
    default_sla_days: "3",
    default_priority: "medium",
  });
  const [editingId, setEditingId] = useState<number | null>(null);

  async function load() {
    setRows((await fetchComplaintTypes(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(toUserMessage(err, "Load failed")));
  }, [token]);

  function resetForm() {
    setForm({ name: "", default_sla_days: "3", default_priority: "medium" });
    setEditingId(null);
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      const body = {
        name: form.name.trim(),
        default_sla_days: Number(form.default_sla_days),
        default_priority: form.default_priority,
      };
      if (editingId) {
        await updateComplaintType(token, editingId, body);
        resetForm();
        await load();
        await onSaved("Complaint type updated.");
      } else {
        await createComplaintType(token, body);
        resetForm();
        await load();
        await onSaved("Complaint type added.");
      }
    } catch (err) {
      onError(toUserMessage(err, "Could not save"));
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>{editingId ? "Edit complaint type" : "Add complaint type"}</h2>
        <div className={billStyles.grid}>
          <Input label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          <Input
            label="Default SLA (days)"
            type="number"
            value={form.default_sla_days}
            onChange={(e) => setForm({ ...form, default_sla_days: e.target.value })}
          />
          <label className={billStyles.field}>
            <span>Default priority</span>
            <select
              value={form.default_priority}
              onChange={(e) => setForm({ ...form, default_priority: e.target.value })}
            >
              <option value="high">high</option>
              <option value="medium">medium</option>
              <option value="low">low</option>
            </select>
          </label>
        </div>
        <div className={billStyles.actions}>
          <Button type="submit">{editingId ? "Save changes" : "Add type"}</Button>
          {editingId ? (
            <Button type="button" variant="ghost" onClick={resetForm}>
              Cancel
            </Button>
          ) : null}
        </div>
      </form>
      <MasterTable
        headers={["Name", "SLA days", "Priority"]}
        rows={rows.map((r) => ({
          key: r.id,
          cells: [r.name, String(r.default_sla_days), r.default_priority],
          searchText: `${r.name} ${r.default_priority}`,
          active: r.is_active,
        }))}
        onToggleActive={async (i, next) => {
          const row = rows[i];
          await updateComplaintType(token, row.id, { is_active: next });
          await load();
          await onSaved(next ? "Complaint type activated." : "Complaint type deactivated.");
        }}
        onEdit={(i) => {
          const row = rows[i];
          setEditingId(row.id);
          setForm({
            name: row.name,
            default_sla_days: String(row.default_sla_days),
            default_priority: row.default_priority,
          });
        }}
      />
    </>
  );
}

type MasterRow = {
  key: string | number;
  cells: Array<string | number>;
  searchText: string;
  active?: boolean;
};

function MasterTable({
  headers,
  rows,
  onToggleActive,
  onEdit,
}: {
  headers: string[];
  rows: MasterRow[];
  onToggleActive?: (index: number, next: boolean) => void | Promise<void>;
  onEdit?: (index: number) => void;
}) {
  const [q, setQ] = useState("");
  const [page, setPage] = useState(1);
  const needle = q.toLowerCase();
  const matches = rows
    .map((row, index) => ({ row, index }))
    .filter(({ row }) => !needle || row.searchText.toLowerCase().includes(needle));
  const lastPage = Math.max(1, Math.ceil(matches.length / MASTER_PAGE_SIZE));
  const current = Math.min(page, lastPage);
  const visible = matches.slice((current - 1) * MASTER_PAGE_SIZE, current * MASTER_PAGE_SIZE);
  const showActive = rows.some((r) => typeof r.active === "boolean") || Boolean(onToggleActive);
  const extraCols = (showActive ? 1 : 0) + (onEdit ? 1 : 0);

  return (
    <>
      {rows.length > MASTER_PAGE_SIZE / 2 ? (
        <ListToolbar>
          <SearchInput
            value={q}
            onChange={(next) => {
              setQ(next);
              setPage(1);
            }}
            placeholder={`Search ${headers[0].toLowerCase()}…`}
            delay={150}
          />
        </ListToolbar>
      ) : null}
      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              {headers.map((h) => (
                <th key={h}>{h}</th>
              ))}
              {showActive ? <th>Active</th> : null}
              {onEdit ? <th /> : null}
            </tr>
          </thead>
          <tbody>
            {visible.map(({ row, index }) => (
              <tr key={row.key}>
                {row.cells.map((cell, j) => (
                  <td key={j}>{cell}</td>
                ))}
                {showActive ? (
                  <td>
                    {onToggleActive && typeof row.active === "boolean" ? (
                      <Switch
                        checked={row.active}
                        aria-label={row.active ? "Active" : "Inactive"}
                        onChange={(next) => void onToggleActive(index, next)}
                      />
                    ) : (
                      row.active ? "Yes" : "No"
                    )}
                  </td>
                ) : null}
                {onEdit ? (
                  <td>
                    <Button variant="ghost" onClick={() => onEdit(index)}>
                      Edit
                    </Button>
                  </td>
                ) : null}
              </tr>
            ))}
            {!visible.length ? (
              <tr>
                <td colSpan={headers.length + extraCols} className={styles.emptyCell}>
                  {rows.length ? "No records match this search." : "Nothing yet — add the first record above."}
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>
      <Pager
        meta={{ current_page: current, last_page: lastPage, per_page: MASTER_PAGE_SIZE, total: matches.length }}
        noun="records"
        onPage={setPage}
      />
    </>
  );
}

const MASTER_PAGE_SIZE = 20;

function PaymentModesPanel({
  token,
  onSaved,
  onError,
}: {
  token: string;
  onSaved: (msg: string) => void | Promise<void>;
  onError: (msg: string | null) => void;
}) {
  const [rows, setRows] = useState<
    Array<{ id: number; name: string; is_active: boolean; project_id: number }>
  >([]);
  const [name, setName] = useState("");
  const [editingId, setEditingId] = useState<number | null>(null);
  const [loading, setLoading] = useState(true);

  async function load() {
    setLoading(true);
    try {
      const res = await fetchSettingsPaymentModes(token);
      setRows(res.data);
    } catch (err) {
      onError(toUserMessage(err, "Failed to load payment modes"));
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    void load();
  }, [token]);

  function resetForm() {
    setName("");
    setEditingId(null);
  }

  async function onCreate(e: FormEvent) {
    e.preventDefault();
    onError(null);
    try {
      if (editingId) {
        await updateSettingsPaymentMode(token, editingId, { name: name.trim() });
        resetForm();
        await load();
        await onSaved("Payment mode updated");
      } else {
        await createSettingsPaymentMode(token, { name: name.trim(), is_active: true });
        resetForm();
        await load();
        await onSaved("Payment mode added");
      }
    } catch (err) {
      onError(toUserMessage(err, "Could not save payment mode"));
    }
  }

  return (
    <section className={billStyles.formCard}>
      <h2>Payment modes</h2>
      <form className={billStyles.grid} onSubmit={onCreate}>
        <Input label="Name" value={name} onChange={(e) => setName(e.target.value)} required />
        <div style={{ alignSelf: "end", display: "flex", gap: 8 }}>
          <Button type="submit">{editingId ? "Save changes" : "Add mode"}</Button>
          {editingId ? (
            <Button type="button" variant="ghost" onClick={resetForm}>
              Cancel
            </Button>
          ) : null}
        </div>
      </form>
      {loading ? (
        <SkeletonRows />
      ) : (
        <MasterTable
          headers={["Name"]}
          rows={rows.map((r) => ({
            key: r.id,
            cells: [r.name],
            searchText: r.name,
            active: r.is_active,
          }))}
          onToggleActive={async (index, next) => {
            const row = rows[index];
            if (!row) return;
            try {
              await updateSettingsPaymentMode(token, row.id, { is_active: next });
              await load();
              await onSaved(next ? "Payment mode activated" : "Payment mode deactivated");
            } catch (err) {
              onError(toUserMessage(err, "Could not update"));
            }
          }}
          onEdit={(index) => {
            const row = rows[index];
            if (!row) return;
            setEditingId(row.id);
            setName(row.name);
          }}
        />
      )}
    </section>
  );
}

function ExpenseCategoriesPanel({
  token,
  onSaved,
  onError,
}: {
  token: string;
  onSaved: (msg: string) => void | Promise<void>;
  onError: (msg: string | null) => void;
}) {
  const [rows, setRows] = useState<ExpenseCategory[]>([]);
  const [name, setName] = useState("");
  const [editingId, setEditingId] = useState<number | null>(null);
  const [loading, setLoading] = useState(true);

  async function load() {
    setLoading(true);
    try {
      const res = await fetchSettingsExpenseCategories(token);
      setRows(res.data);
    } catch (err) {
      onError(toUserMessage(err, "Failed to load expense categories"));
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    void load();
  }, [token]);

  function resetForm() {
    setName("");
    setEditingId(null);
  }

  async function onCreate(e: FormEvent) {
    e.preventDefault();
    onError(null);
    try {
      if (editingId) {
        await updateSettingsExpenseCategory(token, editingId, { name: name.trim() });
        resetForm();
        await load();
        await onSaved("Expense category updated");
      } else {
        await createSettingsExpenseCategory(token, { name: name.trim() });
        resetForm();
        await load();
        await onSaved("Expense category added");
      }
    } catch (err) {
      onError(toUserMessage(err, "Could not save category"));
    }
  }

  return (
    <section className={billStyles.formCard}>
      <h2>Expense categories</h2>
      <form className={billStyles.grid} onSubmit={onCreate}>
        <Input label="Name" value={name} onChange={(e) => setName(e.target.value)} required maxLength={80} />
        <div style={{ alignSelf: "end", display: "flex", gap: 8 }}>
          <Button type="submit">{editingId ? "Save changes" : "Add category"}</Button>
          {editingId ? (
            <Button type="button" variant="ghost" onClick={resetForm}>
              Cancel
            </Button>
          ) : null}
        </div>
      </form>
      {loading ? (
        <SkeletonRows />
      ) : (
        <MasterTable
          headers={["Name"]}
          rows={rows.map((r) => ({
            key: r.id,
            cells: [r.name],
            searchText: r.name,
            active: r.is_active,
          }))}
          onToggleActive={async (index, next) => {
            const row = rows[index];
            if (!row) return;
            try {
              await updateSettingsExpenseCategory(token, row.id, { is_active: next });
              await load();
              await onSaved(next ? "Category activated" : "Category deactivated");
            } catch (err) {
              onError(toUserMessage(err, "Could not update"));
            }
          }}
          onEdit={(index) => {
            const row = rows[index];
            if (!row) return;
            setEditingId(row.id);
            setName(row.name);
          }}
        />
      )}
    </section>
  );
}
