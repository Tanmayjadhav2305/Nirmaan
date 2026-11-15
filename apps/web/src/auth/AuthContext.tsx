import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import { setDefaultProjectId } from "../api/client";
import type { AuthUser, Project, RoleCode } from "./types";

const TOKEN_KEY = "nirmaan_token";
const USER_KEY = "nirmaan_user";
const PROJECT_KEY = "nirmaan_project_id";

type AuthContextValue = {
  token: string | null;
  user: AuthUser | null;
  isAuthenticated: boolean;
  projectId: number | null;
  project: Project | null;
  setProjectId: (id: number) => void;
  loginLocal: (user: AuthUser, token: string) => void;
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
  const [token, setToken] = useState<string | null>(() =>
    localStorage.getItem(TOKEN_KEY),
  );
  const [user, setUser] = useState<AuthUser | null>(() => readStoredUser());
  const [projectId, setProjectIdState] = useState<number | null>(() => {
    const stored = Number(localStorage.getItem(PROJECT_KEY) || 0) || null;
    return resolveProjectId(readStoredUser(), stored);
  });

  useEffect(() => {
    setDefaultProjectId(projectId);
  }, [projectId]);

  const loginLocal = useCallback((nextUser: AuthUser, nextToken: string) => {
    const storedPreferred = Number(localStorage.getItem(PROJECT_KEY) || 0) || null;
    const nextProjectId = resolveProjectId(nextUser, storedPreferred);
    localStorage.setItem(TOKEN_KEY, nextToken);
    localStorage.setItem(USER_KEY, JSON.stringify(nextUser));
    if (nextProjectId) {
      localStorage.setItem(PROJECT_KEY, String(nextProjectId));
    } else {
      localStorage.removeItem(PROJECT_KEY);
    }
    setToken(nextToken);
    setUser(nextUser);
    setProjectIdState(nextProjectId);
    setDefaultProjectId(nextProjectId);
  }, []);

  const logout = useCallback(() => {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);
    localStorage.removeItem(PROJECT_KEY);
    setToken(null);
    setUser(null);
    setProjectIdState(null);
    setDefaultProjectId(null);
  }, []);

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
    window.addEventListener("nirmaan:api-401", onUnauthorized);
    return () => window.removeEventListener("nirmaan:api-401", onUnauthorized);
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
      token,
      user,
      isAuthenticated: Boolean(token && user),
      projectId,
      project,
      setProjectId,
      loginLocal,
      logout,
      hasRole,
      refreshUserProjects,
    }),
    [
      token,
      user,
      projectId,
      project,
      setProjectId,
      loginLocal,
      logout,
      hasRole,
      refreshUserProjects,
    ],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used within AuthProvider");
  return ctx;
}
