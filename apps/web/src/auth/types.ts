export type RoleCode = "gj" | "ks" | "ps" | "rm" | "mc";

export type Project = {
  id: number;
  name: string;
  code: string;
};

export type AuthUser = {
  id: number;
  name: string;
  email: string;
  must_change_password?: boolean;
  role: { code: RoleCode; name: string };
  projects: Project[];
};

export type AuthState = {
  token: string | null;
  user: AuthUser | null;
};
