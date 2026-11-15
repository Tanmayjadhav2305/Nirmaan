import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import {
  fetchFollowUps,
  markEnquiryFollowUpDone,
  markFollowUpDone,
  type FollowUpItem,
} from "../api/customers";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import board from "./CustomersBoard.module.css";
import styles from "./DeliveriesPage.module.css";

const COLUMNS: Array<{ key: "overdue" | "today" | "this_week"; label: string }> = [
  { key: "overdue", label: "Overdue" },
  { key: "today", label: "Today" },
  { key: "this_week", label: "This week" },
];

export function FollowUpsPage() {
  const { token, projectId } = useAuth();
  const navigate = useNavigate();
  const [buckets, setBuckets] = useState<Record<string, FollowUpItem[]>>({
    overdue: [],
    today: [],
    this_week: [],
  });
  const [error, setError] = useState<string | null>(null);

  async function load() {
    if (!token) return;
    try {
      const res = await fetchFollowUps(token);
      setBuckets(res.data);
    } catch (err) {
      setError(err instanceof Error ? err.message : "Failed to load follow-ups");
    }
  }

  useEffect(() => {
    void load();
  }, [token, projectId]);

  async function onDone(item: FollowUpItem) {
    if (!token) return;
    try {
      if (item.kind === "enquiry") {
        await markEnquiryFollowUpDone(token, item.id);
      } else {
        await markFollowUpDone(token, item.id);
      }
      await load();
    } catch (err) {
      setError(err instanceof Error ? err.message : "Could not mark done");
    }
  }

  function openItem(item: FollowUpItem) {
    if (item.kind === "enquiry") {
      navigate("/customers/enquiries");
    } else {
      navigate(`/customers/bookings/${item.id}`);
    }
  }

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Customers</p>
          <h1 className={styles.title}>Follow-ups</h1>
          <p className={styles.lede}>
            Enquiries and bookings that need a call — overdue, today, and this week.
          </p>
        </div>
      </header>

      {error ? <p className={styles.error}>{error}</p> : null}

      <div className={board.followColumns}>
        {COLUMNS.map((col) => {
          const cards = buckets[col.key] ?? [];
          return (
            <section key={col.key} className={board.column}>
              <div className={board.columnHeader}>
                <h2>{col.label}</h2>
                <span>{cards.length}</span>
              </div>
              {cards.map((item) => (
                <article key={`${item.kind}-${item.id}`} className={board.card} style={{ cursor: "default" }}>
                  <div className={board.cardTop}>
                    <div>
                      <p className={board.cardName}>
                        {item.title ?? item.customer_name}
                      </p>
                      <div className={board.flat}>
                        {(item.kind ?? "booking").toUpperCase()}
                        {item.flat?.label ? ` · ${item.flat.label}` : ""}
                        {item.status ? ` · ${item.status.replaceAll("_", " ")}` : ""}
                      </div>
                    </div>
                  </div>
                  <p className={board.note}>
                    {item.next_follow_up_task ?? "Follow up"}
                    {item.next_follow_up_at
                      ? ` · ${new Date(item.next_follow_up_at).toLocaleDateString()}`
                      : ""}
                  </p>
                  <div className={board.actions}>
                    <Button variant="ghost" onClick={() => openItem(item)}>
                      Open
                    </Button>
                    <Button onClick={() => void onDone(item)}>Done</Button>
                  </div>
                </article>
              ))}
              {!cards.length ? (
                <p className={styles.empty}>Nothing here.</p>
              ) : null}
            </section>
          );
        })}
      </div>
    </div>
  );
}
