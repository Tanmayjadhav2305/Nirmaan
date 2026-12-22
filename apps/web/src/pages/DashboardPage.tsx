import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { fetchDashboard, type DashboardPayload } from "../api/dashboard";
import { useAuth } from "../auth/AuthContext";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { KpiCard, KpiHero, type KpiTone } from "../components/ui/KpiCard";
import { SkeletonCards, SkeletonRows } from "../components/ui/Skeleton";
import styles from "./DashboardPage.module.css";
import { toUserMessage } from "../api/errors";
import { projectSiteMeta } from "../lib/projectSite";


const PANEL_ROWS = 6;

function money(n: number) {
  return `₹${n.toLocaleString("en-IN", { maximumFractionDigits: 0 })}`;
}

const svg = {
  viewBox: "0 0 24 24",
  fill: "none",
  stroke: "currentColor",
  strokeWidth: 2,
  strokeLinecap: "round",
  strokeLinejoin: "round",
} as const;

const Icon = {
  Building: () => (
    <svg {...svg}>
      <path d="M3 21h18M5 21V7l8-4v18M19 21V11l-6-4M9 9h.01M9 13h.01M9 17h.01" />
    </svg>
  ),
  Check: () => (
    <svg {...svg}>
      <path d="M20 6 9 17l-5-5" />
    </svg>
  ),
  Plus: () => (
    <svg {...svg}>
      <circle cx="12" cy="12" r="9" />
      <path d="M12 8v8M8 12h8" />
    </svg>
  ),
  Receipt: () => (
    <svg {...svg}>
      <path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3zM9 8h6M9 12h6M9 16h3" />
    </svg>
  ),
  Clipboard: () => (
    <svg {...svg}>
      <rect x="8" y="2" width="8" height="4" rx="1" />
      <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2M9 14l2 2 4-4" />
    </svg>
  ),
  Phone: () => (
    <svg {...svg}>
      <path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z" />
    </svg>
  ),
  Alert: () => (
    <svg {...svg}>
      <path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01" />
    </svg>
  ),
  Wallet: () => (
    <svg {...svg}>
      <rect x="2" y="6" width="20" height="14" rx="2" />
      <path d="M2 10h20M16 15h2M6 6l9-3 2 3" />
    </svg>
  ),
};

function greeting() {
  const h = new Date().getHours();
  if (h < 12) return "Good morning";
  if (h < 17) return "Good afternoon";
  return "Good evening";
}

