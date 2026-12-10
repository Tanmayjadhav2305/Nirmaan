import { logoutRequest } from "../api/auth";
import { useAuth } from "../auth/AuthContext";
import { ChangePasswordForm } from "../components/ChangePasswordForm";
import { Button } from "../components/ui/Button";
import { BRAND } from "../brand";
import styles from "./LoginPage.module.css";

export function ForcePasswordChangePage() {
  const { user, setCurrentUser, logout } = useAuth();

  async function onSignOut() {
    try {
      await logoutRequest();
    } catch {
      // Local sign-out still happens if the API is unreachable.
    } finally {
      logout();
    }
  }

  return (
    <div className={styles.page}>
      <div className={styles.panel}>
        <div className={`${styles.compactLogo} ${styles.compactLogoAlways}`}>
          <img src={BRAND.logo} alt={BRAND.name} />
        </div>
        <div className={styles.brand}>
          <div>
            <h1 className={styles.title}>Set a new password</h1>
            <p className={styles.subtitle}>{user?.email}</p>
          </div>
        </div>
        <ChangePasswordForm
          submitLabel="Save and continue"
          onChanged={(nextUser) => setCurrentUser(nextUser)}
        />
        <Button variant="ghost" className={styles.submit} onClick={() => void onSignOut()}>
          Sign out
        </Button>
      </div>
    </div>
  );
}
