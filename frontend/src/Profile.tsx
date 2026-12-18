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
  if (!url) return <small>Loading…</small>;
  return kind === "cv" ? (
    <div className="stack">
      <a className="btn soft" download="cv.pdf" href={url}>
        Download CV
      </a>
      <iframe title="CV preview" src={url} width="100%" height="540" />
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
        throw Error("The file is empty or too large.");
      if (cv) {
        if (
          file.type !== "application/pdf" ||
          (await file.slice(0, 5).text()) !== "%PDF-"
        )
          throw Error("Choose a PDF file.");
      } else {
        if (!["image/jpeg", "image/png", "image/webp"].includes(file.type))
          throw Error("Invalid image format.");
        const img = await createImageBitmap(file);
        const size = Math.max(img.width, img.height);
        img.close();
        if (size > 2000)
          throw Error("Maximum image dimensions are 2,000 × 2,000 pixels.");
      }
      const data = new FormData();
      data.append("file", file);
      await api(me + "/" + kind, "POST", data);
      refresh((v) => v + 1);
      toast("File uploaded");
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
          ? "Uploading…"
          : (exists ? "Replace" : "Add") + " · " + (cv ? "CV" : kind)}
        <small>
          Drop a file here or click to browse.{" "}
          {cv
            ? "PDF, up to 5 MB"
            : "JPEG, PNG, or WebP, up to 2 MB and 2,000 × 2,000 px"}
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
          <h1>{cv ? "My CV" : company ? "Company profile" : "My profile"}</h1>
          {!cv && (
            <>
              <p>
                {session?.username} · Profile {completion(p)}% complete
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
                  toast("Profile updated");
                });
              }}
            >
              {company ? (
                <Field
                  name="companyName"
                  label="Company name"
                  value={p.companyName}
                />
              ) : (
                <div className="grid">
                  <Field
                    name="firstName"
                    label="First name"
                    value={p.firstName}
                  />
                  <Field name="lastName" label="Last name" value={p.lastName} />
                </div>
              )}
              <Field
                name={company ? "description" : "bio"}
                label={company ? "About the company" : "Bio"}
                type="area"
                required={false}
                max={company ? 5000 : 2000}
                value={company ? p.description : p.bio}
              />
              <div className="grid">
                <Field
                  name="phone"
                  label="Phone number"
                  type="tel"
                  max={25}
                  required={false}
                  value={p.phone}
                />
                <Field
                  name="location"
                  label="Location"
                  required={false}
                  value={p.location}
                />
              </div>
              <button disabled={action.isPending}>Save</button>
            </form>
          )}
        </div>
      )}
    </State>
  );
}
