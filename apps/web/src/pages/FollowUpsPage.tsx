import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import {
  enquiryStatusLabel,
  fetchFollowUps,
  markEnquiryFollowUpDone,
  markFollowUpDone,
  stageLabel,
  type FollowUpBucket,
  type FollowUpFilters,
  type FollowUpItem,
} from "../api/customers";
import { EMPTY_META, type PageMeta } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { FilterSelect, ListToolbar, SearchInput } from "../components/ui/ListControls";
import board from "./CustomersBoard.module.css";
import styles from "./DeliveriesPage.module.css";
import { toUserMessage } from "../api/errors";


const COLUMNS: Array<{ key: FollowUpBucket; label: string }> = [
  { key: "overdue", label: "Overdue" },
  { key: "today", label: "Today" },
  { key: "this_week", label: "This week" },
];

const PER_PAGE = 20;

type Column = { items: FollowUpItem[]; meta: PageMeta };

const emptyColumns = (): Record<FollowUpBucket, Column> => ({
  overdue: { items: [], meta: EMPTY_META },
  today: { items: [], meta: EMPTY_META },
  this_week: { items: [], meta: EMPTY_META },
});

const keyOf = (item: FollowUpItem) => `${item.kind}-${item.id}`;

export function FollowUpsPage() {
  const { token, projectId } = useAuth();
  const navigate = useNavigate();
  const [columns, setColumns] = useState(emptyColumns);
  const [q, setQ] = useState("");
  const [kind, setKind] = useState<FollowUpFilters["kind"]>("");
  const [loadingMore, setLoadingMore] = useState<FollowUpBucket | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    try {
      const res = await fetchFollowUps(token, { q, kind, per_page: PER_PAGE });
      const next = emptyColumns();
      for (const col of COLUMNS) {
        next[col.key] = { items: res.data[col.key] ?? [], meta: res.meta[col.key] ?? EMPTY_META };
      }
      setColumns(next);
      setError(null);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load follow-ups"));
    }
  }, [token, q, kind]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  async function loadMore(bucket: FollowUpBucket) {
    if (!token) return;
    const current = columns[bucket];
    setLoadingMore(bucket);
    try {
      const res = await fetchFollowUps(token, {
        q,
        kind,
        bucket,
        page: current.meta.current_page + 1,
        per_page: PER_PAGE,
      });
      setColumns((prev) => {
        const seen = new Set(prev[bucket].items.map(keyOf));
        const added = (res.data[bucket] ?? []).filter((item) => !seen.has(keyOf(item)));
        return {
          ...prev,
          [bucket]: {
            items: [...prev[bucket].items, ...added],
            meta: res.meta[bucket] ?? prev[bucket].meta,
          },
        };
      });
    } catch (err) {
      setError(toUserMessage(err, "Failed to load more"));
    } finally {
      setLoadingMore(null);
    }
  }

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
      setError(toUserMessage(err, "Could not mark done"));
    }
  }

  function openItem(item: FollowUpItem) {
    if (item.kind === "enquiry") {
      navigate(`/customers/enquiries?id=${item.id}`);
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
            Enquiries and bookings that need a call.
          </p>
        </div>
      </header>

      <ListToolbar
        canClear={!!q || !!kind}
        onClear={() => {
          setQ("");
          setKind("");
        }}
      >
        <SearchInput value={q} onChange={setQ} placeholder="Search name, mobile or flat" />
        <FilterSelect
          label="Type"
          allLabel="Enquiries and bookings"
          value={kind ?? ""}
          onChange={(v) => setKind(v as FollowUpFilters["kind"])}
          options={[
            { value: "enquiry", label: "Enquiries" },
            { value: "booking", label: "Bookings" },
          ]}
        />
      </ListToolbar>

      {error ? <p className={styles.error}>{error}</p> : null}

      <div className={board.followColumns}>
        {COLUMNS.map((col) => {
          const { items, meta } = columns[col.key];
          return (
            <section key={col.key} className={board.column}>
              <div className={board.columnHeader}>
                <h2>{col.label}</h2>
                <span>{meta.total}</span>
              </div>
              {items.map((item) => (
                <article
                  key={keyOf(item)}
                  className={board.card}
                  onClick={() => openItem(item)}
                >
                  <div className={board.cardTop}>
                    <div>
                      <p className={board.cardName}>
                        {item.title ?? item.customer_name}
                      </p>
                      <div className={board.flat}>
                        {item.kind === "enquiry" ? "Enquiry" : "Booking"}
                        {item.flat?.label ? ` · ${item.flat.label}` : ""}
                        {item.kind === "enquiry" && item.status
                          ? ` · ${enquiryStatusLabel(item.status)}`
                          : item.kind === "booking" && item.stage
                            ? ` · ${stageLabel(item.stage)}`
                            : ""}
                      </div>
                    </div>
                  </div>
                  <p className={board.note}>
                    {item.next_follow_up_task ?? "Follow up"}
                    {item.next_follow_up_at
                      ? ` · ${new Date(item.next_follow_up_at).toLocaleDateString("en-IN")}`
                      : ""}
                  </p>
                  <div className={board.actions}>
                    <Button
                      variant="ghost"
                      onClick={(e) => {
                        e.stopPropagation();
                        openItem(item);
                      }}
                    >
                      Open
                    </Button>
                    <Button
                      onClick={(e) => {
                        e.stopPropagation();
                        void onDone(item);
                      }}
                    >
                      Done
                    </Button>
                  </div>
                </article>
              ))}
              {!items.length ? <p className={styles.empty}>Nothing due.</p> : null}
              {meta.current_page < meta.last_page ? (
                <Button
                  variant="secondary"
                  disabled={loadingMore === col.key}
                  onClick={() => void loadMore(col.key)}
                >
                  {loadingMore === col.key
                    ? "Loading…"
                    : `Load more (${(meta.total - items.length).toLocaleString("en-IN")} left)`}
                </Button>
              ) : null}
            </section>
          );
        })}
      </div>
    </div>
  );
}
