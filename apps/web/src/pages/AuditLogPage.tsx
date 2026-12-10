import { Fragment, useCallback, useEffect, useState } from "react";
import { fetchAuditLogs, type AuditEntry, type AuditFilters } from "../api/audit";
import { EMPTY_META, type PageMeta } from "../api/paging";
import { useAuth } from "../auth/AuthContext";
import { EVENT_LABELS, fieldLabel, formatValue, summarize } from "../components/auditFormat";
import { formatDateTime } from "../components/formatDateTime";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { FilterDate, FilterSelect, ListToolbar, Pager, SearchInput } from "../components/ui/ListControls";
import { SkeletonRows } from "../components/ui/Skeleton";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";
import { toUserMessage } from "../api/errors";


const EMPTY_FILTERS = { q: "", module: "", user_id: "", event: "", from: "", to: "" };

export function AuditLogPage() {
  const { token, projectId, hasRole } = useAuth();
  const [scope, setScope] = useState<"project" | "all">("project");
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<AuditEntry[]>([]);
  const [meta, setMeta] = useState<PageMeta>(EMPTY_META);
  const [modules, setModules] = useState<Array<{ key: string; label: string }>>([]);
  const [users, setUsers] = useState<Array<{ id: number; name: string }>>([]);
  const [open, setOpen] = useState<number | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    setLoading(true);
    try {
      const params: AuditFilters = { ...filters, scope, page };
      const res = await fetchAuditLogs(token, params);
      setRows(res.data);
      setMeta(res.meta);
      setModules(res.filters.modules);
      setUsers(res.filters.users);
      setError(null);
    } catch (err) {
      setError(toUserMessage(err, "Failed to load audit log"));
    } finally {
      setLoading(false);
    }
  }, [token, filters, scope, page]);

  useEffect(() => {
    void load();
  }, [load, projectId]);

  function patchFilters(next: Partial<typeof EMPTY_FILTERS>) {
    setFilters((prev) => ({ ...prev, ...next }));
    setPage(1);
  }

  if (!hasRole("mc")) {
    return (
      <div className={styles.page}>
        <p className={styles.lede}>You do not have access to this page.</p>
      </div>
    );
  }

  const hasFilters = Object.values(filters).some(Boolean);

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>Settings</p>
          <h1 className={styles.title}>Audit log</h1>
        </div>
      </header>

      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}

      <div className={billStyles.tabs} role="tablist">
        {(
          [
            { key: "project", label: "This project" },
            { key: "all", label: "All my projects" },
          ] as const
        ).map((t) => (
          <button
            key={t.key}
            type="button"
            role="tab"
            aria-selected={scope === t.key}
            className={`${billStyles.tab} ${scope === t.key ? billStyles.tabActive : ""}`}
            onClick={() => {
              setScope(t.key);
              setPage(1);
            }}
          >
            {t.label}
          </button>
        ))}
      </div>

      <ListToolbar canClear={hasFilters} onClear={() => patchFilters(EMPTY_FILTERS)}>
        <SearchInput value={filters.q} onChange={(q) => patchFilters({ q })} placeholder="Search record or value" />
        <FilterSelect
          label="Module"
          allLabel="All modules"
          value={filters.module}
          onChange={(module) => patchFilters({ module })}
          options={modules.map((m) => ({ value: m.key, label: m.label }))}
        />
        <FilterSelect
          label="User"
          allLabel="Everyone"
          value={filters.user_id}
          onChange={(user_id) => patchFilters({ user_id })}
          options={users.map((u) => ({ value: String(u.id), label: u.name }))}
        />
        <FilterSelect
          label="Action"
          allLabel="Any action"
          value={filters.event}
          onChange={(event) => patchFilters({ event })}
          options={Object.entries(EVENT_LABELS).map(([value, label]) => ({ value, label }))}
        />
        <FilterDate label="From" value={filters.from} max={filters.to} onChange={(from) => patchFilters({ from })} />
        <FilterDate label="To" value={filters.to} min={filters.from} onChange={(to) => patchFilters({ to })} />
      </ListToolbar>

      {loading && !rows.length ? (
        <SkeletonRows rows={8} cols={5} />
      ) : (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>When</th>
                <th>User</th>
                <th>Action</th>
                <th>Record</th>
                <th>What changed</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => {
                const isOpen = open === row.id;
                return (
                  <Fragment key={row.id}>
                    <tr onClick={() => setOpen(isOpen ? null : row.id)} aria-expanded={isOpen}>
                      <td style={{ whiteSpace: "nowrap" }}>{row.created_at ? formatDateTime(row.created_at) : "—"}</td>
                      <td>{row.user?.name ?? "System"}</td>
                      <td>{EVENT_LABELS[row.event] ?? row.event}</td>
                      <td>
                        {row.module_label}
                        <div className={styles.empty}>{row.label ?? `#${row.record_id}`}</div>
                      </td>
                      <td className={styles.empty}>
                        {summarize(row) ?? `${row.changes.length} fields set`}
                      </td>
                    </tr>
                    {isOpen ? (
                      <tr>
                        <td colSpan={5} style={{ background: "var(--bg-elevated)" }}>
                          <table className={styles.table}>
                            <thead>
                              <tr>
                                <th>Field</th>
                                <th>Before</th>
                                <th>After</th>
                              </tr>
                            </thead>
                            <tbody>
                              {row.changes.map((c) => (
                                <tr key={c.field}>
                                  <td>{fieldLabel(c.field)}</td>
                                  <td className={styles.empty}>{formatValue(c.from)}</td>
                                  <td>{formatValue(c.to)}</td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                          <p className={styles.empty} style={{ marginTop: 8 }}>
                            Record #{row.record_id} · IP {row.ip_address ?? "—"}
                          </p>
                        </td>
                      </tr>
                    ) : null}
                  </Fragment>
                );
              })}
              {!rows.length ? (
                <tr>
                  <td colSpan={5} className={styles.emptyCell}>
                    {hasFilters ? "No entries match these filters." : "No activity recorded yet."}
                  </td>
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      )}

      <Pager meta={meta} noun="entries" loading={loading} onPage={setPage} />
    </div>
  );
}
