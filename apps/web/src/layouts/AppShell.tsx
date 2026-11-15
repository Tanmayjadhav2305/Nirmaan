import { useEffect, useState } from "react";
import { NavLink, Outlet, useLocation } from "react-router-dom";
import { logoutRequest } from "../api/auth";
import { useAuth } from "../auth/AuthContext";
import { NAV_SECTIONS } from "../auth/navConfig";
import type { RoleCode } from "../auth/types";
import { GlobalSearch } from "../components/GlobalSearch";
import { Button } from "../components/ui/Button";
import { TopProgress } from "../components/ui/TopProgress";
import styles from "./AppShell.module.css";

function pageTitle(pathname: string): string {
  if (pathname === "/") return "Dashboard";
  const parts = pathname.split("/").filter(Boolean);
  const last = parts[parts.length - 1] ?? "";
  if (/^\d+$/.test(last) && parts.length >= 2) {
    return parts[parts.length - 2].replaceAll("-", " ");
  }
  return last.replaceAll("-", " ") || "Nirmaan";
}

function NavSections({
  hasRole,
  onNavigate,
}: {
  hasRole: (...roles: RoleCode[]) => boolean;
  onNavigate?: () => void;
}) {
  return (
    <nav className={styles.nav}>
      {NAV_SECTIONS.map((section) => {
        const items = section.items.filter((item) => hasRole(...item.roles));
        if (!items.length) return null;
        return (
          <div key={section.title || "root"} className={styles.section}>
            {section.title ? (
              <div className={styles.sectionTitle}>{section.title}</div>
            ) : null}
            {items.map((item) => (
              <NavLink
                key={item.path}
                to={item.path}
                end={item.path === "/"}
                onClick={onNavigate}
                className={({ isActive }) =>
                  `${styles.link} ${isActive ? styles.linkActive : ""}`
                }
              >
                {item.label}
              </NavLink>
            ))}
          </div>
        );
      })}
    </nav>
  );
}

export function AppShell() {
  const { user, token, logout, hasRole, projectId, setProjectId } = useAuth();
  const location = useLocation();
  const projects = user?.projects ?? [];
  const title = pageTitle(location.pathname);
  const [navOpen, setNavOpen] = useState(false);

  useEffect(() => {
    setNavOpen(false);
  }, [location.pathname]);

  useEffect(() => {
    if (!navOpen) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") setNavOpen(false);
    };
    window.addEventListener("keydown", onKey);
    document.body.style.overflow = "hidden";
    return () => {
      window.removeEventListener("keydown", onKey);
      document.body.style.overflow = "";
    };
  }, [navOpen]);

  async function onLogout() {
    try {
      if (token) await logoutRequest(token);
    } catch {
      // Clear local session even if API is down.
    } finally {
      logout();
    }
  }

  const projectBlock = (
    <div className={styles.project}>
      <span className={styles.projectLabel}>Project</span>
      {projects.length > 1 ? (
        <select
          className={styles.projectSelect}
          value={projectId ?? ""}
          onChange={(e) => setProjectId(Number(e.target.value))}
          aria-label="Select project"
        >
          {projects.map((p) => (
            <option key={p.id} value={p.id}>
              {p.name}
            </option>
          ))}
        </select>
      ) : (
        <span className={styles.projectName}>{projects[0]?.name ?? "No project"}</span>
      )}
    </div>
  );

  const footerBlock = (
    <div className={styles.footer}>
      <div className={styles.userMeta}>
        <div className={styles.userName}>{user?.name}</div>
        <div className={styles.userRole}>{user?.role.name}</div>
      </div>
      <Button variant="ghost" onClick={onLogout}>
        Log out
      </Button>
    </div>
  );

  return (
    <div className={styles.shell}>
      <TopProgress />

      <aside className={styles.sidebarDesktop} aria-label="Main navigation">
        <div className={styles.brand}>
          <span className={styles.mark}>N</span>
          <div>
            <div className={styles.brandName}>Nirmaan</div>
            <div className={styles.brandSub}>ERP</div>
          </div>
        </div>
        {projectBlock}
        <NavSections hasRole={hasRole} />
        {footerBlock}
      </aside>

      {navOpen ? (
        <div className={styles.navOverlay} onClick={() => setNavOpen(false)} aria-hidden />
      ) : null}

      <aside
        className={`${styles.sidebarDrawer} ${navOpen ? styles.sidebarDrawerOpen : ""}`}
        aria-label="Mobile navigation"
        aria-hidden={!navOpen}
      >
        <div className={styles.drawerHeader}>
          <div className={styles.brand}>
            <span className={styles.mark}>N</span>
            <div>
              <div className={styles.brandName}>Nirmaan</div>
              <div className={styles.brandSub}>ERP</div>
            </div>
          </div>
          <button
            type="button"
            className={styles.iconBtn}
            aria-label="Close menu"
            onClick={() => setNavOpen(false)}
          >
            ×
          </button>
        </div>
        {projectBlock}
        <NavSections hasRole={hasRole} onNavigate={() => setNavOpen(false)} />
        {footerBlock}
      </aside>

      <div className={styles.content}>
        <header className={styles.topbar}>
          <div className={styles.topbarLeft}>
            <button
              type="button"
              className={styles.menuBtn}
              aria-label="Open menu"
              aria-expanded={navOpen}
              onClick={() => setNavOpen(true)}
            >
              <span />
              <span />
              <span />
            </button>
            <div className={styles.topbarTitle}>{title}</div>
          </div>
          <GlobalSearch />
        </header>
        <main className={styles.main}>
          <Outlet />
        </main>
      </div>
    </div>
  );
}
