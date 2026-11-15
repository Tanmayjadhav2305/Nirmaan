import { useLocation } from "react-router-dom";
import styles from "./HomePlaceholder.module.css";

export function ModulePlaceholder({ title }: { title: string }) {
  const { pathname } = useLocation();
  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <p className={styles.eyebrow}>{pathname}</p>
        <h1 className={styles.title}>{title}</h1>
        <p className={styles.lede}>
          This module route is reserved. UI and API land in the matching sprint —
          empty state until real database records exist.
        </p>
      </header>
    </div>
  );
}
