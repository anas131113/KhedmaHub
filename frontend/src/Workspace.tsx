import { Link, NavLink, Outlet, useLocation } from "react-router-dom";
import {
  LayoutDashboard,
  Bookmark,
  BriefcaseBusiness,
  Plus,
  Search,
  Files,
  Bell,
  MessagesSquare,
  User,
  FileText,
  LogOut,
  ArrowRight,
} from "lucide-react";
import {
  candidate,
  company,
  home,
  logout,
  me,
  useGet,
  type Profile,
  type Application,
  type Job,
  type Notice,
  type Saved,
} from "./api";
import { Brand, Badge, State } from "./ui";
import { completion } from "./Profile";
import { Entry, recent } from "./Applications";
import { Notifications } from "./Inbox";
import { newest } from "./jobs";
import "./workspace.css";
export function Workspace() {
  const route = useLocation();
  const links: [string, string, typeof User][] = [
    [home, "Tableau de bord", LayoutDashboard],
    company
      ? [home + "/offres", "Mes offres", BriefcaseBusiness]
      : ["/offres", "Explorer les offres", Search],
    company
      ? [home + "/publier", "Publier une offre", Plus]
      : [home + "/favoris", "Offres enregistrées", Bookmark],
    [
      home + "/candidatures",
      company ? "Candidatures reçues" : "Mes candidatures",
      Files,
    ],
    [home + "/messages", "Messages", MessagesSquare],
    [home + "/notifications", "Notifications", Bell],
    [home + "/profil", company ? "Profil entreprise" : "Mon profil", User],
  ];
  if (candidate) links.push([home + "/cv", "Mon CV", FileText]);
  return (
    <div className={"desk " + (company ? "enterprise" : "")}>
      <aside className="stack">
        <Brand />
        <nav className="stack">
          {links.map(([url, label, Icon]) => (
            <NavLink end={url === home} key={url} to={url}>
              <Icon />
              {label}
            </NavLink>
          ))}
        </nav>
        <button className="plain" onClick={() => logout()}>
          <LogOut />
          Déconnexion
        </button>
      </aside>
      <main className="stack">
        <div className="between">
          <span className="eyebrow">
            Espace {company ? "entreprise" : "candidat"}
          </span>
          <Notifications preview key={route.pathname} />
        </div>
        <Outlet />
      </main>
    </div>
  );
}
export function Dashboard() {
  const profile = useGet<Profile>(me),
    p = profile.data,
    jobs = useGet<Job[]>("job-offers"),
    apps = useGet<Application[]>("applications"),
    saved = useGet<Saved[]>("saved-offers", candidate),
    notes = useGet<Notice[]>("notifications");
  const list = jobs.data
    ?.filter((j) => (company ? j.companyId === p?.id : j.status === "approved"))
    .sort(newest);
  const metrics = [
    [
      company ? "Mes offres" : "Favoris",
      company ? list?.length : saved.data?.length,
      company ? "offres" : "favoris",
    ],
    ["Candidatures", apps.data?.length, "candidatures"],
    ["Non lues", notes.data?.filter((n) => !n.isRead).length, "notifications"],
  ];
  return (
    <State q={profile}>
      {p && (
        <div className="stack">
          <div className="welcome stack">
            <h1>{company ? p.companyName : "Bonjour, " + p.firstName}</h1>
            <div className="between">
              <Link to={home + "/profil"}>
                Profil à {completion(p)} % · Compléter ↗
              </Link>
              <Link
                className="btn plain"
                to={company ? home + "/publier" : "/offres"}
              >
                {company ? "Publier une offre" : "Explorer les offres"}
                <ArrowRight />
              </Link>
            </div>
          </div>
          <div className="metrics">
            {metrics.map(([label, value, path]) => (
              <Link key={label} className="stack box" to={home + "/" + path}>
                <small>{label}</small>
                <h2>{value ?? "—"}</h2>
              </Link>
            ))}
          </div>
          {company && list && (
            <div className="box stack">
              <h3>État des offres</h3>
              {["approved", "pending", "rejected"].map((s) => {
                const n = list.filter((j) => j.status === s).length;
                return (
                  <div className="between" key={s}>
                    <Badge status={s} />
                    <progress aria-label={s} value={n} max={list.length || 1} />
                    {n}
                  </div>
                );
              })}
            </div>
          )}
          <div className="grid">
            <section className="stack">
              <h3>Candidatures récentes</h3>
              <State q={apps}>
                {apps.data
                  ?.slice()
                  .sort(recent)
                  .slice(0, 3)
                  .map((a) => (
                    <Entry key={a.id} a={a} />
                  ))}
              </State>
            </section>
            <section className="stack">
              <h3>Offres récentes</h3>
              <State q={jobs}>
                {list?.slice(0, 5).map((j) => (
                  <Link
                    className="box between"
                    key={j.id}
                    to={"/offres/" + j.id}
                  >
                    {j.title}
                    <small>
                      {company ? (
                        <Badge status={j.status} />
                      ) : (
                        j.companyName + " · " + j.location
                      )}
                    </small>
                  </Link>
                ))}
                {!list?.length && <p>Aucune offre.</p>}
              </State>
            </section>
          </div>
        </div>
      )}
    </State>
  );
}
