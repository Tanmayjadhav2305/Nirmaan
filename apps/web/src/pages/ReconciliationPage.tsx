import { useEffect, useMemo, useState } from "react";
import {
  downloadTallyExport,
  fetchReconciliation,
  importTally,
  markPostedInTally,
  type ReconRow,
} from "../api/reconciliation";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import styles from "./DeliveriesPage.module.css";
import billStyles from "./BillsPage.module.css";

export function ReconciliationPage() {
  const { token, projectId } = useAuth();
  const [rows, setRows] = useState<ReconRow[]>([]);
  const [asOf, setAsOf] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function load() {
    if (!token) return;
    setError(null);
    try {
      const res = await fetchReconciliation(token);
      setRows(res.data);
      setAsOf(res.tally_as_of);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load reconciliation");
    }
  }

  useEffect(() => {
    void load();
  }, [token, projectId]);

  const alert = useMemo(() => rows.find((r) => r.alert)?.alert ?? null, [rows]);

  async function onExport() {
    if (!token) return;
    setBusy(true);
    try {
      await downloadTallyExport(token);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Export failed");
    } finally {
      setBusy(false);
    }
  }

  async function onMarkPosted() {
    if (!token) return;
    setBusy(true);
    try {
      await markPostedInTally(token);
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not mark posted");
    } finally {
      setBusy(false);
    }
  }

  async function onDemoImport() {
    if (!token) return;
    const cement = rows.find((r) => r.material.toLowerCase().includes("cement"));
    if (!cement) {
      setError("Cement material plan not found to demo import.");
      return;
    }
    setBusy(true);
    try {
      // Prototype-style mismatch: Tally higher than cleared bills
      const billedImpliedAmount = cement.billed * 365;
      await importTally(token, {
        as_of: "2026-10-18",
        rows: [
          {
            material_id: cement.material_id,
            amount: billedImpliedAmount + 74825,
            avg_rate: 365,
          },
        ],
      });
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Import failed");
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Materials</p>
          <h1 className={styles.title}>Material reconciliation</h1>
          <p className={styles.lede}>
            Site records vs bills vs Tally
            {asOf ? ` · Tally figures reported ${asOf}` : ""}.
          </p>
        </div>
        <div className={billStyles.actions}>
          <Button variant="secondary" disabled={busy} onClick={() => void onDemoImport()}>
            Import sample Tally
          </Button>
          <Button variant="secondary" disabled={busy} onClick={() => void onMarkPosted()}>
            Mark exported as posted
          </Button>
          <Button disabled={busy} onClick={() => void onExport()}>
            Export for Tally
          </Button>
        </div>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}
      {alert ? <p className={styles.error}>{alert}</p> : null}

      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>Material</th>
              <th>Planned</th>
              <th>Recorded on site</th>
              <th>Billed</th>
              <th>Amount in Tally</th>
              <th>Avg rate</th>
              <th>Qty implied by Tally</th>
              <th>Check</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => {
              const bad = row.check !== "Matches" && row.check !== "unbilled";
              return (
                <tr key={row.material_id}>
                  <td>{row.material}</td>
                  <td>
                    {row.planned ?? "—"} {row.unit}
                  </td>
                  <td>
                    {row.recorded_on_site} {row.unit}
                  </td>
                  <td>
                    {row.billed} {row.unit}
                  </td>
                  <td>
                    {row.amount_in_tally != null
                      ? `₹${row.amount_in_tally.toLocaleString("en-IN")}`
                      : "—"}
                  </td>
                  <td>{row.avg_rate != null ? `₹${row.avg_rate}` : "—"}</td>
                  <td>{row.qty_implied_by_tally ?? "—"}</td>
                  <td className={bad ? styles.error : undefined}>{row.check}</td>
                </tr>
              );
            })}
            {!rows.length ? (
              <tr>
                <td colSpan={8} className={styles.emptyCell}>
                  No material plans yet.
                </td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>
    </div>
  );
}
