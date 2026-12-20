import { useEffect, useRef, useState } from "react";
import { Link, NavLink, Outlet } from "react-router-dom";
import {
  Bell,
  Bookmark,
  BriefcaseBusiness,
  CalendarClock,
  ChevronLeft,
  ChevronRight,
  FileCheck2,
  FolderKanban,
  LayoutDashboard,
  LogOut,
  MessagesSquare,
  RefreshCw,
  ShieldAlert,
  Sparkles,
} from "lucide-react";
import { cache, home, logout, session, useGet, type Job } from "./api";
import { Brand } from "./ui";
import "./workspace.css";
import "./admin.css";

export function AdminDenied() {
  return (
    <main className="wrap" style={{ padding: "80px 0" }}>
      <div className="box stack" style={{ maxWidth: 520, margin: "0 auto" }}>
        <div className="row" style={{ color: "#9b1746" }}>
          <ShieldAlert />
          <span className="eyebrow" style={{ color: "#9b1746" }}>
            403 · Access denied
          </span>
        </div>
        <h1>Administrator access required</h1>
        <p>
          Your account ({session?.username}) does not have the{" "}
          <code>ROLE_ADMIN</code> permission needed to open the admin portal.
        </p>
        <div className="row">
          <Link className="btn" to={home}>
            Back to my portal
          </Link>
          <button className="plain" onClick={() => logout()}>
            <LogOut />
            Log out
          </button>
        </div>
      </div>
    </main>
  );
}

export function AdminLayout() {
  const jobs = useGet<Job[]>("job-offers");
  const pendingCount =
    jobs.data?.filter((j) => j.status === "pending").length ?? 0;

  const links: [string, string, typeof LayoutDashboard, number?][] = [
    ["/admin", "Dashboard", LayoutDashboard],
    ["/admin/offers", "Job offers", BriefcaseBusiness, pendingCount],
    ["/admin/categories", "Categories", FolderKanban],
    ["/admin/skills", "Skills", Sparkles],
    ["/admin/applications", "Applications", FileCheck2],
    ["/admin/interviews", "Interviews", CalendarClock],
    ["/admin/notifications", "Notifications", Bell],
    ["/admin/conversations", "Conversations", MessagesSquare],
    ["/admin/saved-offers", "Saved offers", Bookmark],
  ];

  return (
    <div className="desk admin-desk">
      <aside className="stack">
        <Brand />
        <nav className="stack" aria-label="Admin navigation">
          {links.map(([url, label, Icon, badge]) => (
            <NavLink end={url === "/admin"} key={url} to={url}>
              <Icon />
              <span>{label}</span>
              {!!badge && <span className="admin-nav-count">{badge}</span>}
            </NavLink>
          ))}
        </nav>
        <button className="plain" onClick={() => logout()}>
          <LogOut />
          Log out
        </button>
      </aside>
      <main className="stack">
        <header className="between admin-header">
          <div className="row">
            <span className="eyebrow">Admin portal</span>
            <small>{session?.username}</small>
          </div>
          <div className="row">
            {pendingCount > 0 && (
              <Link className="admin-pill" to="/admin/offers?status=pending">
                {pendingCount} pending {pendingCount === 1 ? "offer" : "offers"}
              </Link>
            )}
            <button
              type="button"
              className="plain"
              aria-label="Refresh data"
              onClick={() => cache.invalidateQueries()}
            >
              <RefreshCw />
              Refresh
            </button>
          </div>
        </header>
        <Outlet />
      </main>
    </div>
  );
}

export function ConfirmDialog({
  open,
  title,
  description,
  confirmLabel = "Confirm",
  danger = false,
  busy = false,
  onConfirm,
  onClose,
}: {
  open: boolean;
  title: string;
  description: string;
  confirmLabel?: string;
  danger?: boolean;
  busy?: boolean;
  onConfirm: () => void;
  onClose: () => void;
}) {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    if (open && !el.open) el.showModal();
    if (!open && el.open) el.close();
  }, [open]);

  return (
    <dialog
      ref={ref}
      className="box admin-dialog"
      aria-label={title}
      onClose={onClose}
    >
      <div className="stack">
        <h3>{title}</h3>
        <p>{description}</p>
        <div className="row" style={{ justifyContent: "flex-end" }}>
          <button type="button" className="plain" onClick={onClose}>
            Cancel
          </button>
          <button
            type="button"
            className={danger ? "danger" : "admin-ok"}
            disabled={busy}
            onClick={onConfirm}
          >
            {busy ? "Please wait…" : confirmLabel}
          </button>
        </div>
      </div>
    </dialog>
  );
}

export function usePagination<T>(items: T[] | undefined, pageSize = 8) {
  const [page, setPage] = useState(1);
  const total = items?.length ?? 0;
  const pages = Math.max(1, Math.ceil(total / pageSize));
  const safePage = Math.min(page, pages);
  const start = (safePage - 1) * pageSize;
  const slice = items?.slice(start, start + pageSize) ?? [];
  return {
    page: safePage,
    pages,
    total,
    slice,
    setPage,
    reset: () => setPage(1),
  };
}

export function Pager({
  page,
  pages,
  total,
  onPage,
}: {
  page: number;
  pages: number;
  total: number;
  onPage: (p: number) => void;
}) {
  if (total === 0 || pages <= 1) return null;
  return (
    <div className="admin-pager">
      <small>
        Page {page} of {pages} ({total} total)
      </small>
      <div className="row">
        <button
          type="button"
          className="plain"
          disabled={page <= 1}
          onClick={() => onPage(page - 1)}
        >
          <ChevronLeft />
          Previous
        </button>
        <button
          type="button"
          className="plain"
          disabled={page >= pages}
          onClick={() => onPage(page + 1)}
        >
          Next
          <ChevronRight />
        </button>
      </div>
    </div>
  );
}

export function BarChart({
  title,
  rows,
}: {
  title: string;
  rows: { label: string; value: number; status?: string }[];
}) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  return (
    <section className="box stack">
      <h3>{title}</h3>
      {rows.length === 0 ? (
        <p>No data yet.</p>
      ) : (
        <div className="admin-bars">
          {rows.map((r) => (
            <div className="admin-bar-row" key={r.label}>
              <span>{r.label}</span>
              <div className="admin-bar-track" aria-hidden="true">
                <div
                  className="admin-bar-fill"
                  data-status={r.status}
                  style={{ width: Math.round((r.value / max) * 100) + "%" }}
                />
              </div>
              <strong>{r.value}</strong>
            </div>
          ))}
        </div>
      )}
    </section>
  );
}

export function countBy(items: string[]) {
  const map = new Map<string, number>();
  for (const key of items) {
    const k = key || "Unspecified";
    map.set(k, (map.get(k) ?? 0) + 1);
  }
  return [...map.entries()]
    .map(([label, value]) => ({
      label: label.charAt(0).toUpperCase() + label.slice(1),
      value,
      status: label.toLowerCase(),
    }))
    .sort((a, b) => b.value - a.value);
}

export function toLocalDateTime(iso?: string | null) {
  if (!iso) return "";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return "";
  const pad = (n: number) => String(n).padStart(2, "0");
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

export function toIsoString(local: string) {
  const d = new Date(local);
  return Number.isNaN(d.getTime()) ? local : d.toISOString();
}
