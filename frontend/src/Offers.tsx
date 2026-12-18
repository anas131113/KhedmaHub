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
        <h1>My job posts</h1>
        <Link className="btn" to={home + "/publier"}>
          Post a job
        </Link>
      </div>
      <div className="grid">
        <input
          type="search"
          aria-label="Search"
          placeholder="Job title or city"
          onChange={(e) => set(e.target.value)}
        />
        <select aria-label="Status" onChange={(e) => filter(e.target.value)}>
          <option value="">All statuses</option>
          <option value="pending">Pending</option>
          <option value="approved">Approved</option>
          <option value="rejected">Rejected</option>
        </select>
        <button className="plain" onClick={() => sort(!az)}>
          Sort by · {az ? "Job title" : "Date"}
        </button>
      </div>
      <State q={profile}>
        <State q={jobs}>
          <div className="box stack" role="table" aria-label="My job posts">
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
                  <Link to={home + "/modifier/" + j.id}>Edit</Link>
                  <button
                    className="plain"
                    onClick={() => {
                      choose(j);
                      dialog.current?.showModal();
                    }}
                  >
                    Delete
                  </button>
                </div>
              </div>
            ))}
            {!rows?.length && <p>No job posts found.</p>}
          </div>
        </State>
      </State>
      <dialog className="box" ref={dialog} aria-label="Confirm deletion">
        <div className="stack">
          <h3>Delete “{target?.title}”?</h3>
          <p>
            Deletion is permanent. Jobs with applications cannot be deleted.
          </p>
          <div className="row">
            <button className="plain" onClick={() => dialog.current?.close()}>
              Cancel
            </button>
            <button
              className="danger"
              disabled={action.isPending}
              onClick={() => {
                dialog.current?.close();
                action.mutate(async () => {
                  await api("job-offers/" + target!.id, "DELETE");
                  toast("Job deleted");
                });
              }}
            >
              Confirm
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
  if (j && j.companyId !== profile.data.id) return <p>Access denied.</p>;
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
          toast("Job saved");
          go(home + "/offres");
        });
      }}
    >
      <h1>{id ? "Edit job" : "Post a job"}</h1>
      <p>
        {j?.status === "approved"
          ? "Editing this job will hide it until an administrator approves it again."
          : j?.status === "rejected"
            ? "This job will remain rejected after editing."
            : "Your job post will be pending administrator approval."}{" "}
        Only administrators can approve or reject job posts.
      </p>
      <Field name="title" label="Job title" value={j?.title} />
      <Field
        name="description"
        label="Description"
        type="area"
        max={2147483647}
        value={j?.description}
      />
      <div className="grid">
        <Field name="location" label="Location" value={j?.location} />
        <Field
          name="contractType"
          label="Contract type"
          value={j?.contractType}
        />
        <Field
          name="salary"
          label="Salary (TND or free text)"
          required={false}
          value={j?.salary}
        />
      </div>
      <label>
        Category
        <select name="categoryId" defaultValue={j?.categoryId || ""}>
          <option value="">No category</option>
          {categories.data.map((i) => (
            <option key={i.id} value={i.id}>
              {i.name}
            </option>
          ))}
        </select>
      </label>
      <fieldset className="row box">
        <legend>Skills</legend>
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
        {!skills.data.length && "No skills available."}
      </fieldset>
      <button disabled={action.isPending}>Save job</button>
    </form>
  );
}
