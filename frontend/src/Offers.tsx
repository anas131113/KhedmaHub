import { useRef, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import {
  api,
  home,
  me,
  toast,
  useAction,
  useGet,
  type Profile,
  type Job,
  type Item,
  date,
} from "./api";
import { Badge, Field, State, values } from "./ui";
import { matches, newest } from "./jobs";
export function Manage() {
  const profile = useGet<Profile>(me),
    jobs = useGet<Job[]>("job-offers"),
    [search, set] = useState(""),
    [status, filter] = useState(""),
    [az, sort] = useState(false),
    dialog = useRef<HTMLDialogElement>(null),
    [target, choose] = useState<Job>(),
    action = useAction();
  const rows = jobs.data
    ?.filter(
      (j) =>
        j.companyId === profile.data?.id &&
        matches(j.title + " " + j.location, search) &&
        (!status || j.status === status),
    )
    .sort(az ? (a, b) => a.title.localeCompare(b.title) : newest);
  return (
    <div className="stack">
      <div className="between">
        <h1>Mes offres</h1>
        <Link className="btn" to={home + "/publier"}>
          Publier une offre
        </Link>
      </div>
      <div className="grid">
        <input
          type="search"
          aria-label="Rechercher"
          placeholder="Titre ou ville"
          onChange={(e) => set(e.target.value)}
        />
        <select aria-label="Statut" onChange={(e) => filter(e.target.value)}>
          <option value="">Tous les statuts</option>
          <option value="pending">En attente</option>
          <option value="approved">Approuvées</option>
          <option value="rejected">Refusées</option>
        </select>
        <button className="plain" onClick={() => sort(!az)}>
          Tri · {az ? "Titre" : "Date"}
        </button>
      </div>
      <State q={profile}>
        <State q={jobs}>
          <div className="box stack" role="table" aria-label="Mes offres">
            {rows?.map((j) => (
              <div role="row" className="between" key={j.id}>
                <div role="cell">
                  <Link to={"/offres/" + j.id}>{j.title} ↗</Link>
                  <p>
                    {j.location} · {date(j.createdAt)}
                  </p>
                </div>
                <div role="cell">
                  <Badge status={j.status} />
                </div>
                <div role="cell" className="row">
                  <Link to={home + "/modifier/" + j.id}>Modifier</Link>
                  <button
                    className="plain"
                    onClick={() => {
                      choose(j);
                      dialog.current?.showModal();
                    }}
                  >
                    Supprimer
                  </button>
                </div>
              </div>
            ))}
            {!rows?.length && <p>Aucune offre trouvée.</p>}
          </div>
        </State>
      </State>
      <dialog
        className="box"
        ref={dialog}
        aria-label="Confirmer la suppression"
      >
        <div className="stack">
          <h3>Supprimer « {target?.title} » ?</h3>
          <p>Suppression définitive, impossible si une candidature existe.</p>
          <div className="row">
            <button className="plain" onClick={() => dialog.current?.close()}>
              Annuler
            </button>
            <button
              className="danger"
              disabled={action.isPending}
              onClick={() => {
                dialog.current?.close();
                action.mutate(async () => {
                  await api("job-offers/" + target!.id, "DELETE");
                  toast("Offre supprimée");
                });
              }}
            >
              Confirmer
            </button>
          </div>
        </div>
      </dialog>
    </div>
  );
}
export function Editor() {
  const { id } = useParams(),
    q = useGet<Job>("job-offers/" + id, !!id),
    profile = useGet<Profile>(me),
    categories = useGet<Item[]>("categories"),
    skills = useGet<Item[]>("skills"),
    go = useNavigate(),
    action = useAction(),
    j = q.data;
  if (id && !j) return <State q={q} />;
  if (!profile.data) return <State q={profile} />;
  if (j && j.companyId !== profile.data.id) return <p>Accès refusé.</p>;
  if (!categories.data || !skills.data)
    return <State q={!categories.data ? categories : skills} />;
  return (
    <form
      className="box stack"
      onSubmit={(e) => {
        e.preventDefault();
        const data = values(e.currentTarget),
          ids = new FormData(e.currentTarget).getAll("skillIds").map(Number);
        action.mutate(async () => {
          await api(
            "job-offers" + (id ? "/" + id : ""),
            id ? "PATCH" : "POST",
            {
              ...data,
              categoryId: Number(data.categoryId) || null,
              skillIds: ids,
              salary: data.salary || null,
            },
          );
          toast("Offre enregistrée");
          go(home + "/offres");
        });
      }}
    >
      <h1>{id ? "Modifier l’offre" : "Publier une offre"}</h1>
      <p>
        {j?.status === "approved"
          ? "Cette modification retire votre offre du site jusqu’à une nouvelle approbation."
          : j?.status === "rejected"
            ? "Cette offre restera refusée après modification."
            : "Votre offre sera en attente de validation par un administrateur."}{" "}
        Seuls les administrateurs peuvent approuver ou refuser une offre.
      </p>
      <Field name="title" label="Intitulé du poste" value={j?.title} />
      <Field
        name="description"
        label="Description"
        type="area"
        max={2147483647}
        value={j?.description}
      />
      <div className="grid">
        <Field name="location" label="Lieu" value={j?.location} />
        <Field
          name="contractType"
          label="Type de contrat"
          value={j?.contractType}
        />
        <Field
          name="salary"
          label="Salaire (TND ou texte libre)"
          required={false}
          value={j?.salary}
        />
      </div>
      <label>
        Catégorie
        <select name="categoryId" defaultValue={j?.categoryId || ""}>
          <option value="">Sans catégorie</option>
          {categories.data.map((i) => (
            <option key={i.id} value={i.id}>
              {i.name}
            </option>
          ))}
        </select>
      </label>
      <fieldset className="row box">
        <legend>Compétences</legend>
        {skills.data.map((i) => (
          <label key={i.id} className="row">
            <input
              style={{ width: "auto" }}
              type="checkbox"
              name="skillIds"
              value={i.id}
              defaultChecked={j?.skillIds.includes(i.id)}
            />
            {i.name}
          </label>
        ))}
        {!skills.data.length && "Aucune compétence disponible"}
      </fieldset>
      <button disabled={action.isPending}>Enregistrer l’offre</button>
    </form>
  );
}
