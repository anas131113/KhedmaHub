import { useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import {
  api,
  company,
  date,
  home,
  toast,
  useAction,
  useGet,
  type Application,
  type Job,
  type Saved,
} from "./api";
import { Media } from "./Profile";
import { State } from "./ui";
import { matches, Card } from "./jobs";
export function recent(a: Application, b: Application) {
  return Date.parse(b.appliedAt) - Date.parse(a.appliedAt);
}
export function Entry({
  a,
  detail = false,
}: {
  a: Application;
  detail?: boolean;
}) {
  const action = useAction(),
    go = useNavigate();
  return (
    <article className="box stack">
      <div className="between">
        <div className="row">
          {company && (
            <>
              <Media id={a.candidateId} kind="photo" optional />
              <strong>{a.candidateName}</strong>
            </>
          )}
          <small>{date(a.appliedAt, true)}</small>
        </div>
        <span className="tag" data-status={a.status}>
          {a.status}
        </span>
      </div>
      <h3>
        <Link to={"/offres/" + a.jobOfferId}>{a.jobOfferTitle} ↗</Link>
      </h3>
      <div className="between">
        {!detail && (
          <Link className="link" to={home + "/candidatures/" + a.id}>
            View application →
          </Link>
        )}
        {company && (
          <>
            <span>{a.candidateHasCv ? "CV available" : "No CV"}</span>
            <button
              disabled={action.isPending}
              onClick={() =>
                action.mutate(async () => {
                  const c = await api<{ id: number }>("conversations", "POST", {
                    candidateId: a.candidateId,
                  });
                  go(home + "/messages/" + c.id);
                })
              }
            >
              Contact applicant
            </button>
          </>
        )}
      </div>
      {company && detail && a.candidateHasCv && (
        <Media kind="cv" id={a.candidateId} />
      )}
    </article>
  );
}
export function Applications() {
  const { id } = useParams(),
    q = useGet<Application[]>("applications", !id),
    one = useGet<Application>("applications/" + id, !!id),
    [search, set] = useState(""),
    [status, filter] = useState("");
  const rows = q.data
    ?.filter(
      (a) =>
        (!status || status === a.status) &&
        matches(a.jobOfferTitle + " " + a.candidateName, search),
    )
    .sort(recent);
  if (id)
    return (
      <State q={one}>
        {one.data && <Entry key={id} a={one.data} detail />}
      </State>
    );
  return (
    <div className="stack">
      <h1>{company ? "Received applications" : "My applications"}</h1>
      <div className="grid">
        <input
          type="search"
          aria-label="Search"
          placeholder={company ? "Name or job title" : "Job title"}
          onChange={(e) => set(e.target.value)}
        />
        <select aria-label="Status" onChange={(e) => filter(e.target.value)}>
          <option value="">All statuses</option>
          {[...new Set(q.data?.map((a) => a.status))].map((s) => (
            <option key={s}>{s}</option>
          ))}
        </select>
      </div>
      <State q={q} empty="No applications yet.">
        {rows?.map((a) => (
          <Entry key={a.id} a={a} />
        ))}
        {!rows?.length && <p>No matches.</p>}
      </State>
    </div>
  );
}
export function Favorites() {
  const q = useGet<Saved[]>("saved-offers"),
    jobs = useGet<Job[]>("job-offers"),
    action = useAction();
  return (
    <div className="stack">
      <h1>Saved jobs</h1>
      <State q={q} empty="Save a job to find it here.">
        {!jobs.data ? (
          <State q={jobs} />
        ) : (
          q.data?.map((s) => {
            const job = jobs.data.find((j) => j.id === s.jobOfferId);
            return job ? (
              <Card job={job} key={s.id} />
            ) : (
              <div className="between box" key={s.id}>
                {s.jobOfferTitle} · Job unavailable
                <button
                  disabled={action.isPending}
                  onClick={() =>
                    action.mutate(async () => {
                      await api("saved-offers/" + s.id, "DELETE");
                      toast("Job removed from saved jobs");
                    })
                  }
                >
                  Remove
                </button>
              </div>
            );
          })
        )}
      </State>
    </div>
  );
}
