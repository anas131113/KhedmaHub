import { useEffect, useState } from "react";
import { UploadCloud } from "lucide-react";
import {
  api,
  company,
  me,
  session,
  toast,
  useAction,
  useGet,
  type Profile,
} from "./api";
import { Field, values, State } from "./ui";
export function completion(p: Profile) {
  const fields = company
    ? [p.companyName, p.description, p.hasLogo]
    : [p.firstName, p.lastName, p.bio, p.hasPhoto, p.hasCv];
  fields.push(p.phone, p.location);
  return Math.round((100 * fields.filter(Boolean).length) / fields.length);
}
export function Media({
  id,
  kind,
  optional = false,
}: {
  id: number;
  kind: "cv" | "photo" | "logo";
  optional?: boolean;
}) {
  const [url, set] = useState(""),
    [error, fail] = useState("");
  useEffect(() => {
    const controller = new AbortController();
    let object = "";
    api<Blob>(
      (kind === "logo" ? "company" : "candidate") +
        "-profile/" +
        id +
        "/" +
        kind,
      "GET",
      undefined,
      controller.signal,
      true,
    )
      .then((file) => {
        if (!controller.signal.aborted) {
          object = URL.createObjectURL(file);
          set(object);
        }
      })
      .catch((e) => {
        if (!controller.signal.aborted) fail(e.message);
      });
    return () => {
      controller.abort();
      if (object) URL.revokeObjectURL(object);
    };
  }, [id, kind]);
  if (error) return optional ? null : <p>{error}</p>;
  if (!url) return <small>Chargement…</small>;
  return kind === "cv" ? (
    <div className="stack">
      <a className="btn soft" download="cv.pdf" href={url}>
        Télécharger le CV
      </a>
      <iframe title="Aperçu du CV" src={url} width="100%" height="540" />
    </div>
  ) : (
    <img
      alt={kind === "photo" ? "Photo" : "Logo"}
      src={url}
      width={optional ? 48 : 100}
      height={optional ? 48 : 100}
      style={{ objectFit: "cover", borderRadius: "25%" }}
    />
  );
}
function Upload({ p, cv }: { p: Profile; cv: boolean }) {
  const action = useAction(),
    [version, refresh] = useState(0),
    kind = cv ? "cv" : company ? "logo" : "photo",
    exists = cv ? p.hasCv : company ? p.hasLogo : p.hasPhoto;
  function upload(file?: File) {
    if (!file || action.isPending) return;
    action.mutate(async () => {
      if (!file.size || file.size > (cv ? 5 : 2) * 1024 * 1024)
        throw Error("Fichier vide ou trop volumineux.");
      if (cv) {
        if (
          file.type !== "application/pdf" ||
          (await file.slice(0, 5).text()) !== "%PDF-"
        )
          throw Error("Sélectionnez un PDF.");
      } else {
        if (!["image/jpeg", "image/png", "image/webp"].includes(file.type))
          throw Error("Format image invalide.");
        const img = await createImageBitmap(file);
        const size = Math.max(img.width, img.height);
        img.close();
        if (size > 2000) throw Error("Maximum 2 000 × 2 000 pixels.");
      }
      const data = new FormData();
      data.append("file", file);
      await api(me + "/" + kind, "POST", data);
      refresh((v) => v + 1);
      toast("Fichier enregistré");
    });
  }
  return (
    <div className="box stack">
      <label
        onDragOver={(e) => e.preventDefault()}
        onDrop={(e) => {
          e.preventDefault();
          upload(e.dataTransfer.files[0]);
        }}
        style={{ border: "2px dashed #bbb9f3", padding: 20, borderRadius: 14 }}
      >
        <UploadCloud />
        {action.isPending
          ? "Envoi en cours…"
          : (exists ? "Remplacer" : "Ajouter") + " · " + (cv ? "CV" : kind)}
        <small>
          Déposez un fichier ici ou cliquez pour choisir.{" "}
          {cv
            ? "PDF, 5 Mo maximum"
            : "JPEG, PNG ou WebP, 2 Mo et 2 000 × 2 000 px maximum"}
        </small>
        <input
          type="file"
          disabled={action.isPending}
          accept={cv ? "application/pdf" : "image/jpeg,image/png,image/webp"}
          onChange={(e) => {
            upload(e.target.files?.[0]);
            e.target.value = "";
          }}
        />
      </label>
      {exists && <Media key={version} id={p.id} kind={kind} />}
    </div>
  );
}
export function ProfilePage({ cv = false }: { cv?: boolean }) {
  const q = useGet<Profile>(me),
    p = q.data,
    action = useAction();
  return (
    <State q={q}>
      {p && (
        <div className="stack">
          <h1>
            {cv ? "Mon CV" : company ? "Profil entreprise" : "Mon profil"}
          </h1>
          {!cv && (
            <>
              <p>
                {session?.username} · Profil complété à {completion(p)} %
              </p>
              <progress max="100" value={completion(p)} />
            </>
          )}
          <Upload p={p} cv={cv} />
          {!cv && (
            <form
              className="box stack"
              onSubmit={(e) => {
                e.preventDefault();
                const data = values(e.currentTarget);
                action.mutate(async () => {
                  await api(
                    me,
                    "PATCH",
                    Object.fromEntries(
                      Object.entries(data).map(([k, v]) => [k, v || null]),
                    ),
                  );
                  toast("Profil mis à jour");
                });
              }}
            >
              {company ? (
                <Field
                  name="companyName"
                  label="Nom de l’entreprise"
                  value={p.companyName}
                />
              ) : (
                <div className="grid">
                  <Field name="firstName" label="Prénom" value={p.firstName} />
                  <Field name="lastName" label="Nom" value={p.lastName} />
                </div>
              )}
              <Field
                name={company ? "description" : "bio"}
                label={company ? "Présentation" : "Biographie"}
                type="area"
                required={false}
                max={company ? 5000 : 2000}
                value={company ? p.description : p.bio}
              />
              <div className="grid">
                <Field
                  name="phone"
                  label="Téléphone"
                  type="tel"
                  max={25}
                  required={false}
                  value={p.phone}
                />
                <Field
                  name="location"
                  label="Localisation"
                  required={false}
                  value={p.location}
                />
              </div>
              <button disabled={action.isPending}>Enregistrer</button>
            </form>
          )}
        </div>
      )}
    </State>
  );
}
