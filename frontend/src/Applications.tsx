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
            Voir la candidature →
          </Link>
        )}
        {company && (
          <>
            <span>{a.candidateHasCv ? "CV disponible" : "Sans CV"}</span>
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
              Contacter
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
      <h1>{company ? "Candidatures reçues" : "Mes candidatures"}</h1>
      <div className="grid">
        <input
          type="search"
          aria-label="Rechercher"
          placeholder={company ? "Nom ou poste" : "Poste"}
          onChange={(e) => set(e.target.value)}
        />
        <select aria-label="Statut" onChange={(e) => filter(e.target.value)}>
          <option value="">Tous les statuts</option>
          {[...new Set(q.data?.map((a) => a.status))].map((s) => (
            <option key={s}>{s}</option>
          ))}
        </select>
      </div>
      <State q={q} empty="Aucune candidature pour le moment.">
        {rows?.map((a) => (
          <Entry key={a.id} a={a} />
        ))}
        {!rows?.length && <p>Aucune correspondance.</p>}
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
      <h1>Offres enregistrées</h1>
      <State q={q} empty="Enregistrez une offre pour la retrouver ici.">
        {!jobs.data ? (
          <State q={jobs} />
        ) : (
          q.data?.map((s) => {
            const job = jobs.data.find((j) => j.id === s.jobOfferId);
            return job ? (
              <Card job={job} key={s.id} />
            ) : (
              <div className="between box" key={s.id}>
                {s.jobOfferTitle} · Offre indisponible
                <button
                  disabled={action.isPending}
                  onClick={() =>
                    action.mutate(async () => {
                      await api("saved-offers/" + s.id, "DELETE");
                      toast("Offre retirée");
                    })
                  }
                >
                  Retirer
                </button>
              </div>
            );
          })
        )}
      </State>
    </div>
  );
}
