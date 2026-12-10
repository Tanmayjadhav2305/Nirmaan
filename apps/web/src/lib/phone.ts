/** Keep only digits and cap at 10 (Indian mobile). */
export function sanitizeMobile(value: string): string {
  return value.replace(/\D/g, "").slice(0, 10);
}

/** Empty is allowed for optional fields; otherwise must be exactly 10 digits. */
export function isValidMobile(value: string, { required = false } = {}): boolean {
  const digits = sanitizeMobile(value);
  if (!digits) return !required;
  return digits.length === 10;
}

export const MOBILE_HINT = "10-digit mobile number";
