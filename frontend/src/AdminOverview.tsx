import { useState } from "react";
import { Link, useParams, useSearchParams } from "react-router-dom";
import { ArrowLeft, ArrowRight, Check, X } from "lucide-react";
import {
  api,
  date,
  toast,
  useAction,
  useGet,
  type Application,
  type Interview,
  type Item,
  type Job,
} from "./api";
import { Badge, State } from "./ui";
import { matches, newest } from "./jobs";
import {
  BarChart,
  ConfirmDialog,
  Pager,
  countBy,
  usePagination,
} from "./AdminLayout";

export function AdminDashboard() {
  const jobs = useGet<Job[]>("job-offers");
  const apps = useGet<Application[]>("applications");
  const interviews = useGet<Interview[]>("interviews");
  const categories = useGet<Item[]>("categories");
  const skills = useGet<Item[]>("skills");

  const offerList = jobs.data ?? [];
  const pendingOffers = offerList
    .filter((j) => j.status === "pending")
    .sort(newest);
  const approvedCount = offerList.filter((j) => j.status === "approved").length;
  const rejectedCount = offerList.filter((j) => j.status === "rejected").length;

  const action = useAction();
  const [confirm, setConfirm] = useState<{
    job: Job;
    decision: "approve" | "reject";
  } | null>(null);

  const metrics: [string, number | undefined, string, string[]?][] = [
    [
      "Job offers",
      jobs.data?.length,
      "/admin/offers",
      jobs.data
        ? [
            `${pendingOffers.length} pending`,
            `${approvedCount} approved`,
            `${rejectedCount} rejected`,
          ]
        : undefined,
    ],
    ["Applications", apps.data?.length, "/admin/applications"],
    ["Interviews", interviews.data?.length, "/admin/interviews"],
    ["Categories", categories.data?.length, "/admin/categories"],
    ["Skills", skills.data?.length, "/admin/skills"],
  ];

  const offerStatusRows = [
    { label: "Pending", value: pendingOffers.length, status: "pending" },
    { label: "Approved", value: approvedCount, status: "approved" },
    { label: "Rejected", value: rejectedCount, status: "rejected" },
  ];

  const appStatusRows = countBy((apps.data ?? []).map((a) => a.status));
  const categoryRows = countBy(
    offerList.map((j) => j.categoryName || "Uncategorized"),
  );
  const contractRows = countBy(offerList.map((j) => j.contractType));

  return (
    <div className="stack">
      <div className="welcome stack">
        <h1>Administration dashboard</h1>
        <p style={{ color: "#e0e7ff" }}>
          Overview of job offers, applications, and platform activity.
        </p>
        <div className="row">
          <Link className="btn plain" to="/admin/offers?status=pending">
            Review pending offers
            <ArrowRight />
          </Link>
          <Link className="btn plain" to="/admin/interviews">
            Schedule interview
          </Link>
          <Link className="btn plain" to="/admin/categories">
            Manage categories
          </Link>
        </div>
      </div>

      <div className="admin-metrics">
        {metrics.map(([label, value, to, sub]) => (
          <Link key={label} className="box stack" to={to}>
            <small>{label}</small>
            <h2>{value ?? "—"}</h2>
            {sub && (
              <div className="admin-metric-sub">
                {sub.map((part) => (
                  <span key={part}>{part}</span>
                ))}
              </div>
            )}
          </Link>
        ))}
      </div>

      <div className="grid">
        <State q={jobs}>
          <BarChart title="Job offers by status" rows={offerStatusRows} />
        </State>
        <State q={apps}>
          <BarChart title="Applications by status" rows={appStatusRows} />
        </State>
      </div>

      <div className="grid">
        <State q={jobs}>
          <BarChart title="Offers by category" rows={categoryRows} />
        </State>
        <State q={jobs}>
          <BarChart title="Offers by contract type" rows={contractRows} />
        </State>
      </div>

      <section className="box stack">
        <div className="between">
          <h3>Latest pending job offers</h3>
          <Link className="link" to="/admin/offers?status=pending">
            View all →
          </Link>
        </div>
        <State q={jobs}>
          {pendingOffers.length === 0 ? (
            <p>All caught up — no pending job offers to review.</p>
          ) : (
            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Title</th>
                    <th>Company</th>
                    <th>Location</th>
                    <th>Created</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {pendingOffers.slice(0, 5).map((j) => (
                    <tr key={j.id}>
                      <td>
                        <Link to={"/admin/offers/" + j.id}>{j.title}</Link>
                      </td>
                      <td>{j.companyName}</td>
                      <td>{j.location}</td>
                      <td>{date(j.createdAt)}</td>
                      <td>
                        <div className="row">
                          <button
                            type="button"
                            className="admin-ok"
                            disabled={action.isPending}
                            onClick={() =>
                              setConfirm({ job: j, decision: "approve" })
                            }
                          >
                            <Check />
                            Approve
                          </button>
                          <button
                            type="button"
                            className="admin-danger-soft"
                            disabled={action.isPending}
                            onClick={() =>
                              setConfirm({ job: j, decision: "reject" })
                            }
                          >
                            <X />
                            Reject
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </State>
      </section>

      <ConfirmDialog
        open={!!confirm}
        title={
          confirm?.decision === "approve"
            ? `Approve “${confirm.job.title}”?`
            : `Reject “${confirm?.job.title}”?`
        }
        description={
          confirm?.decision === "approve"
            ? "This offer will become publicly visible to candidates and the company will be notified."
            : "This offer will stay hidden from candidates and the company will be notified."
        }
        confirmLabel={
          confirm?.decision === "approve" ? "Approve offer" : "Reject offer"
        }
        danger={confirm?.decision === "reject"}
        busy={action.isPending}
        onClose={() => setConfirm(null)}
        onConfirm={() => {
          if (!confirm) return;
          const { job, decision } = confirm;
          setConfirm(null);
          action.mutate(async () => {
            await api(`job-offers/${job.id}/${decision}`, "POST");
            toast(
              decision === "approve"
                ? "Job offer approved."
                : "Job offer rejected.",
            );
          });
        }}
      />
    </div>
  );
}

export function AdminOffers() {
  const { id } = useParams();
  const [params, setParams] = useSearchParams();
  const statusFilter = params.get("status") || "";
  const [search, setSearch] = useState("");
  const action = useAction();
  const [confirm, setConfirm] = useState<{
    job: Job;
    decision: "approve" | "reject";
  } | null>(null);

  const list = useGet<Job[]>("job-offers", !id);
  const one = useGet<Job>("job-offers/" + id, !!id);

  const filtered = (list.data ?? [])
    .filter(
      (j) =>
        (!statusFilter || j.status === statusFilter) &&
        matches(
          `${j.title} ${j.companyName} ${j.location} ${j.categoryName || ""} ${j.contractType}`,
          search,
        ),
    )
    .sort(newest);

  const pager = usePagination(filtered, 8);

  if (id) {
    const j = one.data;
    return (
      <div className="stack">
        <Link className="row link" to="/admin/offers">
          <ArrowLeft />
          Back to job offers
        </Link>
        <State q={one}>
          {j && (
            <article className="box stack">
              <div className="between">
                <div className="stack" style={{ gap: 6 }}>
                  <div className="row">
                    <Badge status={j.status} />
                    <span className="tag">{j.contractType}</span>
                    {j.categoryName && (
                      <span className="tag">{j.categoryName}</span>
                    )}
                  </div>
                  <h1>{j.title}</h1>
                  <p>
                    {j.companyName} · {j.location} · Posted{" "}
                    {date(j.createdAt, true)}
                  </p>
                </div>
                <div className="row">
                  {j.status === "pending" ? (
                    <>
                      <button
                        type="button"
                        className="admin-ok"
                        disabled={action.isPending}
                        onClick={() =>
                          setConfirm({ job: j, decision: "approve" })
                        }
                      >
                        <Check />
                        Approve
                      </button>
                      <button
                        type="button"
                        className="danger"
                        disabled={action.isPending}
                        onClick={() =>
                          setConfirm({ job: j, decision: "reject" })
                        }
                      >
                        <X />
                        Reject
                      </button>
                    </>
                  ) : (
                    <span className="admin-muted">
                      {j.status === "approved"
                        ? "Decision finalized · Approved"
                        : "Decision finalized · Rejected"}
                    </span>
                  )}
                </div>
              </div>
              {j.salary && (
                <p>
                  <strong>Salary:</strong> {j.salary}
                </p>
              )}
              <div className="admin-desc">{j.description}</div>
              {j.skillNames.length > 0 && (
                <div className="row">
                  {j.skillNames.map((s) => (
                    <span className="tag" key={s}>
                      {s}
                    </span>
                  ))}
                </div>
              )}
              <small>
                Moderation rule: only companies can edit or delete their job
                offers. Editing an approved offer resets its status to pending.
              </small>
            </article>
          )}
        </State>
        <ConfirmDialog
          open={!!confirm}
          title={
            confirm?.decision === "approve"
              ? `Approve “${confirm.job.title}”?`
              : `Reject “${confirm?.job.title}”?`
          }
          description={
            confirm?.decision === "approve"
              ? "This offer will become publicly visible and the company will be notified."
              : "This offer will remain hidden from candidates and the company will be notified."
          }
          confirmLabel={
            confirm?.decision === "approve" ? "Approve offer" : "Reject offer"
          }
          danger={confirm?.decision === "reject"}
          busy={action.isPending}
          onClose={() => setConfirm(null)}
          onConfirm={() => {
            if (!confirm) return;
            const { job, decision } = confirm;
            setConfirm(null);
            action.mutate(async () => {
              await api(`job-offers/${job.id}/${decision}`, "POST");
              toast(
                decision === "approve"
                  ? "Job offer approved."
                  : "Job offer rejected.",
              );
            });
          }}
        />
      </div>
    );
  }

  return (
    <div className="stack">
      <div className="between">
        <h1>Job offer moderation</h1>
        <small>{filtered.length} offers</small>
      </div>
      <div className="admin-filters">
        <input
          type="search"
          aria-label="Search job offers"
          placeholder="Search title, company, city, or category…"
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
            const next = e.target.value;
            setParams(next ? { status: next } : {});
            pager.reset();
          }}
        >
          <option value="">All statuses</option>
          <option value="pending">Pending</option>
          <option value="approved">Approved</option>
          <option value="rejected">Rejected</option>
        </select>
      </div>
      <State q={list} empty="No job offers yet.">
        <div className="box stack">
          {filtered.length === 0 ? (
            <p>No job offers match your filters.</p>
          ) : (
            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Title</th>
                    <th>Company</th>
                    <th>Category</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {pager.slice.map((j) => (
                    <tr key={j.id}>
                      <td>
                        <Link to={"/admin/offers/" + j.id}>{j.title}</Link>
                        <div>
                          <small>
                            {j.location} · {j.contractType}
                          </small>
                        </div>
                      </td>
                      <td>{j.companyName}</td>
                      <td>{j.categoryName || "—"}</td>
                      <td>
                        <Badge status={j.status} />
                      </td>
                      <td>{date(j.createdAt)}</td>
                      <td>
                        <div className="row">
                          <Link
                            className="btn plain"
                            to={"/admin/offers/" + j.id}
                          >
                            View
                          </Link>
                          {j.status === "pending" ? (
                            <>
                              <button
                                type="button"
                                className="admin-ok"
                                disabled={action.isPending}
                                onClick={() =>
                                  setConfirm({ job: j, decision: "approve" })
                                }
                              >
                                Approve
                              </button>
                              <button
                                type="button"
                                className="admin-danger-soft"
                                disabled={action.isPending}
                                onClick={() =>
                                  setConfirm({ job: j, decision: "reject" })
                                }
                              >
                                Reject
                              </button>
                            </>
                          ) : (
                            <span className="admin-muted">Reviewed</span>
                          )}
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
        open={!!confirm}
        title={
          confirm?.decision === "approve"
            ? `Approve “${confirm.job.title}”?`
            : `Reject “${confirm?.job.title}”?`
        }
        description={
          confirm?.decision === "approve"
            ? "This offer will become publicly visible to candidates and the company will be notified."
            : "This offer will stay hidden from candidates and the company will be notified."
        }
        confirmLabel={
          confirm?.decision === "approve" ? "Approve offer" : "Reject offer"
        }
        danger={confirm?.decision === "reject"}
        busy={action.isPending}
        onClose={() => setConfirm(null)}
        onConfirm={() => {
          if (!confirm) return;
          const { job, decision } = confirm;
          setConfirm(null);
          action.mutate(async () => {
            await api(`job-offers/${job.id}/${decision}`, "POST");
            toast(
              decision === "approve"
                ? "Job offer approved."
                : "Job offer rejected.",
            );
          });
        }}
      />
    </div>
  );
}
