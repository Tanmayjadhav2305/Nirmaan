import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import { meRequest } from "../api/auth";
import { setDefaultProjectId } from "../api/client";
import type { AuthUser, Project, RoleCode } from "./types";

const LEGACY_TOKEN_KEY = "nirmaan_token";
const USER_KEY = "nirmaan_user";
const PROJECT_KEY = "nirmaan_project_id";
// Pages pass `token` into API helpers and use it as a "signed in" flag. The real
// credential is an httpOnly cookie that scripts cannot read.
const SESSION_MARKER = "session";

type AuthContextValue = {
  token: string | null;
  user: AuthUser | null;
  isAuthenticated: boolean;
  projectId: number | null;
  project: Project | null;
  setProjectId: (id: number) => void;
  loginLocal: (user: AuthUser) => void;
  setCurrentUser: (user: AuthUser) => void;
  logout: () => void;
  hasRole: (...roles: RoleCode[]) => boolean;
  refreshUserProjects: (projects: Project[]) => void;
};

const AuthContext = createContext<AuthContextValue | null>(null);

function readStoredUser(): AuthUser | null {
  try {
    const raw = localStorage.getItem(USER_KEY);
    return raw ? (JSON.parse(raw) as AuthUser) : null;
  } catch {
    return null;
  }
}

function resolveProjectId(user: AuthUser | null, preferred: number | null): number | null {
  if (!user?.projects?.length) return null;
  if (preferred && user.projects.some((p) => p.id === preferred)) return preferred;
  return user.projects[0]?.id ?? null;
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<AuthUser | null>(() => {
    localStorage.removeItem(LEGACY_TOKEN_KEY);
    return readStoredUser();
  });
  const [projectId, setProjectIdState] = useState<number | null>(() => {
    const stored = Number(localStorage.getItem(PROJECT_KEY) || 0) || null;
    return resolveProjectId(readStoredUser(), stored);
  });

  useEffect(() => {
    setDefaultProjectId(projectId);
  }, [projectId]);

  const setCurrentUser = useCallback((nextUser: AuthUser) => {
    localStorage.setItem(USER_KEY, JSON.stringify(nextUser));
    setUser(nextUser);
    setProjectIdState((current) => resolveProjectId(nextUser, current));
  }, []);

  const loginLocal = useCallback((nextUser: AuthUser) => {
    const storedPreferred = Number(localStorage.getItem(PROJECT_KEY) || 0) || null;
    const nextProjectId = resolveProjectId(nextUser, storedPreferred);
    localStorage.setItem(USER_KEY, JSON.stringify(nextUser));
    if (nextProjectId) {
      localStorage.setItem(PROJECT_KEY, String(nextProjectId));
    } else {
      localStorage.removeItem(PROJECT_KEY);
    }
    setUser(nextUser);
    setProjectIdState(nextProjectId);
    setDefaultProjectId(nextProjectId);
  }, []);

  const logout = useCallback(() => {
    localStorage.removeItem(USER_KEY);
    localStorage.removeItem(PROJECT_KEY);
    setUser(null);
    setProjectIdState(null);
    setDefaultProjectId(null);
  }, []);

  const signedIn = user !== null;
  useEffect(() => {
    if (!signedIn) return;
    meRequest()
      .then((res) => setCurrentUser(res.user))
      .catch(() => {
        // A 401 is handled by the nirmaan:api-401 listener; offline keeps the cached profile.
      });
  }, [signedIn, setCurrentUser]);

  const setProjectId = useCallback(
    (id: number) => {
      if (!user?.projects.some((p) => p.id === id)) return;
      localStorage.setItem(PROJECT_KEY, String(id));
      setProjectIdState(id);
      setDefaultProjectId(id);
    },
    [user],
  );

  const refreshUserProjects = useCallback((projects: Project[]) => {
    setUser((prev) => {
      if (!prev) return prev;
      const next = { ...prev, projects };
      localStorage.setItem(USER_KEY, JSON.stringify(next));
      setProjectIdState((current) => resolveProjectId(next, current));
      return next;
    });
  }, []);

  useEffect(() => {
    const onUnauthorized = () => logout();
    const onPasswordChangeRequired = () =>
      setUser((prev) => (prev ? { ...prev, must_change_password: true } : prev));
    const onStorage = (e: StorageEvent) => {
      if (e.key === USER_KEY && e.newValue === null) logout();
    };
    window.addEventListener("nirmaan:api-401", onUnauthorized);
    window.addEventListener("nirmaan:password-change-required", onPasswordChangeRequired);
    window.addEventListener("storage", onStorage);
    return () => {
      window.removeEventListener("nirmaan:api-401", onUnauthorized);
      window.removeEventListener("nirmaan:password-change-required", onPasswordChangeRequired);
      window.removeEventListener("storage", onStorage);
    };
  }, [logout]);

  const hasRole = useCallback(
    (...roles: RoleCode[]) => {
      if (!user) return false;
      return roles.includes(user.role.code);
    },
    [user],
  );

  const project = useMemo(
    () => user?.projects.find((p) => p.id === projectId) ?? user?.projects[0] ?? null,
    [user, projectId],
  );

  const value = useMemo(
    () => ({
      token: user ? SESSION_MARKER : null,
      user,
      isAuthenticated: user !== null,
      projectId,
      project,
      setProjectId,
      loginLocal,
      setCurrentUser,
      logout,
      hasRole,
      refreshUserProjects,
    }),
    [user, projectId, project, setProjectId, loginLocal, setCurrentUser, logout, hasRole, refreshUserProjects],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used within AuthProvider");
  return ctx;
}
