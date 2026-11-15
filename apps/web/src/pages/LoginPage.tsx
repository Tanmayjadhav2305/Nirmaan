import { useState, type FormEvent } from "react";
import { Navigate } from "react-router-dom";
import { loginRequest } from "../api/auth";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { Input } from "../components/ui/Input";
import styles from "./LoginPage.module.css";

export function LoginPage() {
  const { isAuthenticated, loginLocal } = useAuth();
  const [email, setEmail] = useState("owner@nirmaan.local");
  const [password, setPassword] = useState("password");
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  if (isAuthenticated) return <Navigate to="/" replace />;

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    setError(null);
    setLoading(true);
    try {
      const result = await loginRequest(email.trim(), password);
      loginLocal(result.user, result.token);
    } catch (err) {
      const message =
        err instanceof Error ? err.message : "Unable to sign in. Is the API running?";
      setError(message);
    } finally {
      setLoading(false);
    }
  }

  return (
    <div className={styles.page}>
      <div className={styles.panel}>
        <div className={styles.brand}>
          <span className={styles.mark}>N</span>
          <div>
            <h1 className={styles.title}>Nirmaan</h1>
            <p className={styles.subtitle}>Site, office and buyers — one system</p>
          </div>
        </div>

        <form className={styles.form} onSubmit={onSubmit}>
          <Input
            label="Email"
            name="email"
            type="email"
            autoComplete="username"
            value={email}
            onChange={(ev) => setEmail(ev.target.value)}
            required
          />
          <Input
            label="Password"
            name="password"
            type="password"
            autoComplete="current-password"
            value={password}
            onChange={(ev) => setPassword(ev.target.value)}
            required
          />
          {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}
          <Button type="submit" className={styles.submit} loading={loading}>
            Sign in
          </Button>
        </form>

        <p className={styles.devHint}>
          After bootstrap: <code>owner@nirmaan.local</code> / <code>password</code>. Create
          other users in Settings.
        </p>
      </div>
    </div>
  );
}
