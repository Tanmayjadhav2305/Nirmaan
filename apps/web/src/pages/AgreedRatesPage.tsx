import { useCallback, useEffect, useState, type FormEvent } from "react";
import { createAgreedRate, fetchAgreedRates, type AgreedRateRow } from "../api/bills";
import { apiRequest } from "../api/client";
import { EMPTY_META, type PageMeta } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { Input } from "../components/ui/Input";
import { FilterSelect, ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { SkeletonRows } from "../components/ui/Skeleton";
import { useToast } from "../components/ui/Toast";
import styles from "./DeliveriesPage.module.css";
import formStyles from "./BillsPage.module.css";
import { fmtDate, todayIso } from "./billingUi";
import { toUserMessage } from "../api/errors";


type MasterOption = { id: number; name: string; default_unit?: string };

const EMPTY_FILTERS = { q: "", supplier_id: "", material_id: "" };

export function AgreedRatesPage() {
  const { token, hasRole, projectId } = useAuth();
  const toast = useToast();
  const [rows, setRows] = useState<AgreedRateRow[]>([]);
  const [meta, setMeta] = useState<PageMeta>(EMPTY_META);
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [suppliers, setSuppliers] = useState<MasterOption[]>([]);
  const [materials, setMaterials] = useState<MasterOption[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [form, setForm] = useState({
    supplier_id: "",
    material_id: "",
    rate: "",
    unit: "",
    applies_from: todayIso(),
  });

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      const res = await fetchAgreedRates(token, { ...filters, page });
      setRows(res.data);
      setMeta(res.meta);
      setError(null);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load rates"));
    } finally {
      setLoading(false);
    }
  }, [token, filters, page]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  useEffect(() => {
    if (!token) return;
    setPage(1);
    apiRequest<{ suppliers: MasterOption[]; materials: MasterOption[] }>("/materials/masters", { token })
      .then((masters) => {
        setSuppliers(masters.suppliers);
        setMaterials(masters.materials);
      })
      .catch(() => undefined);
  }, [token, projectId]);

  function patchFilters(next: Partial<typeof EMPTY_FILTERS>) {
    setFilters((prev) => ({ ...prev, ...next }));
    setPage(1);
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    if (!token || !hasRole("mc")) return;
    setSaving(true);
    try {
      await createAgreedRate(token, {
        supplier_id: Number(form.supplier_id),
        material_id: Number(form.material_id),
        rate: Number(form.rate),
        unit: form.unit,
        applies_from: form.applies_from,
      });
      toast.success("Rate saved. New bills will be checked against it.");
      setForm((f) => ({ ...f, rate: "" }));
      if (page === 1) void load();
      else setPage(1);
    } catch (err) {
      toast.error(toUserMessage(err, "Could not save rate"));
    } finally {
      setSaving(false);
    }
  }

  const hasFilters = Object.values(filters).some(Boolean);

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Materials</p>
          <h1 className={styles.title}>Agreed rates</h1>
          <p className={styles.lede}>
            Bills are checked against these automatically. A new rate applies from its date; older
            rates stay for history. Only the owner can add a rate.
          </p>
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      {hasRole("mc") ? (
        <form className={formStyles.formCard} onSubmit={onSubmit}>
          <h2>Add rate</h2>
          <div className={formStyles.grid}>
            <label className={formStyles.field}>
              <span>Supplier</span>
              <select
                value={form.supplier_id}
                onChange={(e) => setForm({ ...form, supplier_id: e.target.value })}
                required
              >
                <option value="">Select</option>
                {suppliers.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </select>
            </label>
            <label className={formStyles.field}>
              <span>Material</span>
              <select
                value={form.material_id}
                onChange={(e) => {
                  const material = materials.find((m) => String(m.id) === e.target.value);
                  setForm({
                    ...form,
                    material_id: e.target.value,
                    unit: material?.default_unit ?? form.unit,
                  });
                }}
                required
              >
                <option value="">Select</option>
                {materials.map((m) => (
                  <option key={m.id} value={m.id}>
                    {m.name}
                  </option>
                ))}
              </select>
            </label>
            <Input
              label="Rate (₹)"
              name="rate"
              type="number"
              step="0.01"
              min="0.01"
              value={form.rate}
              onChange={(e) => setForm({ ...form, rate: e.target.value })}
              required
            />
            <Input
              label="Unit"
              name="unit"
              value={form.unit}
              onChange={(e) => setForm({ ...form, unit: e.target.value })}
              required
            />
            <Input
              label="Applies from"
              name="applies_from"
              type="date"
              value={form.applies_from}
              onChange={(e) => setForm({ ...form, applies_from: e.target.value })}
              required
            />
          </div>
          <Button type="submit" disabled={saving}>
            {saving ? "Saving…" : "Save rate"}
          </Button>
        </form>
      ) : (
        <p className={styles.empty}>Accounts can view rates; only the owner can add them.</p>
      )}

      <ListToolbar canClear={hasFilters} onClear={() => patchFilters(EMPTY_FILTERS)}>
        <SearchInput value={filters.q} onChange={(q) => patchFilters({ q })} placeholder="Search supplier or material" />
        <FilterSelect
          label="Supplier"
          allLabel="All suppliers"
          value={filters.supplier_id}
          onChange={(supplier_id) => patchFilters({ supplier_id })}
          options={suppliers.map((s) => ({ value: String(s.id), label: s.name }))}
        />
        <FilterSelect
          label="Material"
          allLabel="All materials"
          value={filters.material_id}
          onChange={(material_id) => patchFilters({ material_id })}
          options={materials.map((m) => ({ value: String(m.id), label: m.name }))}
        />
      </ListToolbar>

      {loading && !rows.length ? (
        <SkeletonRows rows={5} cols={7} />
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Supplier</th>
                <th>Item</th>
                <th>Agreed rate</th>
                <th>Unit</th>
                <th>Variance</th>
                <th>Applies from</th>
                <th>Set by</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>{row.supplier.name}</td>
                  <td>{row.material.name}</td>
                  <td>₹{row.rate.toLocaleString("en-IN")}</td>
                  <td>{row.unit}</td>
                  <td>{row.allowed_variance_pct}%</td>
                  <td>{fmtDate(row.applies_from)}</td>
                  <td>{row.set_by ?? "—"}</td>
                </tr>
              ))}
              {!rows.length ? (
                <tr>
                  <td colSpan={7} className={styles.emptyCell}>
                    {hasFilters ? "No rates match these filters." : "No rates yet."}
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      )}

      <Pager meta={meta} noun="rates" loading={loading} onPage={setPage} />
    </div>
  );
}
