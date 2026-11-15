import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { fetchDashboard, type DashboardPayload } from "../api/dashboard";
import { useAuth } from "../auth/AuthContext";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { SkeletonCards, SkeletonRows } from "../components/ui/Skeleton";
import styles from "./DashboardPage.module.css";

function money(n: number) {
  return `₹${n.toLocaleString("en-IN", { maximumFractionDigits: 0 })}`;
}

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

  useEffect(() => {
    if (!token || !hasRole("mc", "ks", "ps")) return;
    setLoading(true);
    setError(null);
    void (async () => {
      try {
        setData(await fetchDashboard(token));
      } catch (err) {
        setError(err instanceof Error ? err.message : "Failed to load dashboard");
      } finally {
        setLoading(false);
      }
    })();
  }, [token, user?.id, projectId]);

  if (!hasRole("mc", "ks", "ps")) {
    return (
      <div className={styles.page}>
        <p className={styles.lede}>
          Field roles use the mobile app. Switch to an office account for the dashboard.
        </p>
      </div>
    );
  }

  const firstName = user?.name.split(" ")[0] ?? "there";
  const k = data?.kpis;

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>
            {data?.project.name ?? "Project"} ·{" "}
            {data?.date
              ? new Date(data.date).toLocaleDateString("en-IN", {
                  weekday: "long",
                  day: "numeric",
                  month: "short",
                })
              : "…"}
          </p>
          <h1 className={styles.title}>
            {greeting()}, {firstName}
          </h1>
          <p className={styles.lede}>Live numbers from site, accounts, and after-sales.</p>
        </div>
      </header>

      {error ? <ErrorBanner message={error} /> : null}
      {loading ? (
        <>
          <SkeletonCards count={4} />
          <SkeletonRows rows={4} cols={3} />
        </>
      ) : null}

      {!loading ? (
        <>
          <section className={styles.kpiGrid}>
            <Link to="/materials/bills" className={styles.kpi}>
              <span className={styles.kpiLabel}>Bills waiting</span>
              <strong className={styles.kpiValue}>{k?.bills_waiting.count ?? "—"}</strong>
              <span className={styles.kpiMeta}>
                {k
                  ? `${money(k.bills_waiting.amount)} · oldest ${k.bills_waiting.oldest_age_days}d`
                  : "—"}
              </span>
            </Link>
            <article className={styles.kpi}>
              <span className={styles.kpiLabel}>Saved this month</span>
              <strong className={styles.kpiValue}>
                {k ? money(k.savings_mtd.amount) : "—"}
              </strong>
              <span className={styles.kpiMeta}>
                {k ? `${k.savings_mtd.bills_corrected} bills corrected` : "—"}
              </span>
            </article>
            <Link to="/customers/follow-ups" className={styles.kpi}>
              <span className={styles.kpiLabel}>Follow-ups due today</span>
              <strong className={styles.kpiValue}>{k?.follow_ups.today ?? "—"}</strong>
              <span
                className={`${styles.kpiMeta} ${k && k.follow_ups.overdue > 0 ? styles.alert : ""}`}
              >
                {k ? `${k.follow_ups.overdue} overdue` : "—"}
              </span>
            </Link>
            <Link to="/complaints" className={styles.kpi}>
              <span className={styles.kpiLabel}>Complaints past fix-by</span>
              <strong
                className={`${styles.kpiValue} ${k && k.complaints.past_fix_by > 0 ? styles.alert : ""}`}
              >
                {k?.complaints.past_fix_by ?? "—"}
              </strong>
              <span className={styles.kpiMeta}>
                {k
                  ? `${k.complaints.open} open${
                      k.complaints.avg_fix_hours_mtd != null
                        ? ` · avg fix ${k.complaints.avg_fix_hours_mtd}h`
                        : ""
                    }`
                  : "—"}
              </span>
            </Link>
            {k?.customer_money ? (
              <Link to="/materials/customer-money" className={styles.kpi}>
                <span className={styles.kpiLabel}>Money approvals</span>
                <strong className={styles.kpiValue}>
                  {(k.customer_money.pending_booking_approvals ?? 0) +
                    (k.customer_money.pending_payment_approvals ?? 0)}
                </strong>
                <span className={styles.kpiMeta}>
                  {k.customer_money.pending_refunds} refunds ·{" "}
                  {k.customer_money.cancelled_mtd} cancelled MTD
                </span>
              </Link>
            ) : null}
          </section>

          <div className={styles.split}>
            <section className={styles.panel}>
              <div className={styles.panelHead}>
                <h2>Material progress</h2>
                <Link to="/materials/deliveries">Deliveries</Link>
              </div>
              <div className={styles.bars}>
                {(data?.materials ?? []).map((m) => (
                  <div key={`${m.material}-${m.unit}`} className={styles.barRow}>
                    <div className={styles.barMeta}>
                      <span>{m.material}</span>
                      <span>
                        {m.received}/{m.planned} {m.unit}
                      </span>
                    </div>
                    <div className={styles.barTrack}>
                      <div
                        className={styles.barFill}
                        style={{ width: `${Math.min(100, m.pct)}%` }}
                      />
                    </div>
                  </div>
                ))}
                {!data?.materials.length ? (
                  <p className={styles.empty}>No material plans yet.</p>
                ) : null}
              </div>
            </section>

            <section className={styles.panel}>
              <div className={styles.panelHead}>
                <h2>Today on site</h2>
              </div>
              <ul className={styles.feed}>
                {(data?.feed ?? []).map((item, i) => (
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
                {data && !data.feed.length ? (
                  <li className={styles.emptyItem}>Nothing logged today yet.</li>
                ) : null}
              </ul>
            </section>
          </div>
        </>
      ) : null}
    </div>
  );
}
