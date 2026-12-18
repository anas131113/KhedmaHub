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
          aria-label="Keywords"
          placeholder="Job title, company…"
          defaultValue={params.get("q") || ""}
        />
      </label>
      <label>
        <MapPin />
        <input
          name="lieu"
          aria-label="Location"
          placeholder="City, region"
          defaultValue={params.get("lieu") || ""}
        />
      </label>
      <button>Search</button>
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
        Log in to apply →
      </Link>
    );
  return (
    <div className="row">
      <button
        disabled={!apps.data || applied || action.isPending}
        onClick={() =>
          action.mutate(async () => {
            await api("job-offers/" + job.id + "/apply", "POST");
            toast("Application submitted");
          })
        }
      >
        {applied ? "Application submitted" : "Apply"}
      </button>
      <button
        className="soft"
        disabled={!saves.data || action.isPending}
        aria-pressed={!!saved}
        title={saved ? "Remove from saved jobs" : "Save"}
        onClick={() =>
          action.mutate(async () => {
            if (saved) await api("saved-offers/" + saved.id, "DELETE");
            else await api("saved-offers", "POST", { jobOfferId: job.id });
            toast(saved ? "Removed from saved jobs" : "Job saved");
          })
        }
      >
        <Bookmark fill={saved ? "currentColor" : "none"} />
        {saved ? "Remove" : "Save"}
      </button>
      {(apps.error || saves.error) && (
        <small>Actions are unavailable. Refresh the page.</small>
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
      ? Number(j.salary).toLocaleString("en-GB", {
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
  text.toLocaleLowerCase("en").includes(q.trim().toLocaleLowerCase("en"));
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
          <option value="">All options</option>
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
      <h1>Browse jobs</h1>
      <SearchBar />
      <div className="grid">
        {select(
          "contrat",
          "Contract type",
          [...new Set(all.map((j) => j.contractType))].map((name, id) => ({
            name,
            id,
          })),
        )}
        {select("cat", "Category", cats.data || [])}
        {select("skill", "Skill", skills.data || [])}
      </div>
      {(cats.error || skills.error) && (
        <p>Certains filtres sont indisponibles.</p>
      )}
      <div className="between">
        <strong>{result.length} result(s)</strong>
        <button
          className="plain"
          onClick={() => {
            p.set("sort", get("sort") ? "" : "az");
            set(p);
          }}
        >
          Sort by · {get("sort") ? "A–Z" : "Newest"}
        </button>
        <a href="/offres">Clear filters</a>
      </div>
      <State q={jobs}>
        <div className="grid">
          {result.slice((page - 1) * 9, page * 9).map((job) => (
            <Card key={job.id} job={job} />
          ))}
        </div>
        {!result.length && <p>No jobs match your search.</p>}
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
