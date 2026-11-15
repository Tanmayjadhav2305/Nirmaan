import { useAuth } from "../auth/AuthContext";
import styles from "./HomePlaceholder.module.css";

export function HomePlaceholder() {
  const { user } = useAuth();

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <p className={styles.eyebrow}>Good to see you</p>
        <h1 className={styles.title}>{user?.name}</h1>
        <p className={styles.lede}>
          Role: <strong>{user?.role.name}</strong>. Modules appear in the sidebar
          based on permissions. Feature screens ship from Sprint 1 onward — this
          shell is wired for real API data, not prototype mock names.
        </p>
      </header>

      <div className={styles.grid}>
        <article className={styles.card}>
          <h2>What’s next</h2>
          <p>
            Sprint 0 finishes when Laravel auth + PostgreSQL users replace this
            temporary login. Then Site material (deliveries) lands first.
          </p>
        </article>
        <article className={styles.card}>
          <h2>Empty on purpose</h2>
          <p>
            No fake deliveries, customers, or complaints here. Production lists
            stay empty until your team creates real records.
          </p>
        </article>
      </div>
    </div>
  );
}
