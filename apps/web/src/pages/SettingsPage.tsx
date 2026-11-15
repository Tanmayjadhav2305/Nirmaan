import { useEffect, useState, type FormEvent } from "react";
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
  updateProject,
  updateSettingsPaymentMode,
  updateSettingsUser,
  updateSupplier,
  type SettingsOverview,
} from "../api/settings";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { Input } from "../components/ui/Input";
import { SkeletonCards, SkeletonRows } from "../components/ui/Skeleton";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";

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
  | "payment_modes";

const TABS: Array<{ key: Tab; label: string }> = [
  { key: "project", label: "Project" },
  { key: "users", label: "Users" },
  { key: "suppliers", label: "Suppliers" },
  { key: "materials", label: "Materials" },
  { key: "plans", label: "Material plans" },
  { key: "unload", label: "Unload spots" },
  { key: "flats", label: "Flats" },
  { key: "labour", label: "Labour" },
  { key: "complaint_types", label: "Complaint types" },
  { key: "payment_modes", label: "Payment modes" },
];

export function SettingsPage() {
  const { token, hasRole, projectId } = useAuth();
  const [tab, setTab] = useState<Tab>("project");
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
        setError(err instanceof Error ? err.message : "Failed to load settings"),
      )
      .finally(() => setBooting(false));
  }, [token, projectId]);

  if (!hasRole("mc", "ks")) {
    return (
      <div className={styles.page}>
        <p className={styles.lede}>Only the owner (and accounts for suppliers) can manage masters.</p>
      </div>
    );
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Settings</p>
          <h1 className={styles.title}>Users & masters</h1>
          <p className={styles.lede}>
            Create everything the prototype needs — no seed data required. Start with users and
            project masters, then walk the module flows.
          </p>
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
        {TABS.map((t) => (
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
      {tab === "users" && token && hasRole("mc") ? (
        <UsersPanel
          token={token}
          roles={overview?.roles ?? []}
          projectId={projectId ?? overview?.project.id}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {tab === "suppliers" && token ? (
        <SuppliersPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {tab === "materials" && token && hasRole("mc") ? (
        <MaterialsPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {tab === "plans" && token ? (
        <PlansPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {tab === "unload" && token && hasRole("mc") ? (
        <UnloadPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {tab === "flats" && token && hasRole("mc") ? (
        <FlatsPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {tab === "labour" && token && hasRole("mc") ? (
        <LabourPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {tab === "complaint_types" && token && hasRole("mc") ? (
        <ComplaintTypesPanel
          token={token}
          onSaved={async (msg) => {
            setNotice(msg);
            await refreshOverview();
          }}
          onError={setError}
        />
      ) : null}
      {tab === "payment_modes" && token && hasRole("mc") ? (
        <PaymentModesPanel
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
  is_active: boolean;
  geofence: SettingsOverview["project"]["geofence"];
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
  });
  const [form, setForm] = useState({
    name: "",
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
        res.data.map((p) => ({ id: p.id, name: p.name, code: p.code })),
      );
    } finally {
      setLoadingProjects(false);
    }
  }

  useEffect(() => {
    void loadProjects().catch((err) => {
      setLoadingProjects(false);
      onError(err instanceof Error ? err.message : "Could not load projects");
    });
  }, [token]);

  function startEdit(p: ProjectRow) {
    setEditingId(p.id);
    setForm({
      name: p.name,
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
      });
      setCreateForm({ name: "", code: "" });
      await loadProjects();
      setProjectId(created.data.id);
      await onSaved(`Created ${created.data.name}. Switched sidebar to this project.`);
    } catch (err) {
      onError(err instanceof Error ? err.message : "Could not create project");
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
      onError(err instanceof Error ? err.message : "Could not save project");
    } finally {
      setSaving(false);
    }
  }

  const editing = projects.find((p) => p.id === editingId) ?? null;

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onCreate}>
        <h2>New project</h2>
        <p className={styles.lede}>
          Add another site, then switch it from the sidebar project dropdown.
        </p>
        <div className={billStyles.grid}>
          <Input
            label="Project name"
            value={createForm.name}
            onChange={(e) => setCreateForm({ ...createForm, name: e.target.value })}
            placeholder="e.g. Sunrise Heights"
            required
          />
          <Input
            label="Code (optional)"
            value={createForm.code}
            onChange={(e) =>
              setCreateForm({
                ...createForm,
                code: e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, ""),
              })
            }
            placeholder="auto from name if blank"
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
                    <td>{p.is_active ? "Yes" : "No"}</td>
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
                <td colSpan={4} className={styles.emptyCell}>
                  No projects yet — create one above, or re-login after bootstrap.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>
      {loadingProjects ? <SkeletonRows rows={3} cols={4} /> : null}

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
  projectId,
  onSaved,
  onError,
}: {
  token: string;
  roles: Array<{ code: string; name: string }>;
  projectId?: number;
  onSaved: (msg: string) => Promise<void>;
  onError: (msg: string) => void;
}) {
  const [rows, setRows] = useState<Awaited<ReturnType<typeof fetchSettingsUsers>>["data"]>([]);
  const [form, setForm] = useState({
    name: "",
    email: "",
    phone: "",
    password: "password",
    role_code: "ps",
  });

  async function load() {
    setRows((await fetchSettingsUsers(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(err instanceof Error ? err.message : "Load failed"));
  }, [token]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      await createSettingsUser(token, {
        ...form,
        project_ids: projectId ? [projectId] : [],
      });
      setForm({ name: "", email: "", phone: "", password: "password", role_code: "ps" });
      await load();
      await onSaved("User created.");
    } catch (err) {
      onError(err instanceof Error ? err.message : "Could not create user");
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>Add user</h2>
        <div className={billStyles.grid}>
          <Input label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          <Input label="Email" type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required />
          <Input label="Phone" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} />
          <Input label="Password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} required />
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

      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>Name</th>
              <th>Email</th>
              <th>Role</th>
              <th>Active</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.id}>
                <td>{row.name}</td>
                <td>{row.email}</td>
                <td>{row.role?.name}</td>
                <td>{row.is_active ? "Yes" : "No"}</td>
                <td>
                  <Button
                    variant="ghost"
                    onClick={() =>
                      void updateSettingsUser(token, row.id, { is_active: !row.is_active })
                        .then(load)
                        .then(() => onSaved("User updated."))
                        .catch((err) => onError(err instanceof Error ? err.message : "Update failed"))
                    }
                  >
                    {row.is_active ? "Deactivate" : "Activate"}
                  </Button>
                </td>
              </tr>
            ))}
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

  async function load() {
    setRows((await fetchSettingsSuppliers(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(err instanceof Error ? err.message : "Load failed"));
  }, [token]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      await createSupplier(token, form);
      setForm({ name: "", phone: "", gstin: "" });
      await load();
      await onSaved("Supplier added.");
    } catch (err) {
      onError(err instanceof Error ? err.message : "Could not save");
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>Add supplier</h2>
        <div className={billStyles.grid}>
          <Input label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          <Input label="Phone" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} />
          <Input label="GSTIN" value={form.gstin} onChange={(e) => setForm({ ...form, gstin: e.target.value })} />
        </div>
        <Button type="submit">Add supplier</Button>
      </form>
      <MasterTable
        headers={["Name", "Phone", "GSTIN", "Active"]}
        rows={rows.map((r) => [r.name, r.phone ?? "—", r.gstin ?? "—", r.is_active ? "Yes" : "No"])}
        onToggle={async (i) => {
          const row = rows[i];
          await updateSupplier(token, row.id, { is_active: !row.is_active });
          await load();
          await onSaved("Supplier updated.");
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

  async function load() {
    setRows((await fetchSettingsMaterials(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(err instanceof Error ? err.message : "Load failed"));
  }, [token]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      await createMaterial(token, form);
      setForm({ name: "", default_unit: "brass" });
      await load();
      await onSaved("Material added.");
    } catch (err) {
      onError(err instanceof Error ? err.message : "Could not save");
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>Add material</h2>
        <div className={billStyles.grid}>
          <Input label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          <Input
            label="Default unit"
            value={form.default_unit}
            onChange={(e) => setForm({ ...form, default_unit: e.target.value })}
            required
          />
        </div>
        <Button type="submit">Add material</Button>
      </form>
      <MasterTable
        headers={["Name", "Unit", "Active"]}
        rows={rows.map((r) => [r.name, r.default_unit, r.is_active ? "Yes" : "No"])}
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
    void load().catch((err) => onError(err instanceof Error ? err.message : "Load failed"));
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
      onError(err instanceof Error ? err.message : "Could not save");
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
        rows={rows.map((r) => [
          r.material?.name ?? "—",
          String(r.planned_qty),
          r.unit,
        ])}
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

  async function load() {
    setRows((await fetchUnloadLocations(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(err instanceof Error ? err.message : "Load failed"));
  }, [token]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      await createUnloadLocation(token, { name });
      setName("");
      await load();
      await onSaved("Unload location added.");
    } catch (err) {
      onError(err instanceof Error ? err.message : "Could not save");
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>Add unload location</h2>
        <Input label="Name" value={name} onChange={(e) => setName(e.target.value)} required />
        <Button type="submit">Add</Button>
      </form>
      <MasterTable
        headers={["Name", "Active"]}
        rows={rows.map((r) => [r.name, r.is_active ? "Yes" : "No"])}
      />
    </>
  );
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
    configuration: "2 BHK",
    carpet_area: "742",
  });

  async function load() {
    setRows((await fetchSettingsFlats(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(err instanceof Error ? err.message : "Load failed"));
  }, [token]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      const res = await bulkCreateFlats(token, {
        wing: bulk.wing,
        floor_from: Number(bulk.floor_from),
        floor_to: Number(bulk.floor_to),
        units_per_floor: Number(bulk.units_per_floor),
        configuration: bulk.configuration,
        carpet_area: Number(bulk.carpet_area),
      });
      await load();
      await onSaved(`Created ${res.created} flats.`);
    } catch (err) {
      onError(err instanceof Error ? err.message : "Could not create flats");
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
          <Input label="Units / floor" type="number" value={bulk.units_per_floor} onChange={(e) => setBulk({ ...bulk, units_per_floor: e.target.value })} required />
          <Input label="Configuration" value={bulk.configuration} onChange={(e) => setBulk({ ...bulk, configuration: e.target.value })} />
          <Input label="Carpet area" type="number" value={bulk.carpet_area} onChange={(e) => setBulk({ ...bulk, carpet_area: e.target.value })} />
        </div>
        <Button type="submit">Generate flats</Button>
      </form>
      <MasterTable
        headers={["Flat", "Config", "Carpet", "Status"]}
        rows={rows.map((r) => [
          `${r.wing}-${r.number}`,
          r.configuration ?? "—",
          r.carpet_area != null ? String(r.carpet_area) : "—",
          r.status,
        ])}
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

  async function load() {
    setRows((await fetchLabour(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(err instanceof Error ? err.message : "Load failed"));
  }, [token]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      await createLabour(token, form);
      setForm({ name: "", trade: "Plumbing", mobile: "" });
      await load();
      await onSaved("Labour contractor added.");
    } catch (err) {
      onError(err instanceof Error ? err.message : "Could not save");
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>Add labour / contractor</h2>
        <div className={billStyles.grid}>
          <Input label="Name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required />
          <Input label="Trade" value={form.trade} onChange={(e) => setForm({ ...form, trade: e.target.value })} />
          <Input label="Mobile" value={form.mobile} onChange={(e) => setForm({ ...form, mobile: e.target.value })} />
        </div>
        <Button type="submit">Add</Button>
      </form>
      <MasterTable
        headers={["Name", "Trade", "Mobile", "Active"]}
        rows={rows.map((r) => [r.name, r.trade ?? "—", r.mobile ?? "—", r.is_active ? "Yes" : "No"])}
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

  async function load() {
    setRows((await fetchComplaintTypes(token)).data);
  }

  useEffect(() => {
    void load().catch((err) => onError(err instanceof Error ? err.message : "Load failed"));
  }, [token]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    try {
      await createComplaintType(token, {
        name: form.name,
        default_sla_days: Number(form.default_sla_days),
        default_priority: form.default_priority,
      });
      setForm({ name: "", default_sla_days: "3", default_priority: "medium" });
      await load();
      await onSaved("Complaint type added.");
    } catch (err) {
      onError(err instanceof Error ? err.message : "Could not save");
    }
  }

  return (
    <>
      <form className={billStyles.formCard} onSubmit={onSubmit}>
        <h2>Add complaint type</h2>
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
        <Button type="submit">Add type</Button>
      </form>
      <MasterTable
        headers={["Name", "SLA days", "Priority", "Active"]}
        rows={rows.map((r) => [
          r.name,
          String(r.default_sla_days),
          r.default_priority,
          r.is_active ? "Yes" : "No",
        ])}
      />
    </>
  );
}

function MasterTable({
  headers,
  rows,
  onToggle,
}: {
  headers: string[];
  rows: string[][];
  onToggle?: (index: number) => void | Promise<void>;
}) {
  return (
    <div className={styles.tableWrap}>
      <table className={styles.table}>
        <thead>
          <tr>
            {headers.map((h) => (
              <th key={h}>{h}</th>
            ))}
            {onToggle ? <th /> : null}
          </tr>
        </thead>
        <tbody>
          {rows.map((row, i) => (
            <tr key={`${row[0]}-${i}`}>
              {row.map((cell, j) => (
                <td key={j}>{cell}</td>
              ))}
              {onToggle ? (
                <td>
                  <Button variant="ghost" onClick={() => void onToggle(i)}>
                    Toggle
                  </Button>
                </td>
              ) : null}
            </tr>
          ))}
          {!rows.length ? (
            <tr>
              <td colSpan={headers.length + (onToggle ? 1 : 0)} className={styles.emptyCell}>
                Nothing yet — add the first record above.
              </td>
            </tr>
          ) : null}
        </tbody>
      </table>
    </div>
  );
}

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
  const [loading, setLoading] = useState(true);

  async function load() {
    setLoading(true);
    try {
      const res = await fetchSettingsPaymentModes(token);
      setRows(res.data);
    } catch (err) {
      onError(err instanceof Error ? err.message : "Failed to load payment modes");
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    void load();
  }, [token]);

  async function onCreate(e: FormEvent) {
    e.preventDefault();
    onError(null);
    try {
      await createSettingsPaymentMode(token, { name: name.trim(), is_active: true });
      setName("");
      await load();
      await onSaved("Payment mode added");
    } catch (err) {
      onError(err instanceof Error ? err.message : "Could not add payment mode");
    }
  }

  return (
    <section className={billStyles.formCard}>
      <h2>Payment modes</h2>
      <p className={styles.lede}>
        Owner-managed modes (Cheque, UPI, NEFT…) used on the booking payment ledger.
      </p>
      <form className={billStyles.grid} onSubmit={onCreate}>
        <Input label="Name" value={name} onChange={(e) => setName(e.target.value)} required />
        <div style={{ alignSelf: "end" }}>
          <Button type="submit">Add mode</Button>
        </div>
      </form>
      {loading ? (
        <SkeletonRows />
      ) : (
        <MasterTable
          headers={["Name", "Active"]}
          rows={rows.map((r) => [r.name, r.is_active ? "Yes" : "No"])}
          onToggle={async (index) => {
            const row = rows[index];
            if (!row) return;
            try {
              await updateSettingsPaymentMode(token, row.id, {
                is_active: !row.is_active,
              });
              await load();
              await onSaved("Payment mode updated");
            } catch (err) {
              onError(err instanceof Error ? err.message : "Could not update");
            }
          }}
        />
      )}
    </section>
  );
}
