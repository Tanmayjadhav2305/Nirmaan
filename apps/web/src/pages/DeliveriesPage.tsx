import { useCallback, useEffect, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { apiRequest } from "../api/client";
import {
  fetchDeliveries,
  fetchDelivery,
  type DeliveryBillingStatus,
  type DeliveryFilters,
  type DeliveryRow,
  type DeliverySummary,
} from "../api/deliveries";
import { EMPTY_META, type PageMeta } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { HistoryTimeline } from "../components/HistoryTimeline";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { ImageGallery } from "../components/ui/ImageGallery";
import { FilterDate, FilterSelect, ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { SkeletonRows } from "../components/ui/Skeleton";
import { useToast } from "../components/ui/Toast";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";
import s from "./SupplierBilling.module.css";
import { BillingChip, fmtDateTime, money, qty } from "./billingUi";
import { toUserMessage } from "../api/errors";


type MasterOption = { id: number; name: string };

const BILLING_TABS: Array<{ key: DeliveryBillingStatus | ""; label: string }> = [
  { key: "", label: "All" },
  { key: "not_billed", label: "Not billed" },
  { key: "billed", label: "Billed" },
];

const EMPTY_FILTERS = { supplierId: "", materialId: "", from: "", to: "", q: "" };

export function DeliveriesPage() {
  const { token, projectId } = useAuth();
  const toast = useToast();
  const [summaries, setSummaries] = useState<DeliverySummary[]>([]);
  const [rows, setRows] = useState<DeliveryRow[]>([]);
  const [meta, setMeta] = useState<PageMeta>(EMPTY_META);
  const [searchParams] = useSearchParams();
  const [billing, setBilling] = useState<DeliveryBillingStatus | "">(() => {
    const initial = searchParams.get("billing") ?? "";
    return BILLING_TABS.some((t) => t.key === initial) ? (initial as DeliveryBillingStatus | "") : "";
  });
  const [applied, setApplied] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [suppliers, setSuppliers] = useState<MasterOption[]>([]);
  const [materials, setMaterials] = useState<MasterOption[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [selected, setSelected] = useState<DeliveryRow | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    setError(null);
    try {
      const filters: DeliveryFilters = { ...applied, billing, page };
      const res = await fetchDeliveries(token, filters);
      setSummaries(res.summaries);
      setRows(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load deliveries"));
    } finally {
      setLoading(false);
    }
  }, [token, applied, billing, page]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  useEffect(() => {
    if (!token) return;
    apiRequest<{ suppliers: MasterOption[]; materials: MasterOption[] }>("/materials/masters", {
      token,
    })
      .then((res) => {
        setSuppliers(res.suppliers);
        setMaterials(res.materials);
      })
      .catch(() => undefined);
  }, [token, projectId]);

  useEffect(() => {
    setSelected(null);
    setPage(1);
  }, [projectId]);

  function patchFilters(next: Partial<typeof EMPTY_FILTERS>) {
    setApplied((prev) => ({ ...prev, ...next }));
    setPage(1);
  }

  function clearFilters() {
    setApplied(EMPTY_FILTERS);
    setPage(1);
  }

  const hasFilters = Object.values(applied).some(Boolean);

  async function openDetail(row: DeliveryRow) {
    if (!token) return;
    try {
      const res = await fetchDelivery(token, row.id);
      setSelected(res.data);
    } catch (err) {
      const message = toUserMessage(err, "Failed to open delivery");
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
            Material received on site, logged by supervisors with challan proof. A delivery
            becomes billed when the supplier bill it is on is approved.
          </p>
        </div>
      </header>

      {summaries.length ? (
        <section className={styles.summaries}>
          {summaries.map((sum) => {
            const pct = sum.planned > 0 ? Math.min(100, (sum.received / sum.planned) * 100) : 0;
            const hasRate = sum.rate != null && sum.rate > 0;
            return (
              <article key={sum.material_id} className={styles.summaryCard}>
                <div className={styles.summaryTop}>
                  <strong>{sum.material}</strong>
                  <span>
                    {qty(sum.received)} received of {qty(sum.planned)} {sum.unit} planned
                  </span>
                  {hasRate ? (
                    <span className={styles.summaryMoney}>
                      {money(sum.received_amount ?? 0)} received
                      {sum.remaining_amount != null ? (
                        <> · {money(sum.remaining_amount)} est. remaining</>
                      ) : null}
                    </span>
                  ) : (
                    <span className={styles.summaryMoneyMuted}>Set an agreed rate to see cost</span>
                  )}
                </div>
                <div className={styles.bar}>
                  <div className={styles.barFill} style={{ width: `${pct}%` }} />
                </div>
              </article>
            );
          })}
        </section>
      ) : null}

      <div className={billStyles.tabs} role="tablist">
        {BILLING_TABS.map((tab) => (
          <button
            key={tab.key || "all"}
            type="button"
            role="tab"
            aria-selected={billing === tab.key}
            className={`${billStyles.tab} ${billing === tab.key ? billStyles.tabActive : ""}`}
            onClick={() => {
              setBilling(tab.key);
              setPage(1);
            }}
          >
            {tab.label}
          </button>
        ))}
      </div>

      <ListToolbar canClear={hasFilters} onClear={clearFilters}>
        <SearchInput
          value={applied.q}
          onChange={(q) => patchFilters({ q })}
          placeholder="Search number, vehicle, challan"
        />
        <FilterSelect
          label="Supplier"
          allLabel="All suppliers"
          value={applied.supplierId}
          onChange={(supplierId) => patchFilters({ supplierId })}
          options={suppliers.map((sup) => ({ value: String(sup.id), label: sup.name }))}
        />
        <FilterSelect
          label="Material"
          allLabel="All materials"
          value={applied.materialId}
          onChange={(materialId) => patchFilters({ materialId })}
          options={materials.map((m) => ({ value: String(m.id), label: m.name }))}
        />
        <FilterDate label="From" value={applied.from} max={applied.to} onChange={(from) => patchFilters({ from })} />
        <FilterDate label="To" value={applied.to} min={applied.from} onChange={(to) => patchFilters({ to })} />
      </ListToolbar>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      {loading && !rows.length ? (
        <SkeletonRows rows={6} cols={6} />
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>No.</th>
                <th>Received</th>
                <th>Supplier</th>
                <th>Material</th>
                <th className={s.num}>Qty</th>
                <th>Vehicle</th>
                <th>Challan</th>
                <th>Photos</th>
                <th>Billing</th>
              </tr>
            </thead>
            <tbody>
              {rows.length === 0 ? (
                <tr>
                  <td colSpan={9} className={styles.emptyCell}>
                    {hasFilters || billing
                      ? "No deliveries match these filters."
                      : "No deliveries yet. Site supervisors log them from the mobile app."}
                  </td>
                </tr>
              ) : (
                rows.map((row) => (
                  <tr key={row.id} onClick={() => void openDetail(row)}>
                    <td className={styles.mono}>{row.number}</td>
                    <td>{fmtDateTime(row.received_at)}</td>
                    <td>{row.supplier?.name}</td>
                    <td>{row.material?.name}</td>
                    <td className={s.num}>
                      {qty(row.quantity)} {row.unit}
                    </td>
                    <td>{row.vehicle_no ?? "—"}</td>
                    <td>{row.challan_no ?? "—"}</td>
                    <td>{row.proof_count ?? 0}</td>
                    <td>
                      <BillingChip status={row.status} />
                      {row.bill && row.status !== "billed" ? (
                        <span className={s.subtle}> · on {row.bill.bill_no}</span>
                      ) : null}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      )}

      <Pager meta={meta} noun="deliveries" loading={loading} onPage={setPage} />

      {selected ? (
        <div className={styles.drawerBackdrop} onClick={() => setSelected(null)}>
          <aside className={styles.drawer} onClick={(e) => e.stopPropagation()}>
            <header className={styles.drawerHeader}>
              <div>
                <p className={styles.eyebrow}>{selected.number}</p>
                <h2>{selected.material?.name}</h2>
                <div style={{ marginTop: 8 }}>
                  <BillingChip status={selected.status} />
                </div>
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
                <strong>Quantity:</strong> {qty(selected.quantity)} {selected.unit}
              </p>
              <p>
                <strong>Received:</strong> {fmtDateTime(selected.received_at)}
              </p>
              <p>
                <strong>Logged by:</strong> {selected.logger?.name ?? "—"}
              </p>
              <p>
                <strong>Vehicle:</strong> {selected.vehicle_no ?? "—"}
              </p>
              <p>
                <strong>Challan no.:</strong> {selected.challan_no ?? "—"}
              </p>
              {selected.unload_location ? (
                <p>
                  <strong>Unloaded at:</strong> {selected.unload_location.name}
                </p>
              ) : null}
              {selected.remarks ? (
                <p>
                  <strong>Remarks:</strong> {selected.remarks}
                </p>
              ) : null}
              <p>
                <strong>Supplier bill:</strong>{" "}
                {selected.bill
                  ? `${selected.bill.bill_no} (${selected.bill.status.replaceAll("_", " ")})`
                  : "Not on any bill yet"}
              </p>
              {selected.gps_inside_boundary === false ? (
                <p>
                  <strong>GPS:</strong> Logged outside the site boundary
                </p>
              ) : null}
              <div className={styles.proofs}>
                <strong style={{ color: "var(--text)" }}>Photos</strong>
                <ImageGallery
                  images={(selected.attachments ?? [])
                    .filter((a) => Boolean(a.url))
                    .map((a) => ({
                      id: a.id,
                      url: a.url as string,
                      kind: a.type === "challan" ? "challan" : "material",
                    }))}
                  emptyLabel="No photos attached."
                />
              </div>
              <div className={styles.proofs}>
                <strong style={{ color: "var(--text)" }}>Change log</strong>
                <HistoryTimeline module="delivery" id={selected.id} />
              </div>
            </div>
          </aside>
        </div>
      ) : null}
    </div>
  );
}
