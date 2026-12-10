import { useState, type FormEvent } from "react";
import { changePasswordRequest } from "../api/auth";
import { toUserMessage } from "../api/errors";
import type { AuthUser } from "../auth/types";
import { Button } from "./ui/Button";
import { ErrorBanner } from "./ui/ErrorBanner";
import { Input } from "./ui/Input";

export const PASSWORD_RULE_HINT = "At least 8 characters, with letters and numbers.";

export function ChangePasswordForm({
  submitLabel = "Change password",
  onChanged,
  className,
}: {
  submitLabel?: string;
  onChanged: (user: AuthUser, message: string) => void;
  className?: string;
}) {
  const [current, setCurrent] = useState("");
  const [next, setNext] = useState("");
  const [confirm, setConfirm] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  async function onSubmit(e: FormEvent) {
    e.preventDefault();
    setError(null);
    if (next !== confirm) {
      setError("The new passwords do not match.");
      return;
    }
    setSaving(true);
    try {
      const res = await changePasswordRequest({
        current_password: current,
        password: next,
        password_confirmation: confirm,
      });
      setCurrent("");
      setNext("");
      setConfirm("");
      onChanged(res.user, res.message);
    } catch (err) {
      setError(toUserMessage(err, "Could not change the password. Please try again."));
    } finally {
      setSaving(false);
    }
  }

  return (
    <form className={className} onSubmit={onSubmit} style={{ display: "grid", gap: 16 }}>
      <Input
        label="Current password"
        name="current_password"
        type="password"
        revealable
        autoComplete="current-password"
        value={current}
        onChange={(e) => setCurrent(e.target.value)}
        required
      />
      <Input
        label="New password"
        name="new_password"
        type="password"
        revealable
        autoComplete="new-password"
        hint={PASSWORD_RULE_HINT}
        minLength={8}
        value={next}
        onChange={(e) => setNext(e.target.value)}
        required
      />
      <Input
        label="Confirm new password"
        name="confirm_password"
        type="password"
        revealable
        autoComplete="new-password"
        value={confirm}
        onChange={(e) => setConfirm(e.target.value)}
        required
      />
      {error ? <ErrorBanner message={error} onDismiss={() => setError(null)} /> : null}
      <Button type="submit" loading={saving}>
        {submitLabel}
      </Button>
    </form>
  );
}
