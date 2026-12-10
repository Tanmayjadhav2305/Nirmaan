import { useState, type FormEvent } from "react";
import { Navigate } from "react-router-dom";
import { loginRequest } from "../api/auth";
import { toUserMessage } from "../api/errors";
import { useAuth } from "../auth/AuthContext";
import { Button } from "../components/ui/Button";
import { ErrorBanner } from "../components/ui/ErrorBanner";
import { Input } from "../components/ui/Input";
import { BRAND } from "../brand";
import styles from "./LoginPage.module.css";

export function LoginPage() {
  const { isAuthenticated, loginLocal } = useAuth();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  if (isAuthenticated) return <Navigate to="/" replace />;

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    setError(null);
    setLoading(true);
    try {
      const result = await loginRequest(email.trim(), password);
      loginLocal(result.user);
    } catch (err) {
      setPassword("");
      setError(toUserMessage(err, "Unable to sign in. Please try again."));
    } finally {
      setLoading(false);
    }
  }

  return (
    <div className={styles.page}>
      <aside className={styles.showcase} aria-hidden>
        <div className={styles.showcaseBrand}>
          <img src={BRAND.logo} alt="" className={styles.showcaseLogo} />
        </div>
      </aside>

      <div className={styles.panel}>
        <div className={styles.compactLogo}>
          <img src={BRAND.logo} alt={BRAND.name} />
        </div>
        <div className={styles.brand}>
          <div>
            <h1 className={styles.title}>Sign in</h1>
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
            autoFocus
            required
          />
          <Input
            label="Password"
            name="password"
            type="password"
            revealable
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

        <p className={styles.footerHint}>Forgot password? Ask the owner to reset it.</p>
      </div>
    </div>
  );
}
