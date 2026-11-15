import { useEffect, useState, type FormEvent } from "react";
import { createAgreedRate, fetchAgreedRates, type AgreedRateRow } from "../api/bills";
import { apiRequest } from "../api/client";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { Input } from "../components/ui/Input";
import styles from "./DeliveriesPage.module.css";
import formStyles from "./BillsPage.module.css";

type MasterOption = { id: number; name: string; default_unit?: string };

export function AgreedRatesPage() {
  const { token, hasRole, projectId } = useAuth();
  const [rows, setRows] = useState<AgreedRateRow[]>([]);
  const [suppliers, setSuppliers] = useState<MasterOption[]>([]);
  const [materials, setMaterials] = useState<MasterOption[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [form, setForm] = useState({
    supplier_id: "",
    material_id: "",
    rate: "",
    unit: "brass",
    applies_from: "2026-04-01",
  });

  async function load() {
    if (!token) return;
    try {
      const [rates, masters] = await Promise.all([
        fetchAgreedRates(token),
        apiRequest<{
          suppliers: MasterOption[];
          materials: MasterOption[];
        }>("/materials/masters", { token }),
      ]);
      setRows(rates.data);
      setSuppliers(masters.suppliers);
      setMaterials(masters.materials);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load rates");
    }
  }

  useEffect(() => {
    void load();
  }, [token, projectId]);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    if (!token || !hasRole("mc")) return;
    setError(null);
    try {
      await createAgreedRate(token, {
        supplier_id: Number(form.supplier_id),
        material_id: Number(form.material_id),
        rate: Number(form.rate),
        unit: form.unit,
        applies_from: form.applies_from,
      });
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not save rate");
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Materials</p>
          <h1 className={styles.title}>Agreed rates</h1>
          <p className={styles.lede}>
            Bills are checked against these automatically. Only the owner can change a rate.
          </p>
        </div>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}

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
          <Button type="submit">Save rate</Button>
        </form>
      ) : (
        <p className={styles.empty}>Accounts can view rates; only owner can edit.</p>
      )}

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
                <td>{row.applies_from}</td>
                <td>{row.set_by ?? "—"}</td>
              </tr>
            ))}
            {!rows.length ? (
              <tr>
                <td colSpan={7} className={styles.emptyCell}>
                  No rates yet.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>
    </div>
  );
}
