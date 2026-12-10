import { useCallback, useSyncExternalStore } from "react";

export type ThemeMode = "light" | "dark";

const KEY = "nirmaan.theme";
const listeners = new Set<() => void>();

function current(): ThemeMode {
  return document.documentElement.dataset.theme === "dark" ? "dark" : "light";
}

/** Switch the whole app; saved per browser so it survives reloads. */
export function setTheme(mode: ThemeMode) {
  if (mode === "dark") {
    document.documentElement.dataset.theme = "dark";
  } else {
    delete document.documentElement.dataset.theme;
  }
  try {
    localStorage.setItem(KEY, mode);
  } catch {
    // Private mode or storage disabled: the choice lasts for this tab only.
  }
  listeners.forEach((l) => l());
}

function subscribe(listener: () => void) {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

export function useTheme() {
  const mode = useSyncExternalStore(subscribe, current, () => "light" as ThemeMode);
  const toggle = useCallback(() => setTheme(current() === "dark" ? "light" : "dark"), []);
  return { mode, toggle };
}
