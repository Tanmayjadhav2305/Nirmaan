import { useEffect, useState } from "react";
import styles from "./TopProgress.module.css";

/** Thin top bar while any in-flight API request is active. */
export function TopProgress() {
  const [active, setActive] = useState(0);

  useEffect(() => {
    function onStart() {
      setActive((n) => n + 1);
    }
    function onEnd() {
      setActive((n) => Math.max(0, n - 1));
    }
    window.addEventListener("nirmaan:api-start", onStart);
    window.addEventListener("nirmaan:api-end", onEnd);
    return () => {
      window.removeEventListener("nirmaan:api-start", onStart);
      window.removeEventListener("nirmaan:api-end", onEnd);
    };
  }, []);

  if (active < 1) return null;
  return <div className={styles.bar} role="progressbar" aria-label="Loading" />;
}
