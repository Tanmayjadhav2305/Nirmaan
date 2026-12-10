import { useCallback, useEffect, useState } from "react";
import {
  fetchMySessions,
  revokeMyOtherSessions,
  revokeMySession,
  type DeviceSession,
} from "../api/auth";
import { useAuth } from "../auth/AuthContext";
import { ChangePasswordForm } from "../components/ChangePasswordForm";
import { formatDateTime } from "../components/formatDateTime";
import { Button } from "../components/ui/Button";
import { SkeletonRows } from "../components/ui/Skeleton";
import { useToast } from "../components/ui/Toast";
import billStyles from "./BillsPage.module.css";
import styles from "./DeliveriesPage.module.css";
import { toUserMessage } from "../api/errors";


export function AccountPage() {
  const { user, setCurrentUser } = useAuth();
  const toast = useToast();
  const [sessions, setSessions] = useState<DeviceSession[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<string | null>(null);

  const load = useCallback(async () => {
    setError(null);
    try {
      setSessions((await fetchMySessions()).data);
    } catch (err) {
      setError(toUserMessage(err, "Could not load your devices."));
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  async function revoke(id: string) {
    setBusyId(id);
    try {
      toast.success((await revokeMySession(id)).message);
      await load();
    } catch (err) {
      toast.error(toUserMessage(err, "Could not sign that device out."));
    } finally {
      setBusyId(null);
    }
  }

  async function revokeOthers() {
    if (!window.confirm("Sign out of every other browser and phone?")) return;
    setBusyId("others");
    try {
      toast.success((await revokeMyOtherSessions()).message);
      await load();
    } catch (err) {
      toast.error(toUserMessage(err, "Could not sign out other devices."));
    } finally {
      setBusyId(null);
    }
  }

  const others = sessions?.filter((s) => !s.current).length ?? 0;

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <p className={styles.eyebrow}>My account</p>
          <h1 className={styles.title}>{user?.name}</h1>
          <p className={styles.lede}>
            {user?.email} · {user?.role.name}
          </p>
        </div>
      </header>

      <section className={billStyles.formCard}>
        <h2>Change password</h2>
        <ChangePasswordForm
          onChanged={(nextUser, message) => {
            setCurrentUser(nextUser);
            toast.success(message);
            void load();
          }}
        />
      </section>

      <section className={billStyles.formCard}>
        <div style={{ display: "flex", justifyContent: "space-between", gap: 12, flexWrap: "wrap" }}>
          <div>
            <h2>Signed-in devices</h2>
          </div>
          <Button
            variant="secondary"
            disabled={others === 0}
            loading={busyId === "others"}
            onClick={() => void revokeOthers()}
          >
            Sign out all other devices
          </Button>
        </div>

        {error ? <p className={styles.error}>{error}</p> : null}
        {sessions === null && !error ? <SkeletonRows rows={3} /> : null}
        {sessions ? (
          <div className={styles.tableWrap}>
            <table className={styles.table}>
              <thead>
                <tr>
                  <th>Device</th>
                  <th>Type</th>
                  <th>IP address</th>
                  <th>Last active</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {sessions.map((s) => (
                  <tr key={s.id}>
                    <td>
                      {s.device}
                      {s.current ? (
                        <span className={`${styles.status} ${styles.statusBilled}`} style={{ marginLeft: 8 }}>
                          This device
                        </span>
                      ) : null}
                    </td>
                    <td>{s.client === "web" ? "Browser" : "Mobile app"}</td>
                    <td className={styles.mono}>{s.ip_address ?? "—"}</td>
                    <td>{formatDateTime(s.last_active_at)}</td>
                    <td>
                      {s.current ? null : (
                        <Button variant="ghost" loading={busyId === s.id} onClick={() => void revoke(s.id)}>
                          Sign out
                        </Button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : null}
      </section>
    </div>
  );
}
