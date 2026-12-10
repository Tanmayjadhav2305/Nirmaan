import { useEffect, type MouseEvent } from "react";
import type { BillStatus } from "../api/bills";
import type { DeliveryRow } from "../api/deliveries";
import s from "./SupplierBilling.module.css";

export function todayIso() {
  const now = new Date();
  const local = new Date(now.getTime() - now.getTimezoneOffset() * 60_000);
  return local.toISOString().slice(0, 10);
}

export function money(value: number) {
  return `₹${value.toLocaleString("en-IN", { maximumFractionDigits: 2 })}`;
}

export function qty(value: number) {
  return value.toLocaleString("en-IN", { maximumFractionDigits: 3 });
}

export function fmtDate(value: string | null | undefined) {
  if (!value) return "—";
  return new Date(value).toLocaleDateString("en-IN", {
    day: "2-digit",
    month: "short",
    year: "numeric",
  });
}

export function fmtDateTime(value: string | null | undefined) {
  if (!value) return "—";
  return new Date(value).toLocaleString("en-IN", {
    day: "2-digit",
    month: "short",
    hour: "2-digit",
    minute: "2-digit",
  });
}

export function challanUrl(row: DeliveryRow) {
  return row.attachments?.find((a) => a.type === "challan" && a.url)?.url ?? null;
}

const BILL_STATUS: Record<BillStatus, { label: string; className: string }> = {
  pending: { label: "Pending", className: s.chipPending },
  approved: { label: "Approved", className: s.chipApproved },
  sent_back: { label: "Sent back", className: s.chipSentBack },
  cancelled: { label: "Cancelled", className: s.chipMuted },
};

export function BillStatusChip({ status }: { status: BillStatus }) {
  const meta = BILL_STATUS[status] ?? { label: status, className: s.chipMuted };
  return <span className={`${s.chip} ${meta.className}`}>{meta.label}</span>;
}

export function BillingChip({ status }: { status: string }) {
  return status === "billed" ? (
    <span className={`${s.chip} ${s.chipApproved}`}>Billed</span>
  ) : (
    <span className={`${s.chip} ${s.chipNotBilled}`}>Not billed</span>
  );
}

export function Lightbox({ url, onClose }: { url: string; onClose: () => void }) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        e.stopPropagation();
        onClose();
      }
    };
    window.addEventListener("keydown", onKey, true);
    return () => window.removeEventListener("keydown", onKey, true);
  }, [onClose]);

  const close = (e: MouseEvent) => {
    // Rendered inside other overlays; their backdrops must not also close.
    e.stopPropagation();
    onClose();
  };

  return (
    <div className={s.lightbox} onClick={close} role="dialog" aria-modal="true">
      <button type="button" className={s.lightboxClose} onClick={close}>
        Close
      </button>
      <img src={url} alt="Preview" onClick={(e) => e.stopPropagation()} />
    </div>
  );
}
