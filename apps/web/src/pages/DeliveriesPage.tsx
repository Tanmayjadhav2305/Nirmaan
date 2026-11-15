import { useEffect, useState } from "react";
import {
  fetchDeliveries,
  fetchDelivery,
  type DeliveryRow,
  type DeliverySummary,
} from "../api/deliveries";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { ImageGallery } from "../components/ui/ImageGallery";
import { Input } from "../components/ui/Input";
import { SkeletonRows } from "../components/ui/Skeleton";
import { useToast } from "../components/ui/Toast";
import styles from "./DeliveriesPage.module.css";

function statusClass(status: string) {
  if (status === "billed") return styles.statusBilled;
  if (status === "new") return styles.statusNew;
  return styles.statusUnbilled;
}

export function DeliveriesPage() {
  const { token, projectId } = useAuth();
  const toast = useToast();
  const [summaries, setSummaries] = useState<DeliverySummary[]>([]);
  const [rows, setRows] = useState<DeliveryRow[]>([]);
  const [q, setQ] = useState("");
  const [filter, setFilter] = useState("this_week");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [selected, setSelected] = useState<DeliveryRow | null>(null);

  async function load() {
    if (!token) return;
    setLoading(true);
    setError(null);
    try {
      const res = await fetchDeliveries(token, {
        projectId: projectId ?? undefined,
        filter,
        q: q || undefined,
      });
      setSummaries(res.summaries);
      setRows(res.data);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load deliveries");
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    void load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [token, projectId, filter]);

  async function openDetail(row: DeliveryRow) {
    if (!token) return;
    try {
      const res = await fetchDelivery(token, row.id, projectId ?? undefined);
      setSelected(res.data);
    } catch (err) {
      const message = err instanceof Error ? err.message : "Failed to open delivery";
      setError(message);
      toast.error(message);
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Materials</p>
          <h1 className={styles.title}>Deliveries</h1>
          <p className={styles.lede}>
            Live site receipts with photo proof. Empty until supervisors log trucks.
          </p>
        </div>
        <div className={styles.toolbar}>
          <select
            className={styles.select}
            value={filter}
            onChange={(e) => setFilter(e.target.value)}
          >
            <option value="this_week">This week</option>
            <option value="">All time</option>
          </select>
          <form
            className={styles.search}
            onSubmit={(e) => {
              e.preventDefault();
              void load();
            }}
          >
            <Input
              label="Search"
              name="q"
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder="Number, supplier, vehicle…"
            />
            <Button type="submit" variant="secondary">
              Search
            </Button>
          </form>
        </div>
      </header>

      <section className={styles.summaries}>
        {summaries.map((s) => {
          const pct = s.planned > 0 ? Math.min(100, (s.received / s.planned) * 100) : 0;
          return (
            <article key={s.material_id} className={styles.summaryCard}>
              <div className={styles.summaryTop}>
                <strong>{s.material}</strong>
                <span>
                  {s.received} / {s.planned} {s.unit}
                </span>
              </div>
              <div className={styles.bar}>
                <div className={styles.barFill} style={{ width: `${pct}%` }} />
              </div>
            </article>
          );
        })}
        {!summaries.length && !loading ? (
          <p className={styles.empty}>No material plans yet for this project.</p>
        ) : null}
      </section>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      {loading ? <SkeletonRows rows={6} cols={5} /> : null}

      <div className={styles.tableWrap}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>No.</th>
              <th>Received</th>
              <th>Supplier</th>
              <th>Material</th>
              <th>Qty</th>
              <th>Vehicle</th>
              <th>Challan</th>
              <th>Proof</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {loading ? (
              <tr>
                <td colSpan={9}>Loading…</td>
              </tr>
            ) : rows.length === 0 ? (
              <tr>
                <td colSpan={9} className={styles.emptyCell}>
                  No deliveries yet. Site supervisors will create them from mobile.
                </td>
              </tr>
            ) : (
              rows.map((row) => (
                <tr key={row.id} onClick={() => void openDetail(row)}>
                  <td className={styles.mono}>{row.number}</td>
                  <td>{new Date(row.received_at).toLocaleString()}</td>
                  <td>{row.supplier?.name}</td>
                  <td>{row.material?.name}</td>
                  <td>
                    {row.quantity} {row.unit}
                  </td>
                  <td>{row.vehicle_no ?? "—"}</td>
                  <td>{row.challan_no ?? "—"}</td>
                  <td>{row.proof_count ?? 0}</td>
                  <td>
                    <span className={`${styles.status} ${statusClass(row.status)}`}>
                      {row.status}
                    </span>
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>

      {selected ? (
        <div className={styles.drawerBackdrop} onClick={() => setSelected(null)}>
          <aside className={styles.drawer} onClick={(e) => e.stopPropagation()}>
            <header className={styles.drawerHeader}>
              <div>
                <p className={styles.eyebrow}>{selected.number}</p>
                <h2>{selected.material?.name}</h2>
              </div>
              <Button variant="ghost" onClick={() => setSelected(null)}>
                Close
              </Button>
            </header>
            <div className={styles.drawerBody}>
              <p>
                <strong>Supplier:</strong> {selected.supplier?.name}
              </p>
              <p>
                <strong>Qty:</strong> {selected.quantity} {selected.unit}
              </p>
              <p>
                <strong>Vehicle:</strong> {selected.vehicle_no ?? "—"}
              </p>
              <p>
                <strong>Unloaded at:</strong> {selected.unload_location?.name ?? "—"}
              </p>
              <p>
                <strong>GPS:</strong>{" "}
                {selected.gps_inside_boundary == null
                  ? "—"
                  : selected.gps_inside_boundary
                    ? "Inside site boundary"
                    : "Outside boundary (flagged)"}
              </p>
              <div className={styles.proofs}>
                <strong style={{ color: "var(--text)" }}>Proof photos</strong>
                <ImageGallery
                  images={(selected.attachments ?? [])
                    .filter((a) => Boolean(a.url))
                    .map((a) => ({
                      id: a.id,
                      url: a.url as string,
                      kind: a.type,
                    }))}
                  emptyLabel="No proof photos attached yet."
                />
              </div>
            </div>
          </aside>
        </div>
      ) : null}
    </div>
  );
}
