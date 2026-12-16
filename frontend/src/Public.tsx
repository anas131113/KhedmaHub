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
            <NavLink to="/">Home</NavLink>
            <NavLink to="/offres">Jobs</NavLink>
            {session ? (
              <Link className="btn" to={home}>
                My dashboard
              </Link>
            ) : (
              <>
                <Link to={candidate}>Candidate portal</Link>
                <Link to={enterprise}>Employer portal</Link>
                <Link className="login" to="/connexion">
                  Log in
                </Link>
                <Link className="btn" to="/inscription">
                  Sign up <ArrowRight />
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
        <p>Jobs and internships in Tunisia</p>
        <Link to="/offres">All jobs ↗</Link>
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
              Jobs and internships in Tunisia
            </div>
            <h1>
              Your talent.
              <br />
              Your future.
              <br />
              <b>Your next opportunity.</b>
            </h1>
            <p>
              Find jobs and internships in Tunisia and connect directly with
              employers.
            </p>
            <SearchBar />
            <div className="row">
              {session ? (
                <Link to={home}>My dashboard →</Link>
              ) : (
                <>
                  <Link to={candidate}>Create my profile →</Link>
                  <Link className="link" to={enterprise}>
                    I’m hiring →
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
          <h2>Latest jobs</h2>
          <Link className="link" to="/offres">
            View all →
          </Link>
        </div>
        <State q={jobs} empty="No jobs have been posted yet.">
          <div className="grid">
            {approved.slice(0, 3).map((job) => (
              <Card job={job} key={job.id} />
            ))}
          </div>
        </State>
        <h2>Browse by industry</h2>
        <State q={cats} empty="No categories available.">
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
        <h2>How it works</h2>
        <div className="grid">
          {[
            ["Create your profile", "List your skills and upload your CV."],
            [
              "Find the right job",
              "Filter by location, contract type, or skill.",
            ],
            [
              "Apply and stay in touch",
              "Track your applications and reply to recruiters.",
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
          <h2>Find your next role</h2>
          <p>Save jobs you’re interested in and apply with your latest CV.</p>
          <Link to="/offres">Browse jobs →</Link>
        </div>
        <div className="box dark stack">
          <Building2 />
          <h2>Find your next hire</h2>
          <span>Post a job, review CVs, and contact applicants.</span>
          <Link to={session ? home : enterprise}>
            {session ? "My dashboard" : "Create an employer account"} →
          </Link>
        </div>
      </section>
    </>
  );
}
