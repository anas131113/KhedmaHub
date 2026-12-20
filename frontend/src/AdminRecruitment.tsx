import { useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { ArrowLeft, CalendarDays, List, Plus, Trash2 } from "lucide-react";
import {
  api,
  date,
  toast,
  useAction,
  useGet,
  type Application,
  type Interview,
  type Job,
} from "./api";
import { Badge, Field, State, values } from "./ui";
import { Media } from "./Profile";
import { matches } from "./jobs";
import {
  ConfirmDialog,
  Pager,
  toIsoString,
  toLocalDateTime,
  usePagination,
} from "./AdminLayout";

const APPLICATION_STATUSES = ["pending", "reviewed", "accepted", "rejected"];
const INTERVIEW_STATUSES = ["scheduled", "completed", "cancelled"];

function ApplicationEditor({
  app,
  jobs,
  candidates,
  onSaved,
}: {
  app?: Application;
  jobs: Job[];
  candidates: { id: number; name: string }[];
  onSaved?: () => void;
}) {
  const action = useAction();
  const [status, setStatus] = useState(app?.status || "pending");
  const isNew = !app;

  return (
    <form
      className="box stack"
      onSubmit={(e) => {
        e.preventDefault();
        const data = values(e.currentTarget);
        const candidateId = Number(data.candidateId);
        const jobOfferId = Number(data.jobOfferId);
        if (!Number.isInteger(candidateId) || candidateId <= 0) {
          toast("Enter a valid integer candidate ID.");
          return;
        }
        if (!Number.isInteger(jobOfferId) || jobOfferId <= 0) {
          toast("Select a valid job offer.");
          return;
        }
        const payload = {
          candidateId,
          jobOfferId,
          status: status.trim() || "pending",
          appliedAt: data.appliedAt
            ? toIsoString(data.appliedAt)
            : new Date().toISOString(),
        };
        action.mutate(async () => {
          await api(
            isNew ? "applications" : "applications/" + app.id,
            isNew ? "POST" : "PATCH",
            payload,
          );
          toast(isNew ? "Application created." : "Application updated.");
          onSaved?.();
        });
      }}
    >
      <h3>{isNew ? "Create application" : "Edit application"}</h3>
      <div className="grid">
        <label>
          Candidate ID
          <input
            type="number"
            name="candidateId"
            min={1}
            step={1}
            list="known-candidates"
            defaultValue={app?.candidateId ?? ""}
            required
          />
          <datalist id="known-candidates">
            {candidates.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </datalist>
        </label>
        <label>
          Job offer
          <select
            name="jobOfferId"
            defaultValue={app?.jobOfferId ?? ""}
            required
          >
            <option value="">Select job offer…</option>
            {jobs.map((j) => (
              <option key={j.id} value={j.id}>
                #{j.id} · {j.title} ({j.companyName})
              </option>
            ))}
          </select>
        </label>
      </div>
      <div className="grid">
        <label>
          Status
          <input
            name="status"
            list="application-statuses"
            value={status}
            onChange={(e) => setStatus(e.target.value)}
            maxLength={255}
            required
          />
          <datalist id="application-statuses">
            {APPLICATION_STATUSES.map((s) => (
              <option key={s} value={s} />
            ))}
          </datalist>
        </label>
        <label>
          Applied at
          <input
            type="datetime-local"
            name="appliedAt"
            defaultValue={toLocalDateTime(
              app?.appliedAt ?? new Date().toISOString(),
            )}
            required
          />
        </label>
      </div>
      <button type="submit" disabled={action.isPending}>
        {action.isPending
          ? "Saving…"
          : isNew
            ? "Create application"
            : "Save changes"}
      </button>
    </form>
  );
}

export function AdminApplications() {
  const { id } = useParams();
  const go = useNavigate();
  const apps = useGet<Application[]>("applications", !id);
  const one = useGet<Application>("applications/" + id, !!id);
  const jobs = useGet<Job[]>("job-offers");
  const action = useAction();

  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("");
  const [offerFilter, setOfferFilter] = useState("");
  const [showCreate, setShowCreate] = useState(false);
  const [delTarget, setDelTarget] = useState<Application | null>(null);

  const knownCandidates = [
    ...new Map(
      (apps.data ?? (one.data ? [one.data] : [])).map((a) => [
        a.candidateId,
        { id: a.candidateId, name: a.candidateName },
      ]),
    ).values(),
  ];

  const statuses = [
    ...new Set([
      ...APPLICATION_STATUSES,
      ...(apps.data?.map((a) => a.status) ?? []),
    ]),
  ];

  const filtered = (apps.data ?? [])
    .filter(
      (a) =>
        (!statusFilter || a.status === statusFilter) &&
        (!offerFilter || String(a.jobOfferId) === offerFilter) &&
        matches(`${a.candidateName} ${a.jobOfferTitle} ${a.status}`, search),
    )
    .sort((a, b) => Date.parse(b.appliedAt) - Date.parse(a.appliedAt));

  const pager = usePagination(filtered, 8);

  if (id) {
    const a = one.data;
    return (
      <div className="stack">
        <Link className="row link" to="/admin/applications">
          <ArrowLeft />
          Back to applications
        </Link>
        <State q={one}>
          {a && (
            <>
              <article className="box stack">
                <div className="between">
                  <div className="row">
                    <Media id={a.candidateId} kind="photo" optional />
                    <div className="stack" style={{ gap: 4 }}>
                      <h1>{a.candidateName}</h1>
                      <small>Applied {date(a.appliedAt, true)}</small>
                    </div>
                  </div>
                  <div className="row">
                    <Badge status={a.status} />
                    <button
                      type="button"
                      className="admin-danger-soft"
                      disabled={action.isPending}
                      onClick={() => setDelTarget(a)}
                    >
                      <Trash2 />
                      Delete
                    </button>
                  </div>
                </div>
                <p>
                  <strong>Job offer:</strong>{" "}
                  <Link className="link" to={"/admin/offers/" + a.jobOfferId}>
                    {a.jobOfferTitle} ↗
                  </Link>
                </p>
                {a.candidateHasCv ? (
                  <div className="stack">
                    <h3>Candidate CV</h3>
                    <Media id={a.candidateId} kind="cv" />
                  </div>
                ) : (
                  <p>No CV uploaded by this candidate.</p>
                )}
              </article>

              {jobs.data && (
                <ApplicationEditor
                  key={a.id + a.status + a.appliedAt}
                  app={a}
                  jobs={jobs.data}
                  candidates={knownCandidates}
                />
              )}
            </>
          )}
        </State>
        <ConfirmDialog
          open={!!delTarget}
          title="Delete this application?"
          description="Applications linked to an interview cannot be deleted (409 Conflict)."
          confirmLabel="Delete"
          danger
          busy={action.isPending}
          onClose={() => setDelTarget(null)}
          onConfirm={() => {
            if (!delTarget) return;
            const target = delTarget;
            setDelTarget(null);
            action.mutate(async () => {
              await api("applications/" + target.id, "DELETE");
              toast("Application deleted.");
              go("/admin/applications");
            });
          }}
        />
      </div>
    );
  }

  return (
    <div className="stack">
      <div className="between">
        <h1>Applications</h1>
        <button
          type="button"
          className={showCreate ? "plain" : ""}
          onClick={() => setShowCreate(!showCreate)}
        >
          <Plus />
          {showCreate ? "Hide form" : "New application"}
        </button>
      </div>

      {showCreate && jobs.data && (
        <ApplicationEditor
          jobs={jobs.data}
          candidates={knownCandidates}
          onSaved={() => setShowCreate(false)}
        />
      )}

      <div className="admin-filters">
        <input
          type="search"
          aria-label="Search applications"
          placeholder="Search candidate, offer, or status…"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            pager.reset();
          }}
        />
        <select
          aria-label="Filter by offer"
          value={offerFilter}
          onChange={(e) => {
            setOfferFilter(e.target.value);
            pager.reset();
          }}
        >
          <option value="">All offers</option>
          {(jobs.data ?? []).map((j) => (
            <option key={j.id} value={j.id}>
              {j.title}
            </option>
          ))}
        </select>
        <select
          aria-label="Filter by status"
          value={statusFilter}
          onChange={(e) => {
            setStatusFilter(e.target.value);
            pager.reset();
          }}
        >
          <option value="">All statuses</option>
          {statuses.map((s) => (
            <option key={s} value={s}>
              {s}
            </option>
          ))}
        </select>
      </div>

      <State q={apps} empty="No applications yet.">
        <div className="box stack">
          {filtered.length === 0 ? (
            <p>No applications match your filters.</p>
          ) : (
            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Candidate</th>
                    <th>Job offer</th>
                    <th>Applied</th>
                    <th>CV</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {pager.slice.map((a) => (
                    <tr key={a.id}>
                      <td>
                        <strong>{a.candidateName}</strong>
                      </td>
                      <td>
                        <Link to={"/admin/offers/" + a.jobOfferId}>
                          {a.jobOfferTitle}
                        </Link>
                      </td>
                      <td>{date(a.appliedAt, true)}</td>
                      <td>{a.candidateHasCv ? "Available" : "—"}</td>
                      <td>
                        <select
                          aria-label={`Status for ${a.candidateName}`}
                          value={a.status}
                          disabled={action.isPending}
                          style={{ width: "auto", padding: "6px 10px" }}
                          onChange={(e) => {
                            const nextStatus = e.target.value;
                            action.mutate(async () => {
                              await api("applications/" + a.id, "PATCH", {
                                status: nextStatus,
                              });
                              toast("Status updated.");
                            });
                          }}
                        >
                          {[
                            ...new Set([...APPLICATION_STATUSES, a.status]),
                          ].map((s) => (
                            <option key={s} value={s}>
                              {s}
                            </option>
                          ))}
                        </select>
                      </td>
                      <td>
                        <div className="row">
                          <Link
                            className="btn plain"
                            to={"/admin/applications/" + a.id}
                          >
                            View
                          </Link>
                          <button
                            type="button"
                            className="admin-danger-soft"
                            disabled={action.isPending}
                            onClick={() => setDelTarget(a)}
                          >
                            Delete
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          <Pager
            page={pager.page}
            pages={pager.pages}
            total={pager.total}
            onPage={pager.setPage}
          />
        </div>
      </State>

      <ConfirmDialog
        open={!!delTarget}
        title={`Delete application by ${delTarget?.candidateName}?`}
        description="Applications linked to an interview cannot be deleted (409 Conflict)."
        confirmLabel="Delete"
        danger
        busy={action.isPending}
        onClose={() => setDelTarget(null)}
        onConfirm={() => {
          if (!delTarget) return;
          const target = delTarget;
          setDelTarget(null);
          action.mutate(async () => {
            await api("applications/" + target.id, "DELETE");
            toast("Application deleted.");
          });
        }}
      />
    </div>
  );
}

function InterviewEditor({
  interview,
  apps,
  onSaved,
}: {
  interview?: Interview;
  apps: Application[];
  onSaved?: () => void;
}) {
  const action = useAction();
  const isNew = !interview;
  const [status, setStatus] = useState(interview?.status || "scheduled");

  return (
    <form
      className="box stack"
      onSubmit={(e) => {
        e.preventDefault();
        const data = values(e.currentTarget);
        const applicationId = Number(data.applicationId);
        if (!Number.isInteger(applicationId) || applicationId <= 0) {
          toast("Select a valid application.");
          return;
        }
        const payload = {
          applicationId,
          scheduledAt: toIsoString(data.scheduledAt),
          status: status.trim() || "scheduled",
          location: data.location || null,
          notes: data.notes || null,
        };
        action.mutate(async () => {
          await api(
            isNew ? "interviews" : "interviews/" + interview.id,
            isNew ? "POST" : "PATCH",
            payload,
          );
          toast(isNew ? "Interview scheduled." : "Interview updated.");
          onSaved?.();
        });
      }}
    >
      <h3>{isNew ? "Schedule interview" : "Edit interview"}</h3>
      <label>
        Application
        <select
          name="applicationId"
          defaultValue={interview?.applicationId ?? ""}
          required
        >
          <option value="">Select application…</option>
          {apps.map((a) => (
            <option key={a.id} value={a.id}>
              #{a.id} · {a.candidateName} — {a.jobOfferTitle}
            </option>
          ))}
        </select>
      </label>
      <div className="grid">
        <label>
          Scheduled date &amp; time
          <input
            type="datetime-local"
            name="scheduledAt"
            defaultValue={toLocalDateTime(
              interview?.scheduledAt ??
                new Date(Date.now() + 86400000).toISOString(),
            )}
            required
          />
        </label>
        <label>
          Status
          <input
            name="status"
            list="interview-statuses"
            value={status}
            onChange={(e) => setStatus(e.target.value)}
            maxLength={255}
            required
          />
          <datalist id="interview-statuses">
            {INTERVIEW_STATUSES.map((s) => (
              <option key={s} value={s} />
            ))}
          </datalist>
        </label>
        <Field
          name="location"
          label="Location / meeting link"
          value={interview?.location}
          required={false}
        />
      </div>
      <Field
        name="notes"
        label="Notes"
        type="area"
        max={5000}
        value={interview?.notes}
        required={false}
      />
      <button type="submit" disabled={action.isPending}>
        {action.isPending
          ? "Saving…"
          : isNew
            ? "Schedule interview"
            : "Save changes"}
      </button>
    </form>
  );
}

export function AdminInterviews() {
  const { id } = useParams();
  const go = useNavigate();
  const q = useGet<Interview[]>("interviews", !id);
  const one = useGet<Interview>("interviews/" + id, !!id);
  const apps = useGet<Application[]>("applications");
  const action = useAction();

  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("");
  const [view, setView] = useState<"list" | "calendar">("list");
  const [showCreate, setShowCreate] = useState(false);
  const [delTarget, setDelTarget] = useState<Interview | null>(null);

  const statuses = [
    ...new Set([
      ...INTERVIEW_STATUSES,
      ...(q.data?.map((i) => i.status) ?? []),
    ]),
  ];

  const filtered = (q.data ?? [])
    .filter(
      (i) =>
        (!statusFilter || i.status === statusFilter) &&
        matches(
          `${i.candidateName} ${i.jobOfferTitle} ${i.location || ""} ${i.status}`,
          search,
        ),
    )
    .sort((a, b) => Date.parse(a.scheduledAt) - Date.parse(b.scheduledAt));

  const pager = usePagination(filtered, 8);

  const byDay = new Map<string, Interview[]>();
  for (const item of filtered) {
    const key = date(item.scheduledAt);
    byDay.set(key, [...(byDay.get(key) ?? []), item]);
  }

  if (id) {
    const item = one.data;
    return (
      <div className="stack">
        <Link className="row link" to="/admin/interviews">
          <ArrowLeft />
          Back to interviews
        </Link>
        <State q={one}>
          {item && (
            <>
              <article className="box stack">
                <div className="between">
                  <div className="stack" style={{ gap: 4 }}>
                    <Badge status={item.status} />
                    <h1>{item.candidateName}</h1>
                    <p>{item.jobOfferTitle}</p>
                  </div>
                  <button
                    type="button"
                    className="admin-danger-soft"
                    disabled={action.isPending}
                    onClick={() => setDelTarget(item)}
                  >
                    <Trash2 />
                    Delete
                  </button>
                </div>
                <p>
                  <strong>When:</strong> {date(item.scheduledAt, true)}
                </p>
                <p>
                  <strong>Location:</strong> {item.location || "Unspecified"}
                </p>
                {item.notes && (
                  <p className="admin-desc">
                    <strong>Notes:</strong> {item.notes}
                  </p>
                )}
              </article>

              {apps.data && (
                <InterviewEditor
                  key={item.id + item.scheduledAt + item.status}
                  interview={item}
                  apps={apps.data}
                />
              )}
            </>
          )}
        </State>
        <ConfirmDialog
          open={!!delTarget}
          title="Delete this interview?"
          description="This interview record will be permanently removed."
          confirmLabel="Delete"
          danger
          busy={action.isPending}
          onClose={() => setDelTarget(null)}
          onConfirm={() => {
            if (!delTarget) return;
            const target = delTarget;
            setDelTarget(null);
            action.mutate(async () => {
              await api("interviews/" + target.id, "DELETE");
              toast("Interview deleted.");
              go("/admin/interviews");
            });
          }}
        />
      </div>
    );
  }

  return (
    <div className="stack">
      <div className="between">
        <h1>Interviews</h1>
        <div className="row">
          <button
            type="button"
            className={view === "list" ? "soft" : "plain"}
            onClick={() => setView("list")}
          >
            <List />
            List
          </button>
          <button
            type="button"
            className={view === "calendar" ? "soft" : "plain"}
            onClick={() => setView("calendar")}
          >
            <CalendarDays />
            Calendar
          </button>
          <button
            type="button"
            className={showCreate ? "plain" : ""}
            onClick={() => setShowCreate(!showCreate)}
          >
            <Plus />
            {showCreate ? "Hide form" : "Schedule"}
          </button>
        </div>
      </div>

      {showCreate && apps.data && (
        <InterviewEditor
          apps={apps.data}
          onSaved={() => setShowCreate(false)}
        />
      )}

      <div className="admin-filters">
        <input
          type="search"
          aria-label="Search interviews"
          placeholder="Search candidate, offer, or location…"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            pager.reset();
          }}
        />
        <select
          aria-label="Filter by status"
          value={statusFilter}
          onChange={(e) => {
            setStatusFilter(e.target.value);
            pager.reset();
          }}
        >
          <option value="">All statuses</option>
          {statuses.map((s) => (
            <option key={s} value={s}>
              {s}
            </option>
          ))}
        </select>
      </div>

      <State q={q} empty="No interviews scheduled yet.">
        {view === "calendar" ? (
          <div className="admin-cal-grid">
            {[...byDay.entries()].map(([day, items]) => (
              <section className="box stack" key={day}>
                <h3>{day}</h3>
                {items.map((item) => (
                  <div className="stack admin-thread-item" key={item.id}>
                    <div className="between">
                      <Link to={"/admin/interviews/" + item.id}>
                        {item.candidateName}
                      </Link>
                      <Badge status={item.status} />
                    </div>
                    <small>
                      {date(item.scheduledAt, true)} ·{" "}
                      {item.location || "No location"}
                    </small>
                    <small>{item.jobOfferTitle}</small>
                  </div>
                ))}
              </section>
            ))}
            {byDay.size === 0 && <p>No interviews match your filters.</p>}
          </div>
        ) : (
          <div className="box stack">
            {filtered.length === 0 ? (
              <p>No interviews match your filters.</p>
            ) : (
              <div className="admin-table-wrap">
                <table className="admin-table">
                  <thead>
                    <tr>
                      <th>Scheduled</th>
                      <th>Candidate</th>
                      <th>Job offer</th>
                      <th>Location</th>
                      <th>Status</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {pager.slice.map((i) => (
                      <tr key={i.id}>
                        <td>{date(i.scheduledAt, true)}</td>
                        <td>{i.candidateName}</td>
                        <td>{i.jobOfferTitle}</td>
                        <td>{i.location || "—"}</td>
                        <td>
                          <Badge status={i.status} />
                        </td>
                        <td>
                          <div className="row">
                            <Link
                              className="btn plain"
                              to={"/admin/interviews/" + i.id}
                            >
                              View
                            </Link>
                            <button
                              type="button"
                              className="admin-danger-soft"
                              disabled={action.isPending}
                              onClick={() => setDelTarget(i)}
                            >
                              Delete
                            </button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            <Pager
              page={pager.page}
              pages={pager.pages}
              total={pager.total}
              onPage={pager.setPage}
            />
          </div>
        )}
      </State>

      <ConfirmDialog
        open={!!delTarget}
        title={`Delete interview with ${delTarget?.candidateName}?`}
        description="This interview record will be permanently removed."
        confirmLabel="Delete"
        danger
        busy={action.isPending}
        onClose={() => setDelTarget(null)}
        onConfirm={() => {
          if (!delTarget) return;
          const target = delTarget;
          setDelTarget(null);
          action.mutate(async () => {
            await api("interviews/" + target.id, "DELETE");
            toast("Interview deleted.");
          });
        }}
      />
    </div>
  );
}