export function DashboardPage() {
  const { token, user, hasRole, projectId } = useAuth();
  const [data, setData] = useState<DashboardPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [showAllMaterials, setShowAllMaterials] = useState(false);
  const [showAllFeed, setShowAllFeed] = useState(false);

  useEffect(() => {
    if (!token || !hasRole("mc", "ks", "ps")) return;
    setLoading(true);
    setError(null);
    void (async () => {
      try {
        setData(await fetchDashboard(token));
      } catch (err) {
        setError(toUserMessage(err, "Failed to load dashboard"));
      } finally {
        setLoading(false);
      }
    })();
  }, [token, user?.id, projectId]);

  // Least-complete materials first so shortfalls are visible without expanding.
  const materials = [...(data?.materials ?? [])].sort((a, b) => a.pct - b.pct);
  const feed = data?.feed ?? [];

  if (!hasRole("mc", "ks", "ps")) {
    return (
      <div className={styles.page}>
        <p className={styles.lede}>You do not have access to this page.</p>
      </div>
    );
  }

  const firstName = user?.name.split(" ")[0] ?? "there";
  const k = data?.kpis;

  const pending = (n: number, overdue = false) =>
    n > 0
      ? { label: overdue ? "Overdue" : "Needs action", tone: (overdue ? "danger" : "warning") as KpiTone }
      : { label: "All clear", tone: "success" as KpiTone };

  const moneyApprovals = k?.customer_money
    ? (k.customer_money.pending_booking_approvals ?? 0)
      + (k.customer_money.pending_payment_approvals ?? 0)
      + (k.customer_money.pending_refunds ?? 0)
    : 0;

  const waitingTotal =
    (k?.bills_waiting?.count ?? 0) +
    (k?.expenses?.waiting.count ?? 0) +
    (k?.follow_ups ? k.follow_ups.today + k.follow_ups.overdue : 0) +
    (k?.complaints?.past_fix_by ?? 0) +
    moneyApprovals;

  const attention = [
    k?.bills_waiting ? (
      <KpiCard
        key="bills"
        to="/materials/bills?status=pending"
        label="Bills pending approval"
        value={k.bills_waiting.count}
        icon={<Icon.Receipt />}
        tone="accent"
        status={pending(k.bills_waiting.count)}
        meta={
          k.bills_waiting.count > 0
            ? `${money(k.bills_waiting.amount)} · oldest ${k.bills_waiting.oldest_age_days}d`
            : "Nothing waiting"
        }
      />
    ) : null,
    k?.expenses ? (
      <KpiCard
        key="expenses"
        to="/expenses?status=pending"
        label="Expenses to verify"
        value={k.expenses.waiting.count}
        icon={<Icon.Clipboard />}
        tone="info"
        status={pending(k.expenses.waiting.count)}
        meta={
          k.expenses.waiting.count > 0
            ? `${money(k.expenses.waiting.amount)} · oldest ${k.expenses.waiting.oldest_age_days}d`
            : "Nothing waiting"
        }
      />
    ) : null,
    k?.follow_ups ? (
      <KpiCard
        key="follow-ups"
        to="/customers/follow-ups"
        label="Follow-ups due today"
        value={k.follow_ups.today}
        icon={<Icon.Phone />}
        tone="brand"
        status={
          k.follow_ups.overdue > 0
            ? { label: `${k.follow_ups.overdue} overdue`, tone: "danger" }
            : pending(k.follow_ups.today)
        }
        meta={k.follow_ups.overdue > 0 ? "Call overdue buyers first" : "Buyers to call back today"}
      />
    ) : null,
    k?.complaints ? (
      <KpiCard
        key="complaints"
        to="/complaints?tab=overdue"
        label="Complaints past fix-by"
        value={k.complaints.past_fix_by}
        icon={<Icon.Alert />}
        tone="danger"
        alert={k.complaints.past_fix_by > 0}
        status={pending(k.complaints.past_fix_by, true)}
        meta={`${k.complaints.open} open${
          k.complaints.avg_fix_hours_mtd != null ? ` · avg fix ${k.complaints.avg_fix_hours_mtd}h` : ""
        }`}
      />
    ) : null,
    k?.customer_money ? (
      <KpiCard
        key="money"
        to="/customers/bookings?queue=any"
        label="Approvals"
        value={moneyApprovals}
        icon={<Icon.Wallet />}
        tone="success"
        status={pending(moneyApprovals)}
        meta={`${k.customer_money.pending_booking_approvals ?? 0} bookings · ${k.customer_money.pending_payment_approvals ?? 0} payments · ${k.customer_money.pending_refunds ?? 0} refunds`}
      />
    ) : null,
  ].filter(Boolean);

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>
            {[data?.project.name ?? "Project", projectSiteMeta(data?.project), data?.date
              ? new Date(data.date).toLocaleDateString("en-IN", {
                  weekday: "long",
                  day: "numeric",
                  month: "short",
                })
              : "…"]
              .filter(Boolean)
              .join(" · ")}
          </p>
          <h1 className={styles.title}>
            {greeting()}, {firstName}
          </h1>
        </div>
      </header>

      {error ? <ErrorBanner message={error} /> : null}
      {loading ? (
        <>
          <SkeletonCards count={4} />
          <SkeletonRows rows={4} cols={3} />
        </>
      ) : null}

      {!loading && k ? (
        <>
          {k.expenses || k.approved_mtd ? (
            <section
              className={k.expenses ? styles.overview : styles.attentionGrid}
              aria-label="Money overview"
            >
              {k.expenses ? (
                <KpiHero
                  to="/expenses/register"
                  eyebrow="Project spend to date"
                  label="Total expense"
                  value={k.expenses.total}
                  format={money}
                  meta={`${k.expenses.supplier_bills.count} billed materials · ${k.expenses.additional.count} additional expenses`}
                  icon={<Icon.Building />}
                  segments={[
                    { label: "Materials", value: k.expenses.supplier_bills.amount, tone: "accent" },
                    { label: "Additional", value: k.expenses.additional.amount, tone: "brand" },
                  ]}
                />
              ) : null}
              {k.approved_mtd ? (
                <KpiCard
                  to="/materials/deliveries?billing=not_billed"
                  label="Billed this month"
                  value={k.approved_mtd.amount}
                  format={money}
                  icon={<Icon.Check />}
                  tone="success"
                  meta={`${k.approved_mtd.count} billed · ${k.not_billed_deliveries ?? 0} deliveries not billed`}
                />
              ) : null}
              {k.expenses ? (
                <KpiCard
                  to="/expenses?status=approved"
                  label="Additional expenses"
                  value={k.expenses.additional.amount}
                  format={money}
                  icon={<Icon.Plus />}
                  tone="brand"
                  meta={`${k.expenses.additional.count} verified · ${money(k.expenses.additional.month_amount)} this month`}
                />
              ) : null}
            </section>
          ) : null}

          {attention.length ? (
            <section aria-labelledby="attention-title" className={styles.attention}>
              <div className={styles.sectionHead}>
                <h2 id="attention-title">Needs your attention</h2>
                <span className={waitingTotal > 0 ? styles.sectionBadgeWarn : styles.sectionBadgeOk}>
                  {waitingTotal > 0 ? `${waitingTotal} waiting on you` : "All clear"}
                </span>
              </div>
              <div className={styles.attentionGrid}>{attention}</div>
            </section>
          ) : null}

          <div
            className={styles.split}
            style={hasRole("mc", "ks") ? undefined : { gridTemplateColumns: "1fr" }}
          >
            {hasRole("mc", "ks") ? (
            <section className={styles.panel}>
              <div className={styles.panelHead}>
                <h2>Material progress</h2>
                <Link to="/materials/deliveries">Deliveries</Link>
              </div>
              <div className={styles.bars}>
                {(showAllMaterials ? materials : materials.slice(0, PANEL_ROWS)).map((m) => (
                  <div key={`${m.material}-${m.unit}`} className={styles.barRow}>
                    <div className={styles.barMeta}>
                      <span>{m.material}</span>
                      <span>
                        {m.received}/{m.planned} {m.unit}
                        <span className={styles.pct}>{Math.round(m.pct)}%</span>
                      </span>
                    </div>
                    <div className={styles.barTrack}>
                      <div
                        className={styles.barFill}
                        data-level={m.pct >= 100 ? "done" : m.pct < 40 ? "low" : undefined}
                        style={{ width: `${Math.min(100, m.pct)}%` }}
                      />
                    </div>
                  </div>
                ))}
                {!materials.length ? <p className={styles.empty}>No material plans yet.</p> : null}
              </div>
              {materials.length > PANEL_ROWS ? (
                <button type="button" className={styles.viewAll} onClick={() => setShowAllMaterials((v) => !v)}>
                  {showAllMaterials ? "Show fewer" : `View all ${materials.length} materials`}
                </button>
              ) : null}
            </section>
            ) : null}

            <section className={styles.panel}>
              <div className={styles.panelHead}>
                <h2>{hasRole("mc", "ks") ? "Today on site" : "Today"}</h2>
              </div>
              <ul className={styles.feed}>
                {(showAllFeed ? feed : feed.slice(0, PANEL_ROWS)).map((item, i) => (
                  <li key={`${item.tag}-${item.at}-${i}`}>
                    <span className={styles.tag}>{item.tag}</span>
                    <div>
                      <strong>{item.title}</strong>
                      <p>{item.detail}</p>
                    </div>
                    <time>
                      {item.at
                        ? new Date(item.at).toLocaleTimeString("en-IN", {
                            hour: "2-digit",
                            minute: "2-digit",
                          })
                        : ""}
                    </time>
                  </li>
                ))}
                {data && !feed.length ? (
                  <li className={styles.emptyItem}>Nothing logged today yet.</li>
                ) : null}
              </ul>
              {feed.length > PANEL_ROWS ? (
                <button type="button" className={styles.viewAll} onClick={() => setShowAllFeed((v) => !v)}>
                  {showAllFeed ? "Show fewer" : `View all ${feed.length} today`}
                </button>
              ) : null}
            </section>
          </div>

        </>
      ) : null}
    </div>
  );
}
