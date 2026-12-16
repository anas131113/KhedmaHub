import { lazy, Suspense, useState } from "react";
import { Link, NavLink, Outlet } from "react-router-dom";
import {
  BriefcaseBusiness,
  ArrowRight,
  Menu,
  Building2,
  GraduationCap,
} from "lucide-react";
import { home, session, useGet, type Job, type Item } from "./api";
import { Brand, State } from "./ui";
import { Card, SearchBar, newest } from "./jobs";
import "./public.css";
const Orbit = lazy(() => import("./Orbit"));
export function Art() {
  return (
    <Suspense fallback={<BriefcaseBusiness className="scene" />}>
      <Orbit />
    </Suspense>
  );
}
const candidate = "/inscription?type=candidate",
  enterprise = "/inscription?type=enterprise";
export function Public() {
  const [open, toggle] = useState(false);
  return (
    <>
      <header>
        <div className="wrap between">
          <Brand />
          <button
            className="soft mobile"
            aria-label="Menu"
            aria-expanded={open}
            onClick={() => toggle(!open)}
          >
            <Menu />
          </button>
          <nav
            className={"row " + (open ? "open" : "")}
            onClick={() => toggle(false)}
          >
            <NavLink to="/">Accueil</NavLink>
            <NavLink to="/offres">Offres d’emploi</NavLink>
            {session ? (
              <Link className="btn" to={home}>
                Mon espace
              </Link>
            ) : (
              <>
                <Link to={candidate}>Espace candidat</Link>
                <Link to={enterprise}>Espace entreprise</Link>
                <Link className="login" to="/connexion">
                  Connexion
                </Link>
                <Link className="btn" to="/inscription">
                  Inscription <ArrowRight />
                </Link>
              </>
            )}
          </nav>
        </div>
      </header>
      <main className="public">
        <Outlet />
      </main>
      <footer className="wrap between">
        <Brand />
        <p>Emploi et stages en Tunisie</p>
        <Link to="/offres">Toutes les offres ↗</Link>
      </footer>
    </>
  );
}
export function Landing() {
  const jobs = useGet<Job[]>("job-offers"),
    cats = useGet<Item[]>("categories"),
    approved = (jobs.data || [])
      .filter((j) => j.status === "approved")
      .sort(newest);
  const count = (c: Item) =>
    approved.filter((j) => j.categoryId === c.id).length;
  return (
    <>
      <section className="hero">
        <div className="wrap split">
          <div className="intro stack">
            <div className="row eyebrow">
              <span className="dot" />
              Emploi & stages en Tunisie
            </div>
            <h1>
              Votre talent.
              <br />
              Votre avenir.
              <br />
              <b>Vos opportunités.</b>
            </h1>
            <p>
              Trouvez un emploi ou un stage en Tunisie et échangez directement
              avec les entreprises qui recrutent.
            </p>
            <SearchBar />
            <div className="row">
              {session ? (
                <Link to={home}>Mon espace →</Link>
              ) : (
                <>
                  <Link to={candidate}>Créer mon profil →</Link>
                  <Link className="link" to={enterprise}>
                    Je recrute →
                  </Link>
                </>
              )}
            </div>
          </div>
          <Art />
        </div>
      </section>
      <section className="wrap stack">
        <div className="between">
          <h2>Les dernières offres</h2>
          <Link className="link" to="/offres">
            Tout voir →
          </Link>
        </div>
        <State q={jobs} empty="Aucune offre publiée pour le moment.">
          <div className="grid">
            {approved.slice(0, 3).map((job) => (
              <Card job={job} key={job.id} />
            ))}
          </div>
        </State>
        <h2>Explorer par secteur</h2>
        <State q={cats} empty="Aucune catégorie disponible.">
          <div className="row">
            {cats.data
              ?.slice()
              .sort((a, b) => count(b) - count(a))
              .slice(0, 10)
              .map((c) => (
                <Link
                  className="btn plain"
                  key={c.id}
                  to={"/offres?cat=" + c.id}
                >
                  {c.name} ↗
                </Link>
              ))}
          </div>
        </State>
      </section>
      <section className="wrap stack">
        <h2>Comment ça marche ?</h2>
        <div className="grid">
          {[
            [
              "Créez votre profil",
              "Présentez vos compétences et ajoutez votre CV.",
            ],
            [
              "Ciblez vos recherches",
              "Choisissez une région, un contrat ou une compétence.",
            ],
            [
              "Postulez et échangez",
              "Suivez chaque candidature et répondez aux recruteurs.",
            ],
          ].map(([title, desc], i) => (
            <div className="stack" key={title}>
              <b>0{i + 1} /</b>
              <h3>{title}</h3>
              <p>{desc}</p>
            </div>
          ))}
        </div>
      </section>
      <section className="grid wrap">
        <div className="box stack">
          <GraduationCap />
          <h2>Votre prochain défi</h2>
          <p>
            Gardez vos offres préférées à portée de main et postulez avec votre
            CV à jour.
          </p>
          <Link to="/offres">Découvrir les opportunités →</Link>
        </div>
        <div className="box dark stack">
          <Building2 />
          <h2>Votre prochaine recrue</h2>
          <span>
            Publiez une offre, consultez les CV reçus et contactez les
            candidats.
          </span>
          <Link to={session ? home : enterprise}>
            {session ? "Mon espace" : "Créer un compte entreprise"} →
          </Link>
        </div>
      </section>
    </>
  );
}
