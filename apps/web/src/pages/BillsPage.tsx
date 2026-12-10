import { useCallback, useEffect, useMemo, useState } from "react";
import { useSearchParams } from "react-router-dom";
import {
  approveBill,
  fetchAgreedRates,
  fetchBill,
  fetchBillableDeliveries,
  fetchBillableSuppliers,
  fetchBills,
  MAX_BILL_DOCUMENTS,
  saveBill,
  sendBackBill,
  cancelBill,
  type AgreedRateRow,
  type BillDetail,
  type BillEvent,
  type BillRow,
  type BillStatus,
  type BillableSupplier,
} from "../api/bills";
import { apiRequest } from "../api/client";
import type { DeliveryRow } from "../api/deliveries";
import { EMPTY_META, type PageMeta } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { HistoryTimeline } from "../components/HistoryTimeline";
import { Button } from "../components/ui/Button";
import { EmptyState } from "../components/ui/EmptyState";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { ImageGallery } from "../components/ui/ImageGallery";
import { PhotoPicker } from "../components/ui/PhotoPicker";
import { FilterDate, FilterSelect, ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { SkeletonRows } from "../components/ui/Skeleton";
import { useToast } from "../components/ui/Toast";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";
import s from "./SupplierBilling.module.css";
import { toUserMessage } from "../api/errors";

import {
  BillStatusChip,
  Lightbox,
  challanUrl,
  fmtDate,
  fmtDateTime,
  money,
  qty,
  todayIso,
} from "./billingUi";

type TabKey = "" | BillStatus;

const EMPTY_BILL_FILTERS = { q: "", supplier_id: "", from: "", to: "" };

const TABS: Array<{ key: TabKey; label: string }> = [
  { key: "", label: "All" },
  { key: "pending", label: "Pending" },
  { key: "approved", label: "Approved" },
  { key: "sent_back", label: "Sent back" },
  { key: "cancelled", label: "Cancelled" },
];

const EMPTY_COPY: Record<TabKey, string> = {
  "": "No supplier bills yet. Create one from deliveries the site has logged.",
  pending: "No bills waiting for approval.",
  approved: "No approved bills yet.",
  sent_back: "No bills are sent back.",
  cancelled: "No cancelled bills.",
};

export function BillsPage() {
  const { token, projectId } = useAuth();
  const toast = useToast();
  const [searchParams] = useSearchParams();
  const [status, setStatus] = useState<TabKey>(() => {
    const initial = searchParams.get("status") ?? "";
    return TABS.some((t) => t.key === initial) ? (initial as TabKey) : "";
  });
  const [filters, setFilters] = useState(EMPTY_BILL_FILTERS);
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<BillRow[]>([]);
  const [meta, setMeta] = useState<PageMeta>(EMPTY_META);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [suppliers, setSuppliers] = useState<Array<{ id: number; name: string }>>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [detail, setDetail] = useState<BillDetail | null>(null);
  const [wizard, setWizard] = useState<{ editing: BillDetail | null } | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      const res = await fetchBills(token, { ...filters, status: status || undefined, page });
      setRows(res.data);
      setMeta(res.meta);
      setCounts(res.counts);
      setError(null);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load bills"));
    } finally {
      setLoading(false);
    }
  }, [token, status, filters, page]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  useEffect(() => {
    setDetail(null);
    setWizard(null);
    setPage(1);
  }, [projectId]);

  useEffect(() => {
    if (!token) return;
    apiRequest<{ suppliers: Array<{ id: number; name: string }> }>("/materials/masters", { token })
      .then((res) => setSuppliers(res.suppliers))
      .catch(() => undefined);
  }, [token, projectId]);

  function patchFilters(next: Partial<typeof EMPTY_BILL_FILTERS>) {
    setFilters((prev) => ({ ...prev, ...next }));
    setPage(1);
  }

  const hasFilters = Object.values(filters).some(Boolean);

  async function openBill(id: number) {
    if (!token) return;
    try {
      setDetail(await fetchBill(token, id));
    } catch (err) {
      const message = toUserMessage(err, "Could not open bill");
      toast.error(message);
    }
  }

  function showStatus(next: BillStatus) {
    if (status === next || status === "") void load();
    else {
      setStatus(next);
      setPage(1);
    }
  }

  function onSaved(next: BillDetail) {
    setWizard(null);
    setDetail(next);
    toast.success(next.message ?? "Bill saved. Verify it and approve.");
    showStatus(next.data.status);
  }

  async function onApprove() {
    if (!token || !detail) return;
    try {
      const res = await approveBill(token, detail.data.id);
      setDetail(res);
      toast.success(res.message ?? "Bill approved");
      showStatus("approved");
    } catch (err) {
      const message = toUserMessage(err, "Approve failed");
      toast.error(message);
      void openBill(detail.data.id);
    }
  }

  async function onSendBack(reason: string) {
    if (!token || !detail) return;
    try {
      const res = await sendBackBill(token, detail.data.id, reason);
      setDetail(res);
      toast.info(res.message ?? "Bill sent back");
      showStatus("sent_back");
    } catch (err) {
      toast.error(toUserMessage(err, "Send back failed"));
    }
  }

  async function onCancel(reason: string) {
    if (!token || !detail) return;
    try {
      const res = await cancelBill(token, detail.data.id, reason);
      setDetail(res);
      toast.info(res.message ?? "Bill cancelled");
      showStatus("cancelled");
    } catch (err) {
      toast.error(toUserMessage(err, "Cancel failed"));
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Materials</p>
          <h1 className={styles.title}>Approve Bills</h1>
        </div>
        <div className={s.headerActions}>
          <Button onClick={() => setWizard({ editing: null })}>Create supplier bill</Button>
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <div className={billStyles.tabs} role="tablist">
        {TABS.map((tab) => (
          <button
            key={tab.key || "all"}
            type="button"
            role="tab"
            aria-selected={status === tab.key}
            className={`${billStyles.tab} ${status === tab.key ? billStyles.tabActive : ""}`}
            onClick={() => {
              setStatus(tab.key);
              setPage(1);
            }}
          >
            {tab.label} ({counts[tab.key || "all"] ?? 0})
          </button>
        ))}
      </div>

      <ListToolbar canClear={hasFilters} onClear={() => patchFilters(EMPTY_BILL_FILTERS)}>
        <SearchInput
          value={filters.q}
          onChange={(q) => patchFilters({ q })}
          placeholder="Search bill no. or supplier"
        />
        <FilterSelect
          label="Supplier"
          allLabel="All suppliers"
          value={filters.supplier_id}
          onChange={(supplier_id) => patchFilters({ supplier_id })}
          options={suppliers.map((sup) => ({ value: String(sup.id), label: sup.name }))}
        />
        <FilterDate
          label="Bill date from"
          value={filters.from}
          max={filters.to}
          onChange={(from) => patchFilters({ from })}
        />
        <FilterDate label="To" value={filters.to} min={filters.from} onChange={(to) => patchFilters({ to })} />
      </ListToolbar>

      {loading && !rows.length ? (
        <SkeletonRows rows={5} cols={6} />
      ) : rows.length === 0 ? (
        <EmptyState
          title={hasFilters ? "No bills match these filters." : EMPTY_COPY[status]}
          action={
            !hasFilters && (status === "" || status === "pending") ? (
              <Button onClick={() => setWizard({ editing: null })}>Create supplier bill</Button>
            ) : undefined
          }
        />
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Bill no.</th>
                <th>Supplier</th>
                <th>Bill date</th>
                <th>Deliveries</th>
                <th className={s.num}>Amount</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id} onClick={() => void openBill(row.id)}>
                  <td className={styles.mono}>{row.bill_no}</td>
                  <td>{row.supplier?.name}</td>
                  <td>{fmtDate(row.bill_date)}</td>
                  <td>
                    {row.deliveries_count}
                    {row.deliveries_count > 0 && row.deliveries_from ? (
                      <span className={s.subtle}>
                        {" "}
                        · {fmtDate(row.deliveries_from)}
                        {row.deliveries_to && row.deliveries_to !== row.deliveries_from
                          ? ` – ${fmtDate(row.deliveries_to)}`
                          : ""}
                      </span>
                    ) : null}
                  </td>
                  <td className={s.num}>{money(row.billed_amount)}</td>
                  <td>
                    <BillStatusChip status={row.status} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <Pager meta={meta} noun="bills" loading={loading} onPage={setPage} />

      {detail ? (
        <BillDrawer
          key={`${detail.data.id}-${detail.data.status}`}
          detail={detail}
          onClose={() => setDetail(null)}
          onEdit={() => setWizard({ editing: detail })}
          onApprove={onApprove}
          onSendBack={onSendBack}
          onCancel={onCancel}
        />
      ) : null}

      {wizard && token ? (
        <BillWizard
          token={token}
          editing={wizard.editing}
          onClose={() => setWizard(null)}
          onSaved={onSaved}
        />
      ) : null}
    </div>
  );
}

/* ———————————————————————— Create / edit wizard ———————————————————————— */

type Group = {
  key: string;
  material_id: number;
  material: string;
  unit: string;
  delivered: number;
  count: number;
};

function groupKey(materialId: number, unit: string) {
  return `${materialId}|${unit.trim().toLowerCase()}`;
}

const STEPS = ["Supplier", "Deliveries", "Invoice details", "Verify & approve"];

function BillWizard({
  token,
  editing,
  onClose,
  onSaved,
}: {
  token: string;
  editing: BillDetail | null;
  onClose: () => void;
  onSaved: (detail: BillDetail) => void;
}) {
  const billId = editing?.data.id;
  const supplierLocked = editing?.data.status === "sent_back";

  const [step, setStep] = useState(editing ? 2 : 1);
  const [suppliers, setSuppliers] = useState<BillableSupplier[] | null>(null);
  const [supplier, setSupplier] = useState<{ id: number; name: string } | null>(
    editing?.data.supplier ?? null,
  );
  const [deliveries, setDeliveries] = useState<DeliveryRow[] | null>(null);
  const [selected, setSelected] = useState<Set<number>>(
    () => new Set(editing?.deliveries.map((d) => d.id) ?? []),
  );
  const [billNo, setBillNo] = useState(editing?.data.bill_no ?? "");
  const [billDate, setBillDate] = useState(editing?.data.bill_date ?? todayIso());
  const [gst, setGst] = useState(editing ? String(editing.data.gst_pct) : "");
  const [invoices, setInvoices] = useState<File[]>([]);
  const [removedDocs, setRemovedDocs] = useState<number[]>([]);
  const savedDocs = (editing?.data.documents ?? []).filter((d) => !removedDocs.includes(d.id));

  function addInvoices(list: FileList | null) {
    const picked = Array.from(list ?? []);
    const tooBig = picked.filter((f) => f.size > 10 * 1024 * 1024);
    const ok = picked.filter((f) => f.size <= 10 * 1024 * 1024);
    const room = MAX_BILL_DOCUMENTS - savedDocs.length - invoices.length;
    const take = ok.slice(0, Math.max(0, room));
    if (tooBig.length) {
      setError(`${tooBig.map((f) => f.name).join(", ")} is over 10 MB and was skipped.`);
    } else if (ok.length > take.length) {
      setError(`A bill can have up to ${MAX_BILL_DOCUMENTS} invoice files.`);
    } else {
      setError(null);
    }
    setInvoices((prev) => [...prev, ...take]);
  }
  const [lineInputs, setLineInputs] = useState<Record<string, { qty: string; rate: string }>>(
    () =>
      Object.fromEntries(
        (editing?.data.lines ?? []).map((l) => [
          groupKey(l.material_id, l.unit),
          { qty: String(l.qty), rate: String(l.rate_on_bill) },
        ]),
      ),
  );
  const [rates, setRates] = useState<AgreedRateRow[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [preview, setPreview] = useState<string | null>(null);

  useEffect(() => {
    if (supplierLocked) return;
    fetchBillableSuppliers(token, billId)
      .then((res) => setSuppliers(res.data))
      .catch((err) => setError(toUserMessage(err, "Could not load suppliers")));
  }, [token, billId, supplierLocked]);

  useEffect(() => {
    if (!supplier) return;
    fetchAgreedRates(token, { supplier_id: supplier.id, per_page: 100 })
      .then((res) => setRates(res.data))
      .catch(() => setRates([]));
  }, [token, supplier]);

  useEffect(() => {
    if (!supplier) return;
    setDeliveries(null);
    fetchBillableDeliveries(token, supplier.id, billId)
      .then((res) => {
        setDeliveries(res.data);
        const available = new Set(res.data.map((d) => d.id));
        setSelected((prev) => new Set([...prev].filter((id) => available.has(id))));
      })
      .catch((err) => setError(toUserMessage(err, "Could not load deliveries")));
  }, [token, supplier, billId]);

  const selectedRows = useMemo(
    () => (deliveries ?? []).filter((d) => selected.has(d.id)),
    [deliveries, selected],
  );

  const groups = useMemo(() => {
    const map = new Map<string, Group>();
    for (const d of selectedRows) {
      const materialId = d.material?.id ?? 0;
      const key = groupKey(materialId, d.unit);
      const g = map.get(key) ?? {
        key,
        material_id: materialId,
        material: d.material?.name ?? "Material",
        unit: d.unit.trim(),
        delivered: 0,
        count: 0,
      };
      g.delivered = Math.round((g.delivered + d.quantity) * 1000) / 1000;
      g.count += 1;
      map.set(key, g);
    }
    return [...map.values()];
  }, [selectedRows]);

  function agreedFor(g: Group) {
    if (!supplier) return null;
    return (
      rates
        .filter(
          (r) =>
            r.supplier.id === supplier.id &&
            r.material.id === g.material_id &&
            r.applies_from <= billDate,
        )
        .sort((a, b) => b.applies_from.localeCompare(a.applies_from))[0] ?? null
    );
  }

  const lines = groups.map((g) => {
    const input = lineInputs[g.key];
    const qtyText = input?.qty ?? String(g.delivered);
    const rateText = input?.rate ?? "";
    const invoiceQty = Number(qtyText);
    const rate = Number(rateText);
    const diff = Number.isFinite(invoiceQty)
      ? Math.round((invoiceQty - g.delivered) * 1000) / 1000
      : 0;
    return {
      ...g,
      qtyText,
      rateText,
      invoiceQty,
      rate,
      diff,
      amount: invoiceQty > 0 && rate > 0 ? Math.round(invoiceQty * rate * 100) / 100 : 0,
      agreed: agreedFor(g),
    };
  });

  const subtotal = lines.reduce((sum, l) => sum + l.amount, 0);
  const gstPct = Number(gst);
  const gstAmount = Number.isFinite(gstPct) ? Math.round(subtotal * gstPct) / 100 : 0;

  function setLine(key: string, patch: Partial<{ qty: string; rate: string }>, g: Group) {
    setLineInputs((prev) => ({
      ...prev,
      [key]: { qty: prev[key]?.qty ?? String(g.delivered), rate: prev[key]?.rate ?? "", ...patch },
    }));
  }

  function toggle(id: number) {
    setSelected((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  }

  function toggleAll() {
    if (!deliveries) return;
    setSelected((prev) =>
      prev.size === deliveries.length ? new Set() : new Set(deliveries.map((d) => d.id)),
    );
  }

  function pickSupplier(next: BillableSupplier) {
    if (supplier?.id !== next.id) {
      setSelected(new Set());
      setLineInputs({});
    }
    setSupplier({ id: next.id, name: next.name });
    setError(null);
    setStep(2);
  }

  function validateDetails(): string | null {
    if (!billNo.trim()) return "Enter the supplier's bill number.";
    if (!billDate) return "Enter the bill date.";
    if (billDate > todayIso()) return "Bill date cannot be in the future.";
    if (gst.trim() === "" || !Number.isFinite(gstPct) || gstPct < 0 || gstPct > 100)
      return "Enter GST % (0 if not applicable).";
    for (const l of lines) {
      if (!(l.invoiceQty > 0)) return `Enter invoice quantity for ${l.material}.`;
      if (!(l.rate > 0)) return `Enter the rate on the invoice for ${l.material}.`;
    }
    return null;
  }

  async function onSave() {
    if (!supplier) return;
    const problem = validateDetails();
    if (problem) {
      setError(problem);
      return;
    }
    setSaving(true);
    setError(null);
    try {
      const res = await saveBill(
        token,
        {
          supplier_id: supplier.id,
          bill_no: billNo.trim(),
          bill_date: billDate,
          gst_pct: gstPct,
          delivery_ids: selectedRows.map((d) => d.id),
          lines: lines.map((l) => ({
            material_id: l.material_id,
            unit: l.unit,
            qty: l.invoiceQty,
            rate_on_bill: l.rate,
          })),
          invoices,
          remove_document_ids: removedDocs,
        },
        billId,
      );
      onSaved(res);
    } catch (err) {
      setError(toUserMessage(err, "Could not save bill"));
    } finally {
      setSaving(false);
    }
  }

  const title = editing
    ? supplierLocked
      ? `Fix & resubmit ${editing.data.bill_no}`
      : `Edit ${editing.data.bill_no}`
    : "Create supplier bill";

  return (
    <div className={s.modalBackdrop} onClick={onClose}>
      <section
        className={s.modal}
        onClick={(e) => e.stopPropagation()}
        role="dialog"
        aria-modal="true"
        aria-label={title}
      >
        <header className={s.modalHeader}>
          <div>
            <p className={styles.eyebrow}>{supplier?.name ?? "New bill"}</p>
            <h2>{title}</h2>
            <div className={s.stepper}>
              {STEPS.map((label, i) => {
                const n = i + 1;
                const cls = n === step ? s.stepActive : n < step ? s.stepDone : "";
                return (
                  <span key={label} style={{ display: "contents" }}>
                    {i > 0 ? <span className={s.stepSep} /> : null}
                    <span className={`${s.step} ${cls}`}>
                      <span className={s.stepNum}>{n < step ? "✓" : n}</span>
                      {label}
                    </span>
                  </span>
                );
              })}
            </div>
          </div>
          <Button variant="ghost" onClick={onClose}>
            Close
          </Button>
        </header>

        <div className={s.modalBody}>
          {editing?.data.send_back_reason ? (
            <div className={s.banner}>
              <strong>Sent back:</strong> {editing.data.send_back_reason}
            </div>
          ) : null}

          {step === 1 ? (
            suppliers === null ? (
              <SkeletonRows rows={3} cols={3} />
            ) : suppliers.length === 0 ? (
              <EmptyState
                title="No unbilled deliveries"
                description="Every delivery in this project is already billed or on an open bill. New deliveries logged by site supervisors will appear here."
              />
            ) : (
              <>
                <div className={s.supplierGrid}>
                  {suppliers.map((sup) => (
                    <button
                      key={sup.id}
                      type="button"
                      className={`${s.supplierCard} ${supplier?.id === sup.id ? s.supplierCardActive : ""}`}
                      onClick={() => pickSupplier(sup)}
                    >
                      <strong>{sup.name}</strong>
                      <span className={s.supplierMeta}>
                        {sup.deliveries_count} not billed
                        {sup.oldest_at ? ` · since ${fmtDate(sup.oldest_at)}` : ""}
                      </span>
                    </button>
                  ))}
                </div>
              </>
            )
          ) : null}

          {step === 2 ? (
            deliveries === null ? (
              <SkeletonRows rows={4} cols={6} />
            ) : deliveries.length === 0 ? (
              <EmptyState
                title="No unbilled deliveries for this supplier"
                description="Pick another supplier."
              />
            ) : (
              <>
                <div className={s.summaryBar}>
                  <span>
                    <strong>{selected.size}</strong> of {deliveries.length} deliveries selected
                  </span>
                  {groups.map((g) => (
                    <span key={g.key} className={s.summaryPill}>
                      {g.material}: {qty(g.delivered)} {g.unit}
                    </span>
                  ))}
                </div>
                <div className={styles.tableWrap}>
                  <table className={styles.table}>
                    <thead>
                      <tr>
                        <th>
                          <input
                            type="checkbox"
                            className={s.checkbox}
                            aria-label="Select all"
                            checked={selected.size === deliveries.length}
                            onChange={toggleAll}
                          />
                        </th>
                        <th>No.</th>
                        <th>Received</th>
                        <th>Material</th>
                        <th className={s.num}>Qty</th>
                        <th>Vehicle</th>
                        <th>Challan</th>
                        <th>Photo</th>
                      </tr>
                    </thead>
                    <tbody>
                      {deliveries.map((d) => {
                        const photo = challanUrl(d);
                        return (
                          <tr
                            key={d.id}
                            className={selected.has(d.id) ? s.rowSelected : ""}
                            onClick={() => toggle(d.id)}
                          >
                            <td>
                              <input
                                type="checkbox"
                                className={s.checkbox}
                                checked={selected.has(d.id)}
                                onChange={() => toggle(d.id)}
                                onClick={(e) => e.stopPropagation()}
                                aria-label={`Select ${d.number}`}
                              />
                            </td>
                            <td className={styles.mono}>{d.number}</td>
                            <td>{fmtDateTime(d.received_at)}</td>
                            <td>{d.material?.name}</td>
                            <td className={s.num}>
                              {qty(d.quantity)} {d.unit}
                            </td>
                            <td>{d.vehicle_no ?? "—"}</td>
                            <td>{d.challan_no ?? "—"}</td>
                            <td>
                              {photo ? (
                                <button
                                  type="button"
                                  className={s.thumbBtn}
                                  onClick={(e) => {
                                    e.stopPropagation();
                                    setPreview(photo);
                                  }}
                                  title="View challan"
                                >
                                  <img src={photo} alt={`Challan ${d.number}`} loading="lazy" />
                                </button>
                              ) : (
                                <span className={s.noPhoto}>No challan photo</span>
                              )}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </>
            )
          ) : null}

          {step === 3 ? (
            <>
              <div className={s.formGrid}>
                <label className={s.filterField}>
                  <span>Bill no.</span>
                  <input
                    className={s.input}
                    value={billNo}
                    onChange={(e) => setBillNo(e.target.value)}
                    disabled={supplierLocked}
                    placeholder="As printed on the invoice"
                    maxLength={64}
                  />
                </label>
                <label className={s.filterField}>
                  <span>Bill date</span>
                  <input
                    className={s.input}
                    type="date"
                    value={billDate}
                    max={todayIso()}
                    onChange={(e) => setBillDate(e.target.value)}
                  />
                </label>
                <label className={s.filterField}>
                  <span>GST %</span>
                  <input
                    className={s.input}
                    type="number"
                    min={0}
                    max={100}
                    step="0.01"
                    value={gst}
                    onChange={(e) => setGst(e.target.value)}
                    placeholder="0 if none"
                  />
                </label>
                <div className={s.invoiceFiles}>
                  <PhotoPicker
                    label="Invoice (every page or photo, or a PDF)"
                    noun="invoice pages"
                    accept="image/*,application/pdf"
                    hint={`JPG, PNG, WEBP or PDF · up to 10 MB each · max ${MAX_BILL_DOCUMENTS}`}
                    files={invoices}
                    saved={savedDocs.map((d) => ({ id: d.id, url: d.url, name: d.name, isPdf: d.is_pdf }))}
                    onAdd={addInvoices}
                    onRemove={(i) => setInvoices((prev) => prev.filter((_, j) => j !== i))}
                    onRemoveSaved={(id) => setRemovedDocs((prev) => [...prev, id])}
                  />
                </div>
              </div>

              <div className={styles.tableWrap}>
                <table className={styles.table}>
                  <thead>
                    <tr>
                      <th>Material</th>
                      <th className={s.num}>Delivered</th>
                      <th>Invoice qty</th>
                      <th>Rate on invoice</th>
                      <th>Agreed rate</th>
                      <th className={s.num}>Amount</th>
                    </tr>
                  </thead>
                  <tbody>
                    {lines.map((l) => {
                      const rateHigh =
                        l.agreed &&
                        l.agreed.unit.trim().toLowerCase() === l.unit.toLowerCase() &&
                        l.rate > l.agreed.rate * (1 + l.agreed.allowed_variance_pct / 100);
                      return (
                        <tr key={l.key} style={{ cursor: "default" }}>
                          <td>
                            {l.material}
                            <div className={s.subtle}>
                              {l.count} {l.count === 1 ? "delivery" : "deliveries"}
                            </div>
                          </td>
                          <td className={s.num}>
                            {qty(l.delivered)} {l.unit}
                          </td>
                          <td>
                            <input
                              className={`${s.lineInput} ${l.diff !== 0 ? s.lineInputBad : ""}`}
                              type="number"
                              min={0}
                              step="0.001"
                              value={l.qtyText}
                              onChange={(e) => setLine(l.key, { qty: e.target.value }, l)}
                              aria-label={`Invoice quantity for ${l.material}`}
                            />
                            <div className={l.diff === 0 ? s.cellOk : s.cellBad}>
                              {l.diff === 0
                                ? "Matches delivered"
                                : l.diff > 0
                                  ? `${qty(l.diff)} more than delivered`
                                  : `${qty(-l.diff)} less than delivered`}
                            </div>
                          </td>
                          <td>
                            <input
                              className={s.lineInput}
                              type="number"
                              min={0}
                              step="0.01"
                              value={l.rateText}
                              onChange={(e) => setLine(l.key, { rate: e.target.value }, l)}
                              placeholder={`₹ per ${l.unit}`}
                              aria-label={`Rate for ${l.material}`}
                            />
                          </td>
                          <td>
                            {l.agreed ? (
                              <span className={rateHigh ? s.cellWarn : undefined}>
                                {money(l.agreed.rate)} / {l.agreed.unit}
                                {rateHigh ? " · invoice higher" : ""}
                              </span>
                            ) : (
                              <span className={s.subtle}>Not set</span>
                            )}
                          </td>
                          <td className={s.num}>{l.amount ? money(l.amount) : "—"}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              <div className={s.totals}>
                <span>
                  Subtotal<strong>{money(subtotal)}</strong>
                </span>
                <span>
                  GST<strong>{money(gstAmount)}</strong>
                </span>
                <span>
                  Total<strong>{money(subtotal + gstAmount)}</strong>
                </span>
              </div>
            </>
          ) : null}

          {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}
        </div>

        <footer className={s.modalFooter}>
          <span className={s.subtle}>
            {step === 2 && selected.size > 0
              ? `${selected.size} selected · ${groups.length} material line${groups.length === 1 ? "" : "s"}`
              : step === 3
                ? "Saved bills stay pending until approved. Deliveries are marked billed only on approval."
                : ""}
          </span>
          <div className={s.footerButtons}>
            {step > 1 && !(step === 2 && supplierLocked) ? (
              <Button variant="secondary" onClick={() => setStep(step - 1)} disabled={saving}>
                Back
              </Button>
            ) : null}
            {step === 2 ? (
              <Button
                onClick={() => {
                  setError(null);
                  setStep(3);
                }}
                disabled={selected.size === 0}
              >
                Next: invoice details
              </Button>
            ) : null}
            {step === 3 ? (
              <Button onClick={() => void onSave()} loading={saving}>
                {editing ? (supplierLocked ? "Save & resubmit" : "Save changes") : "Save & verify"}
              </Button>
            ) : null}
          </div>
        </footer>
      </section>
      {preview ? <Lightbox url={preview} onClose={() => setPreview(null)} /> : null}
    </div>
  );
}

/* ———————————————————————— Bill detail drawer ———————————————————————— */

const EVENT_LABEL: Record<BillEvent["action"], string> = {
  created: "Bill created",
  updated: "Bill edited",
  resubmitted: "Corrected & resubmitted",
  sent_back: "Sent back",
  approved: "Approved",
  cancelled: "Cancelled",
};

const EVENT_DOT: Record<BillEvent["action"], string> = {
  created: s.dotCreated,
  updated: s.dotEdited,
  resubmitted: s.dotEdited,
  sent_back: s.dotSentBack,
  approved: s.dotApproved,
  cancelled: s.dotSentBack,
};

function BillDrawer({
  detail,
  onClose,
  onEdit,
  onApprove,
  onSendBack,
  onCancel,
}: {
  detail: BillDetail;
  onClose: () => void;
  onEdit: () => void;
  onApprove: () => Promise<void>;
  onSendBack: (reason: string) => Promise<void>;
  onCancel: (reason: string) => Promise<void>;
}) {
  const bill = detail.data;
  const v = detail.verification;
  const [confirmApprove, setConfirmApprove] = useState(false);
  const [mode, setMode] = useState<null | "sendBack" | "cancel">(null);
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);

  const photos = detail.deliveries.flatMap((d) =>
    (d.attachments ?? [])
      .filter((a) => Boolean(a.url))
      .map((a) => ({
        id: `${d.id}-${a.id}`,
        url: a.url as string,
        kind: `${d.number} ${a.type === "challan" ? "challan" : "material"}`,
      })),
  );

  async function run(action: () => Promise<void>) {
    setBusy(true);
    try {
      await action();
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className={styles.drawerBackdrop} onClick={onClose}>
      <aside className={`${styles.drawer} ${s.drawerWide}`} onClick={(e) => e.stopPropagation()}>
        <header className={styles.drawerHeader} style={{ marginBottom: 0 }}>
          <div>
            <p className={styles.eyebrow}>{bill.bill_no}</p>
            <div className={s.drawerTitleRow}>
              <h2>{bill.supplier?.name}</h2>
              <BillStatusChip status={bill.status} />
            </div>
            <p className={styles.lede} style={{ marginTop: 4 }}>
              Bill date {fmtDate(bill.bill_date)} · {bill.deliveries_count}{" "}
              {bill.deliveries_count === 1 ? "delivery" : "deliveries"} · {money(bill.billed_amount)}
            </p>
          </div>
          <Button variant="ghost" onClick={onClose}>
            Close
          </Button>
        </header>

        {bill.status === "sent_back" && bill.send_back_reason ? (
          <div className={s.banner}>
            <strong>Sent back:</strong> {bill.send_back_reason}. Deliveries stay not billed until
            this bill is corrected and approved.
          </div>
        ) : null}

        <section className={s.section}>
          <h3 className={s.sectionTitle}>Verification</h3>
          <div className={s.miniTableWrap}>
            <table className={s.miniTable}>
              <thead>
                <tr>
                  <th>Material</th>
                  <th className={s.num}>Delivered</th>
                  <th className={s.num}>Invoice</th>
                  <th className={s.num}>Difference</th>
                  <th className={s.num}>Rate</th>
                  <th className={s.num}>Agreed</th>
                </tr>
              </thead>
              <tbody>
                {v.lines.map((l) => (
                  <tr key={`${l.material_id}-${l.unit}`}>
                    <td>{l.material}</td>
                    <td className={s.num}>
                      {qty(l.delivered_qty)} {l.unit}
                    </td>
                    <td className={s.num}>
                      {qty(l.invoice_qty)} {l.unit}
                    </td>
                    <td className={`${s.num} ${l.qty_ok ? s.cellOk : s.cellBad}`}>
                      {l.qty_ok ? "OK" : `${l.qty_diff > 0 ? "+" : ""}${qty(l.qty_diff)}`}
                    </td>
                    <td
                      className={`${s.num} ${l.rate_ok === false ? s.cellWarn : ""}`}
                    >
                      {money(l.rate_on_bill)}
                    </td>
                    <td className={s.num}>
                      {l.agreed_rate != null ? `${money(l.agreed_rate)} / ${l.agreed_unit}` : "—"}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {v.blocking.length && (bill.status === "pending" || bill.status === "sent_back") ? (
            <div className={`${s.issues} ${s.issuesBlock}`}>
              <p>{bill.status === "sent_back" ? "Fix when resubmitting" : "Fix before approval"}</p>
              <ul>
                {v.blocking.map((msg) => (
                  <li key={msg}>{msg}</li>
                ))}
              </ul>
            </div>
          ) : bill.status === "pending" ? (
            <div className={`${s.issues} ${s.issuesClear}`}>
              Quantities match the deliveries and the invoice is attached. Ready to approve.
            </div>
          ) : null}

          {v.warnings.length ? (
            <div className={`${s.issues} ${s.issuesWarn}`}>
              <p>Check before approving</p>
              <ul>
                {v.warnings.map((msg) => (
                  <li key={msg}>{msg}</li>
                ))}
              </ul>
            </div>
          ) : null}

          <div className={s.kv}>
            <div>
              Subtotal<strong>{money(v.totals.subtotal)}</strong>
            </div>
            <div>
              GST ({v.totals.gst_pct}%)<strong>{money(v.totals.gst_amount)}</strong>
            </div>
            <div>
              Bill total<strong>{money(v.totals.total)}</strong>
            </div>
          </div>
        </section>

        <section className={s.section}>
          <h3 className={s.sectionTitle}>Invoice</h3>
          {bill.documents.length ? (
            <>
              {bill.documents.some((d) => !d.is_pdf) ? (
                <ImageGallery
                  images={bill.documents
                    .filter((d) => !d.is_pdf)
                    .map((d, i, all) => ({
                      id: `invoice-${d.id}`,
                      url: d.url,
                      kind: all.length > 1 ? `page ${i + 1}` : "invoice",
                    }))}
                />
              ) : null}
              {bill.documents
                .filter((d) => d.is_pdf)
                .map((d) => (
                  <a key={d.id} className={s.docLink} href={d.url} target="_blank" rel="noreferrer">
                    Open invoice PDF{d.name ? ` · ${d.name}` : ""}
                  </a>
                ))}
            </>
          ) : (
            <p className={s.missing}>No invoice uploaded.</p>
          )}
        </section>

        <section className={s.section}>
          <h3 className={s.sectionTitle}>Deliveries on this bill</h3>
          {detail.deliveries.length ? (
            <div className={s.miniTableWrap}>
              <table className={s.miniTable}>
                <thead>
                  <tr>
                    <th>No.</th>
                    <th>Received</th>
                    <th>Material</th>
                    <th className={s.num}>Qty</th>
                    <th>Vehicle</th>
                    <th>Challan</th>
                  </tr>
                </thead>
                <tbody>
                  {detail.deliveries.map((d) => (
                    <tr key={d.id}>
                      <td className={styles.mono}>{d.number}</td>
                      <td>{fmtDateTime(d.received_at)}</td>
                      <td>{d.material?.name}</td>
                      <td className={s.num}>
                        {qty(d.quantity)} {d.unit}
                      </td>
                      <td>{d.vehicle_no ?? "—"}</td>
                      <td>{d.challan_no ?? "—"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : (
            <p className={s.missing}>No deliveries linked. Edit the bill to select deliveries.</p>
          )}
          <ImageGallery images={photos} emptyLabel="No challan or material photos." />
        </section>

        <section className={s.section}>
          <h3 className={s.sectionTitle}>Workflow</h3>
          <ul className={s.timeline}>
            {detail.events.map((ev) => (
              <li key={ev.id}>
                <span className={`${s.dot} ${EVENT_DOT[ev.action] ?? ""}`} />
                <div>
                  <strong>{EVENT_LABEL[ev.action] ?? ev.action}</strong>
                  <div className={s.timelineMeta}>
                    {ev.user ?? "System"} · {fmtDateTime(ev.at)}
                  </div>
                  {ev.note ? <div className={s.timelineNote}>“{ev.note}”</div> : null}
                </div>
              </li>
            ))}
          </ul>
        </section>

        <section className={s.section}>
          <h3 className={s.sectionTitle}>Change log</h3>
          <HistoryTimeline module="supplier_bill" id={bill.id} refreshKey={detail.events.length} />
        </section>

        {bill.status === "approved" || bill.status === "cancelled" ? (
          <div className={s.stickyActions}>
            <span className={s.actionHint}>
              {bill.status === "approved"
                ? `Approved by ${bill.approved_by ?? "—"} on ${fmtDateTime(bill.approved_at)}. Approved bills are read-only.`
                : "Cancelled. Its deliveries were released and can be billed again. The bill number stays reserved for this supplier."}
            </span>
          </div>
        ) : (
          <div className={s.stickyActions}>
            {mode !== null ? (
              <>
                <textarea
                  className={s.textarea}
                  placeholder={
                    mode === "sendBack"
                      ? "Reason for sending back (shown in history)"
                      : "Reason for cancelling (kept in history)"
                  }
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
                  autoFocus
                  maxLength={500}
                />
                <Button
                  variant="danger"
                  loading={busy}
                  disabled={reason.trim().length < 3}
                  onClick={() =>
                    void run(() =>
                      mode === "sendBack" ? onSendBack(reason.trim()) : onCancel(reason.trim()),
                    )
                  }
                >
                  {mode === "sendBack" ? "Confirm send back" : "Confirm cancel"}
                </Button>
                <Button
                  variant="ghost"
                  onClick={() => {
                    setMode(null);
                    setReason("");
                  }}
                  disabled={busy}
                >
                  Back
                </Button>
              </>
            ) : bill.status === "pending" ? (
              <>
                {confirmApprove ? (
                  <>
                    <Button loading={busy} onClick={() => void run(onApprove)}>
                      Confirm approve {money(bill.billed_amount)}
                    </Button>
                    <Button variant="ghost" onClick={() => setConfirmApprove(false)} disabled={busy}>
                      Cancel
                    </Button>
                  </>
                ) : (
                  <>
                    <Button disabled={!v.can_approve} onClick={() => setConfirmApprove(true)}>
                      Approve bill
                    </Button>
                    <Button variant="danger" onClick={() => setMode("sendBack")}>
                      Send back
                    </Button>
                    <Button variant="secondary" onClick={onEdit}>
                      Edit bill
                    </Button>
                    <Button variant="ghost" onClick={() => setMode("cancel")}>
                      Cancel bill
                    </Button>
                  </>
                )}
                <span className={s.actionHint}>
                  {v.can_approve
                    ? `Approving marks ${detail.deliveries.length} ${detail.deliveries.length === 1 ? "delivery" : "deliveries"} as billed.`
                    : "Approve is disabled until the issues above are fixed."}
                </span>
              </>
            ) : (
              <>
                <Button onClick={onEdit}>Edit & resubmit</Button>
                <Button variant="ghost" onClick={() => setMode("cancel")}>
                  Cancel bill
                </Button>
                <span className={s.actionHint}>
                  Correct the bill (same bill number) and resubmit it for approval, or cancel it to
                  release its deliveries.
                </span>
              </>
            )}
          </div>
        )}
      </aside>
    </div>
  );
}
