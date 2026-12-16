import { Link, useSearchParams, useParams } from "react-router-dom";
import { Bookmark, MapPin, Search } from "lucide-react";
import {
  api,
  useGet,
  useAction,
  candidate,
  company,
  date,
  toast,
  type Job,
  type Item,
  type Application,
  type Saved,
} from "./api";
import { State } from "./ui";
export function SearchBar() {
  const [params] = useSearchParams();
  return (
    <form className="search" action="/offres">
      <label>
        <Search />
        <input
          name="q"
          aria-label="Mots clés"
          placeholder="Métier, entreprise…"
          defaultValue={params.get("q") || ""}
        />
      </label>
      <label>
        <MapPin />
        <input
          name="lieu"
          aria-label="Lieu"
          placeholder="Ville, région"
          defaultValue={params.get("lieu") || ""}
        />
      </label>
      <button>Rechercher</button>
    </form>
  );
}
export function Actions({ job }: { job: Job }) {
  const saves = useGet<Saved[]>("saved-offers", candidate),
    apps = useGet<Application[]>("applications", candidate),
    action = useAction();
  const saved = saves.data?.find((s) => s.jobOfferId === job.id),
    applied = apps.data?.some((a) => a.jobOfferId === job.id);
  if (company) return null;
  if (!candidate)
    return (
      <Link className="link" to="/connexion">
        Se connecter pour postuler →
      </Link>
    );
  return (
    <div className="row">
      <button
        disabled={!apps.data || applied || action.isPending}
        onClick={() =>
          action.mutate(async () => {
            await api("job-offers/" + job.id + "/apply", "POST");
            toast("Candidature envoyée");
          })
        }
      >
        {applied ? "Candidature envoyée" : "Postuler"}
      </button>
      <button
        className="soft"
        disabled={!saves.data || action.isPending}
        aria-pressed={!!saved}
        title={saved ? "Retirer des favoris" : "Enregistrer"}
        onClick={() =>
          action.mutate(async () => {
            if (saved) await api("saved-offers/" + saved.id, "DELETE");
            else await api("saved-offers", "POST", { jobOfferId: job.id });
            toast(saved ? "Retirée des favoris" : "Offre enregistrée");
          })
        }
      >
        <Bookmark fill={saved ? "currentColor" : "none"} />
        {saved ? "Retirer" : "Enregistrer"}
      </button>
      {(apps.error || saves.error) && (
        <small>Actions indisponibles. Actualisez la page.</small>
      )}
    </div>
  );
}
export function Card({
  job: j,
  detail = false,
}: {
  job: Job;
  detail?: boolean;
}) {
  const salary =
    j.salary && /^\d+(\.\d+)?$/.test(j.salary)
      ? Number(j.salary).toLocaleString("fr-TN", {
          style: "currency",
          currency: "TND",
        })
      : j.salary;
  return (
    <article className="box stack">
      <div className="between">
        <div className="row">
          {detail && (
            <img
              width="50"
              height="50"
              alt=""
              src={
                (import.meta.env.VITE_API_URL || "http://localhost:8000") +
                "/api/company-profile/" +
                j.companyId +
                "/logo"
              }
              onError={(e) => (e.currentTarget.hidden = true)}
            />
          )}
          {j.companyName}
        </div>
        <small>{date(j.createdAt)}</small>
      </div>
      <h3>
        <Link to={"/offres/" + j.id}>{j.title}</Link>
      </h3>
      <div className="row">
        <span className="tag">{j.contractType}</span>
        <MapPin />
        {j.location} {salary}
      </div>
      {detail && (
        <>
          <p style={{ whiteSpace: "pre-wrap" }}>{j.description}</p>
          <div className="row">
            {j.categoryName}
            {j.skillNames.map((s) => (
              <span key={s} className="tag">
                {s}
              </span>
            ))}
          </div>
        </>
      )}
      <Actions job={j} />
    </article>
  );
}
export function Detail() {
  const job = useGet<Job>("job-offers/" + useParams().id);
  return <State q={job}>{job.data && <Card detail job={job.data} />}</State>;
}
export const matches = (text: string, q: string) =>
  text.toLocaleLowerCase("fr").includes(q.trim().toLocaleLowerCase("fr"));
export const newest = (a: Job, b: Job) =>
  Date.parse(b.createdAt) - Date.parse(a.createdAt);
export function Jobs() {
  const jobs = useGet<Job[]>("job-offers"),
    cats = useGet<Item[]>("categories"),
    skills = useGet<Item[]>("skills");
  const [p, set] = useSearchParams(),
    get = (k: string) => p.get(k) || "",
    page = Math.max(1, parseInt(get("page")) || 1);
  function select(k: string, label: string, list: Item[]) {
    return (
      <label>
        {label}
        <select
          value={get(k)}
          onChange={(e) => {
            p.set(k, e.target.value);
            p.delete("page");
            set(p);
          }}
        >
          <option value="">Toutes les options</option>
          {list.map((i) => (
            <option key={i.id} value={k === "contrat" ? i.name : i.id}>
              {i.name}
            </option>
          ))}
        </select>
      </label>
    );
  }
  const all = (jobs.data || []).filter((j) => j.status === "approved");
  const result = all
    .filter(
      (j) =>
        matches(
          [j.title, j.description, j.companyName, ...j.skillNames].join(" "),
          get("q"),
        ) &&
        matches(j.location, get("lieu")) &&
        (!get("contrat") || get("contrat") === j.contractType) &&
        (!get("cat") || +get("cat") === j.categoryId) &&
        (!get("skill") || j.skillIds.includes(+get("skill"))),
    )
    .sort(get("sort") ? (a, b) => a.title.localeCompare(b.title) : newest);
  return (
    <div className="stack">
      <h1>Explorer les offres</h1>
      <SearchBar />
      <div className="grid">
        {select(
          "contrat",
          "Contrat",
          [...new Set(all.map((j) => j.contractType))].map((name, id) => ({
            name,
            id,
          })),
        )}
        {select("cat", "Catégorie", cats.data || [])}
        {select("skill", "Compétence", skills.data || [])}
      </div>
      {(cats.error || skills.error) && (
        <p>Certains filtres sont indisponibles.</p>
      )}
      <div className="between">
        <strong>{result.length} résultat(s)</strong>
        <button
          className="plain"
          onClick={() => {
            p.set("sort", get("sort") ? "" : "az");
            set(p);
          }}
        >
          Tri · {get("sort") ? "A–Z" : "Plus récentes"}
        </button>
        <a href="/offres">Effacer les filtres</a>
      </div>
      <State q={jobs}>
        <div className="grid">
          {result.slice((page - 1) * 9, page * 9).map((job) => (
            <Card key={job.id} job={job} />
          ))}
        </div>
        {!result.length && <p>Aucune offre ne correspond à votre recherche.</p>}
        <div className="row">
          {Array.from({ length: Math.ceil(result.length / 9) }, (_, i) => (
            <button
              key={i}
              className={page === i + 1 ? "" : "plain"}
              onClick={() => {
                p.set("page", String(i + 1));
                set(p);
              }}
            >
              {i + 1}
            </button>
          ))}
        </div>
      </State>
    </div>
  );
}
