import {
  useEffect,
  useId,
  useMemo,
  useRef,
  useState,
  type KeyboardEvent,
} from "react";
import { useNavigate } from "react-router-dom";
import { globalSearch, type SearchHit } from "../api/search";
import { useAuth } from "../auth/AuthContext";
import styles from "./GlobalSearch.module.css";
import { toUserMessage } from "../api/errors";


const TYPE_LABEL: Record<string, string> = {
  delivery: "Delivery",
  bill: "Bill",
  supplier: "Supplier",
  flat: "Flat",
  enquiry: "Enquiry",
  booking: "Booking",
  complaint: "Complaint",
};

export function GlobalSearch() {
  const { token, projectId, hasRole } = useAuth();
  // Only name what this role can actually find (the API filters results the same way).
  const placeholder = hasRole("mc")
    ? "Search flats, customers, suppliers, deliveries…"
    : hasRole("ks")
      ? "Search bookings, deliveries, suppliers…"
      : "Search flats, enquiries, bookings, complaints…";
  const navigate = useNavigate();
  const listId = useId();
  const rootRef = useRef<HTMLDivElement>(null);
  const [query, setQuery] = useState("");
  const [open, setOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [hits, setHits] = useState<SearchHit[]>([]);
  const [active, setActive] = useState(0);

  useEffect(() => {
    setQuery("");
    setHits([]);
    setOpen(false);
  }, [projectId]);

  useEffect(() => {
    const q = query.trim();
    if (!token || q.length < 2) {
      setHits([]);
      setLoading(false);
      setError(null);
      return;
    }

    setLoading(true);
    setError(null);
    const handle = window.setTimeout(() => {
      void (async () => {
        try {
          const res = await globalSearch(token, q);
          setHits(res.data);
          setActive(0);
          setOpen(true);
        } catch (err) {
          setHits([]);
          setError(toUserMessage(err, "Search failed"));
          setOpen(true);
        } finally {
          setLoading(false);
        }
      })();
    }, 220);

    return () => window.clearTimeout(handle);
  }, [query, token, projectId]);

  useEffect(() => {
    function onDoc(e: MouseEvent) {
      if (!rootRef.current?.contains(e.target as Node)) {
        setOpen(false);
      }
    }
    document.addEventListener("mousedown", onDoc);
    return () => document.removeEventListener("mousedown", onDoc);
  }, []);

  const groups = useMemo(() => {
    const map = new Map<string, SearchHit[]>();
    for (const hit of hits) {
      const list = map.get(hit.type) ?? [];
      list.push(hit);
      map.set(hit.type, list);
    }
    return [...map.entries()];
  }, [hits]);

  function go(hit: SearchHit) {
    setOpen(false);
    setQuery("");
    navigate(hit.href);
  }

  function onKeyDown(e: KeyboardEvent<HTMLInputElement>) {
    if (!open) return;
    if (e.key === "ArrowDown") {
      e.preventDefault();
      setActive((i) => Math.min(i + 1, Math.max(hits.length - 1, 0)));
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      setActive((i) => Math.max(i - 1, 0));
    } else if (e.key === "Enter" && hits[active]) {
      e.preventDefault();
      go(hits[active]);
    } else if (e.key === "Escape") {
      setOpen(false);
    }
  }

  let flatIndex = -1;

  return (
    <div className={styles.wrap} ref={rootRef}>
      <label className={styles.inputWrap}>
        <span className={styles.icon} aria-hidden>
          ⌕
        </span>
        <input
          className={styles.input}
          value={query}
          onChange={(e) => {
            setQuery(e.target.value);
            setOpen(true);
          }}
          onFocus={() => {
            if (query.trim().length >= 2 || hits.length || error) setOpen(true);
          }}
          onKeyDown={onKeyDown}
          placeholder={placeholder}
          role="combobox"
          aria-expanded={open}
          aria-controls={listId}
          aria-autocomplete="list"
          autoComplete="off"
        />
      </label>

      {open && query.trim().length >= 2 ? (
        <div className={styles.panel} id={listId} role="listbox">
          {loading ? <p className={styles.hint}>Searching…</p> : null}
          {error ? <p className={styles.error}>{error}</p> : null}
          {!loading && !error && !hits.length ? (
            <p className={styles.empty}>No matches for “{query.trim()}”.</p>
          ) : null}
          {!loading && !error
            ? groups.map(([type, items]) => (
                <div key={type}>
                  <div className={styles.groupLabel}>{TYPE_LABEL[type] ?? type}</div>
                  {items.map((hit) => {
                    flatIndex += 1;
                    const index = flatIndex;
                    return (
                      <button
                        key={`${hit.type}-${hit.id}`}
                        type="button"
                        role="option"
                        aria-selected={index === active}
                        className={`${styles.hit} ${index === active ? styles.hitActive : ""}`}
                        onMouseEnter={() => setActive(index)}
                        onClick={() => go(hit)}
                      >
                        <span className={styles.hitType}>{TYPE_LABEL[hit.type] ?? hit.type}</span>
                        <span className={styles.hitTitle}>{hit.title}</span>
                        <span className={styles.hitMeta}>{hit.subtitle}</span>
                      </button>
                    );
                  })}
                </div>
              ))
            : null}
        </div>
      ) : null}
    </div>
  );
}
