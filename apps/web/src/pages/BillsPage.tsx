import { useEffect, useState, type FormEvent } from "react";
import {
  approveBill,
  createBill,
  fetchBill,
  fetchBills,
  sendBackBill,
  type BillRow,
  type MatchResult,
} from "../api/bills";
import { apiRequest } from "../api/client";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { Input } from "../components/ui/Input";
import { useToast } from "../components/ui/Toast";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";

type MasterOption = { id: number; name: string; default_unit?: string };

export function BillsPage() {
  const { token, projectId } = useAuth();
  const toast = useToast();
  const [status, setStatus] = useState("to_check");
  const [rows, setRows] = useState<BillRow[]>([]);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [suppliers, setSuppliers] = useState<MasterOption[]>([]);
  const [materials, setMaterials] = useState<MasterOption[]>([]);
  const [selected, setSelected] = useState<BillRow | null>(null);
  const [match, setMatch] = useState<MatchResult | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [form, setForm] = useState({
    supplier_id: "",
    bill_no: "",
    bill_date: "2026-10-18",
    period_from: "2026-10-12",
    period_to: "2026-10-18",
    gst_pct: "5",
    material_id: "",
    qty: "6",
    unit: "brass",
    rate_on_bill: "4200",
  });

  async function load() {
    if (!token) return;
    try {
      const [bills, masters] = await Promise.all([
        fetchBills(token, status || undefined),
        apiRequest<{ suppliers: MasterOption[]; materials: MasterOption[] }>(
          "/materials/masters",
          { token },
        ),
      ]);
      setRows(bills.data);
      setCounts(bills.counts);
      setSuppliers(masters.suppliers);
      setMaterials(masters.materials);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load bills");
    }
  }

  useEffect(() => {
    void load();
  }, [token, status, projectId]);

  async function openBill(row: BillRow) {
    if (!token) return;
    const res = await fetchBill(token, row.id);
    setSelected(res.data);
    setMatch(res.match);
  }

  async function onCreate(e: FormEvent) {
    e.preventDefault();
    if (!token) return;
    setError(null);
    try {
      const res = await createBill(token, {
        supplier_id: Number(form.supplier_id),
        bill_no: form.bill_no,
        bill_date: form.bill_date,
        period_from: form.period_from,
        period_to: form.period_to,
        gst_pct: Number(form.gst_pct),
        lines: [
          {
            material_id: Number(form.material_id),
            qty: Number(form.qty),
            unit: form.unit,
            rate_on_bill: Number(form.rate_on_bill),
          },
        ],
      });
      setSelected(res.data);
      setMatch(res.match);
      setStatus("to_check");
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not create bill");
    }
  }

  async function onApprove() {
    if (!token || !selected) return;
    try {
      const res = await approveBill(token, selected.id);
      toast.success("Bill approved at agreed rate");
      setSelected(res.data);
      setMatch(null);
      await load();
    } catch (err) {
      const message = err instanceof Error ? err.message : "Approve failed";
      setError(message);
      toast.error(message);
    }
  }

  async function onSendBack() {
    if (!token || !selected) return;
    try {
      const res = await sendBackBill(token, selected.id, "Rate or qty mismatch");
      setSelected(res.data);
      toast.info("Bill sent back to supplier");
      await load();
    } catch (err) {
      const message = err instanceof Error ? err.message : "Send back failed";
      setError(message);
      toast.error(message);
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Materials</p>
          <h1 className={styles.title}>Supplier bills</h1>
          <p className={styles.lede}>
            Enter weekly bills, match to site deliveries, approve at agreed rate.
          </p>
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <div className={billStyles.tabs}>
        {(
          [
            { key: "", label: "All", count: counts.all },
            { key: "to_check", label: "To check", count: counts.to_check },
            { key: "cleared", label: "Cleared", count: counts.cleared },
            { key: "sent_back", label: "Sent back", count: counts.sent_back },
          ] as const
        ).map((tab) => (
          <button
            key={tab.key || "all"}
            type="button"
            className={`${billStyles.tab} ${status === tab.key ? billStyles.tabActive : ""}`}
            onClick={() => setStatus(tab.key)}
          >
            {tab.label} ({tab.count ?? 0})
          </button>
        ))}
      </div>

      <form className={billStyles.formCard} onSubmit={onCreate}>
        <h2>New bill</h2>
        <div className={billStyles.grid}>
          <label className={billStyles.field}>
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
          <Input
            label="Bill no."
            name="bill_no"
            value={form.bill_no}
            onChange={(e) => setForm({ ...form, bill_no: e.target.value })}
            required
          />
          <Input
            label="Bill date"
            name="bill_date"
            type="date"
            value={form.bill_date}
            onChange={(e) => setForm({ ...form, bill_date: e.target.value })}
            required
          />
          <Input
            label="Period from"
            name="period_from"
            type="date"
            value={form.period_from}
            onChange={(e) => setForm({ ...form, period_from: e.target.value })}
            required
          />
          <Input
            label="Period to"
            name="period_to"
            type="date"
            value={form.period_to}
            onChange={(e) => setForm({ ...form, period_to: e.target.value })}
            required
          />
          <Input
            label="GST %"
            name="gst_pct"
            type="number"
            value={form.gst_pct}
            onChange={(e) => setForm({ ...form, gst_pct: e.target.value })}
            required
          />
          <label className={billStyles.field}>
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
            label="Qty"
            name="qty"
            type="number"
            step="0.001"
            value={form.qty}
            onChange={(e) => setForm({ ...form, qty: e.target.value })}
            required
          />
          <Input
            label="Rate on bill"
            name="rate_on_bill"
            type="number"
            step="0.01"
            value={form.rate_on_bill}
            onChange={(e) => setForm({ ...form, rate_on_bill: e.target.value })}
            required
          />
        </div>
        <Button type="submit">Save & match with deliveries</Button>
      </form>

      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>Bill no.</th>
              <th>Supplier</th>
              <th>Period</th>
              <th>Deliveries</th>
              <th>Billed</th>
              <th>Approved</th>
              <th>Saved</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={row.id} onClick={() => void openBill(row)}>
                <td className={styles.mono}>{row.bill_no}</td>
                <td>{row.supplier?.name}</td>
                <td>
                  {row.period_from} → {row.period_to}
                </td>
                <td>{row.deliveries_count}</td>
                <td>₹{row.billed_amount.toLocaleString("en-IN")}</td>
                <td>
                  {row.approved_amount != null
                    ? `₹${row.approved_amount.toLocaleString("en-IN")}`
                    : "—"}
                </td>
                <td>
                  {row.saved_amount != null
                    ? `₹${row.saved_amount.toLocaleString("en-IN")}`
                    : "—"}
                </td>
                <td>{row.status.replaceAll("_", " ")}</td>
              </tr>
            ))}
            {!rows.length ? (
              <tr>
                <td colSpan={8} className={styles.emptyCell}>
                  No bills in this tab.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>

      {selected ? (
        <div className={styles.drawerBackdrop} onClick={() => setSelected(null)}>
          <aside className={styles.drawer} onClick={(e) => e.stopPropagation()}>
            <header className={styles.drawerHeader}>
              <div>
                <p className={styles.eyebrow}>{selected.bill_no}</p>
                <h2>{selected.supplier?.name}</h2>
              </div>
              <Button variant="ghost" onClick={() => setSelected(null)}>
                Close
              </Button>
            </header>

            {match ? (
              <div className={billStyles.matchGrid}>
                <div
                  className={`${billStyles.matchCard} ${match.qty_ok ? billStyles.matchOk : billStyles.matchBad}`}
                >
                  <strong>Quantity</strong>
                  {match.qty_matched} vs {match.qty_on_bill}
                </div>
                <div
                  className={`${billStyles.matchCard} ${match.rate_ok ? billStyles.matchOk : billStyles.matchBad}`}
                >
                  <strong>Rate</strong>
                  ₹{match.bill_rate ?? "—"} vs ₹{match.agreed_rate ?? "—"} agreed
                </div>
                <div className={billStyles.matchCard}>
                  <strong>Payable at agreed</strong>
                  ₹{match.payable_at_agreed.toLocaleString("en-IN")}
                  <div>Save ₹{match.saved_if_agreed.toLocaleString("en-IN")}</div>
                </div>
              </div>
            ) : null}

            {selected.status === "to_check" ? (
              <div className={billStyles.actions}>
                <Button onClick={() => void onApprove()}>Approve at agreed rate</Button>
                <Button variant="danger" onClick={() => void onSendBack()}>
                  Send back to supplier
                </Button>
              </div>
            ) : null}
          </aside>
        </div>
      ) : null}
    </div>
  );
}
