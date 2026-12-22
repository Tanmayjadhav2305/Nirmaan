import { useEffect, useId, useRef, useState } from "react";
import { NavLink, Outlet, useLocation, useNavigate } from "react-router-dom";
import { logoutRequest } from "../api/auth";
import { useAuth } from "../auth/AuthContext";
import { NAV_SECTIONS } from "../auth/navConfig";
import type { Project, RoleCode } from "../auth/types";
import { GlobalSearch } from "../components/GlobalSearch";
import { ThemeToggle } from "../components/ThemeToggle";
import { Button } from "../components/ui/Button";
import { EmptyState } from "../components/ui/EmptyState";
import { TopProgress } from "../components/ui/TopProgress";
import { BRAND } from "../brand";
import { projectSiteMeta } from "../lib/projectSite";
import styles from "./AppShell.module.css";

function pageTitle(pathname: string): string {
  if (pathname === "/") return "Dashboard";
  const parts = pathname.split("/").filter(Boolean);
  const last = parts[parts.length - 1] ?? "";
  if (/^\d+$/.test(last) && parts.length >= 2) {
    return parts[parts.length - 2].replaceAll("-", " ");
  }
  return last.replaceAll("-", " ") || BRAND.name;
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
                end={item.path === "/" || item.path === "/expenses"}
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

function ProjectSwitcher({
  projects,
  projectId,
  onSelect,
}: {
  projects: Project[];
  projectId: number | null;
  onSelect: (id: number) => void;
}) {
  const [open, setOpen] = useState(false);
  const rootRef = useRef<HTMLDivElement>(null);
  const listId = useId();
  const active = projects.find((p) => p.id === projectId) ?? projects[0];
  const canSwitch = projects.length > 1;
  const siteMeta = projectSiteMeta(active);

  useEffect(() => {
    if (!open) return;
    const onDoc = (e: MouseEvent) => {
      if (!rootRef.current?.contains(e.target as Node)) setOpen(false);
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") setOpen(false);
    };
    document.addEventListener("mousedown", onDoc);
    window.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onDoc);
      window.removeEventListener("keydown", onKey);
    };
  }, [open]);

  if (!projects.length) {
    return (
      <div className={styles.project}>
        <span className={styles.projectLabel}>Project</span>
        <span className={styles.projectName}>No project</span>
      </div>
    );
  }

  return (
    <div className={styles.project} ref={rootRef}>
      <span className={styles.projectLabel}>Working on</span>
      <button
        type="button"
        className={`${styles.projectBtn} ${open ? styles.projectBtnOpen : ""}`}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={canSwitch ? listId : undefined}
        disabled={!canSwitch}
        onClick={() => canSwitch && setOpen((v) => !v)}
      >
        <span className={styles.projectIcon} aria-hidden>
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2">
            <path d="M3 21h18M5 21V7l8-4v18M19 21V11l-6-4M9 9h.01M9 13h.01M9 17h.01" strokeLinecap="round" strokeLinejoin="round" />
          </svg>
        </span>
        <span className={styles.projectText}>
          <span className={styles.projectName}>{active?.name ?? "Project"}</span>
          {siteMeta ? <span className={styles.projectHint}>{siteMeta}</span> : null}
          {canSwitch ? (
            <span className={styles.projectHint}>Tap to switch · {projects.length} sites</span>
          ) : !siteMeta ? (
            <span className={styles.projectHint}>Active site</span>
          ) : null}
        </span>
        {canSwitch ? (
          <span className={styles.projectChevron} aria-hidden>
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2">
              <path d="m6 9 6 6 6-6" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
          </span>
        ) : null}
      </button>

      {open && canSwitch ? (
        <ul id={listId} className={styles.projectMenu} role="listbox" aria-label="Projects">
          {projects.map((p) => {
            const selected = p.id === (projectId ?? active?.id);
            return (
              <li key={p.id} role="option" aria-selected={selected}>
                <button
                  type="button"
                  className={`${styles.projectOption} ${selected ? styles.projectOptionActive : ""}`}
                  onClick={() => {
                    onSelect(p.id);
                    setOpen(false);
                  }}
                >
                  <span className={styles.projectOptionIcon} aria-hidden>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2">
                      <path d="M3 21h18M5 21V7l8-4v18M19 21V11l-6-4" strokeLinecap="round" strokeLinejoin="round" />
                    </svg>
                  </span>
                  <span className={styles.projectOptionName}>
                    {p.name}
                    {projectSiteMeta(p) ? (
                      <span className={styles.projectHint}> · {projectSiteMeta(p)}</span>
                    ) : null}
                  </span>
                  {selected ? (
                    <span className={styles.projectCheck} aria-hidden>
                      <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" strokeWidth="2.4">
                        <path d="M20 6 9 17l-5-5" strokeLinecap="round" strokeLinejoin="round" />
                      </svg>
                    </span>
                  ) : null}
                </button>
              </li>
            );
          })}
        </ul>
      ) : null}
    </div>
  );
}

export function AppShell() {
  const { user, logout, hasRole, projectId, setProjectId } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();
  const projects = user?.projects ?? [];
  const title = pageTitle(location.pathname);
  const [navOpen, setNavOpen] = useState(false);
  const missingProject = projects.length === 0;
  const allowWithoutProject =
    location.pathname === "/settings" || location.pathname === "/account";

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
      await logoutRequest();
    } catch {
      // Clear local session even if API is down.
    } finally {
      logout();
    }
  }

  const projectBlock = (
    <ProjectSwitcher projects={projects} projectId={projectId} onSelect={setProjectId} />
  );

  const footerBlock = (
    <div className={styles.footer}>
      <NavLink
        to="/account"
        className={styles.userMeta}
        title="My account: password and signed-in devices"
        onClick={() => setNavOpen(false)}
      >
        <div className={styles.userName}>{user?.name}</div>
        <div className={styles.userRole}>{user?.role.name} · My account</div>
      </NavLink>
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
          <img src={BRAND.logo} alt={BRAND.name} className={styles.logo} />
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
            <img src={BRAND.logo} alt={BRAND.name} className={styles.logo} />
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
          <div className={styles.topbarRight}>
            {missingProject ? null : <GlobalSearch />}
            <ThemeToggle />
          </div>
        </header>
        <main className={styles.main}>
          {missingProject && !allowWithoutProject ? (
            <EmptyState
              title="Create a project first"
              description={
                hasRole("mc")
                  ? "Add the site name, building number, and address. Deliveries, billing, and the rest of the portal start from that project."
                  : "The owner has not created a project yet. Ask them to add the first site, then sign in again."
              }
              action={
                hasRole("mc") ? (
                  <Button onClick={() => navigate("/settings")}>Create project</Button>
                ) : undefined
              }
            />
          ) : (
            <Outlet />
          )}
        </main>
      </div>
    </div>
  );
}
