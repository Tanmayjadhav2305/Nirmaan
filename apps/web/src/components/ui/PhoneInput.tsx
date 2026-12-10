import type { InputHTMLAttributes } from "react";
import { MOBILE_HINT, sanitizeMobile } from "../../lib/phone";
import { Input } from "./Input";

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, "type" | "value" | "onChange" | "maxLength"> & {
  label?: string;
  value: string;
  onChange: (value: string) => void;
  hint?: string;
};

export function PhoneInput({
  label = "Mobile",
  value,
  onChange,
  hint = MOBILE_HINT,
  required,
  ...props
}: Props) {
  return (
    <Input
      {...props}
      label={label}
      type="tel"
      inputMode="numeric"
      autoComplete="tel"
      maxLength={10}
      pattern="[0-9]{10}"
      title={MOBILE_HINT}
      hint={hint}
      value={value}
      required={required}
      onChange={(e) => onChange(sanitizeMobile(e.target.value))}
    />
  );
}
