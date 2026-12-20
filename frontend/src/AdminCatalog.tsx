import { useState } from "react";
import { Pencil, Plus, Trash2, X } from "lucide-react";
import { api, toast, useAction, useGet, type Item, type Job } from "./api";
import { State } from "./ui";
import { matches } from "./jobs";
import { ConfirmDialog, Pager, usePagination } from "./AdminLayout";

export function AdminTaxonomy({ kind }: { kind: "categories" | "skills" }) {
  const isCat = kind === "categories";
  const singular = isCat ? "Category" : "Skill";
  const plural = isCat ? "Categories" : "Skills";

  const q = useGet<Item[]>(kind);
  const jobs = useGet<Job[]>("job-offers");
  const action = useAction();

  const [search, setSearch] = useState("");
  const [newName, setNewName] = useState("");
  const [editing, setEditing] = useState<Item | null>(null);
  const [editName, setEditName] = useState("");
  const [formError, setFormError] = useState("");
  const [target, setTarget] = useState<Item | null>(null);

  const countUsage = (id: number) =>
    (jobs.data ?? []).filter((j) =>
      isCat ? j.categoryId === id : j.skillIds.includes(id),
    ).length;

  const filtered = (q.data ?? [])
    .filter((i) => matches(i.name, search))
    .sort((a, b) => a.name.localeCompare(b.name));

  const pager = usePagination(filtered, 10);

  return (
    <div className="stack">
      <div className="between">
        <h1>{plural}</h1>
        <small>{filtered.length} total</small>
      </div>
      <p>
        {isCat
          ? "Categories linked to existing job offers cannot be deleted (API returns 409 Conflict)."
          : "Deleting a skill automatically detaches it from linked job offers."}
      </p>

      <form
        className="box stack"
        onSubmit={(e) => {
          e.preventDefault();
          const name = newName.trim();
          if (!name) {
            setFormError(`${singular} name cannot be empty.`);
            return;
          }
          setFormError("");
          action.mutate(async () => {
            await api(kind, "POST", { name });
            setNewName("");
            toast(`${singular} created.`);
          });
        }}
      >
        <h3>Add {singular.toLowerCase()}</h3>
        <div className="compose">
          <input
            aria-label={`New ${singular.toLowerCase()} name`}
            placeholder={`e.g. ${isCat ? "Cybersecurity" : "GraphQL"}`}
            maxLength={255}
            value={newName}
            onChange={(e) => setNewName(e.target.value)}
            required
          />
          <button type="submit" disabled={action.isPending}>
            <Plus />
            Add
          </button>
        </div>
        {formError && (
          <p role="alert" style={{ color: "#9b1746" }}>
            {formError}
          </p>
        )}
      </form>

      <input
        type="search"
        aria-label={`Search ${plural.toLowerCase()}`}
        placeholder={`Search ${plural.toLowerCase()}…`}
        value={search}
        onChange={(e) => {
          setSearch(e.target.value);
          pager.reset();
        }}
      />

      <State q={q} empty={`No ${plural.toLowerCase()} yet.`}>
        <div className="box stack">
          {filtered.length === 0 ? (
            <p>No {plural.toLowerCase()} match your search.</p>
          ) : (
            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Used in offers</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {pager.slice.map((item) => {
                    const isEditing = editing?.id === item.id;
                    const usage = countUsage(item.id);
                    return (
                      <tr key={item.id}>
                        <td>
                          {isEditing ? (
                            <form
                              className="row"
                              style={{ flexWrap: "nowrap" }}
                              onSubmit={(e) => {
                                e.preventDefault();
                                const name = editName.trim();
                                if (!name) return;
                                action.mutate(async () => {
                                  await api(`${kind}/${item.id}`, "PATCH", {
                                    name,
                                  });
                                  setEditing(null);
                                  toast(`${singular} updated.`);
                                });
                              }}
                            >
                              <input
                                aria-label="Edit name"
                                value={editName}
                                maxLength={255}
                                onChange={(e) => setEditName(e.target.value)}
                                required
                              />
                              <button
                                type="submit"
                                className="admin-ok"
                                disabled={action.isPending || !editName.trim()}
                              >
                                Save
                              </button>
                              <button
                                type="button"
                                className="plain"
                                aria-label="Cancel edit"
                                onClick={() => setEditing(null)}
                              >
                                <X />
                              </button>
                            </form>
                          ) : (
                            <strong>{item.name}</strong>
                          )}
                        </td>
                        <td>{usage}</td>
                        <td>
                          {!isEditing && (
                            <div className="row">
                              <button
                                type="button"
                                className="plain"
                                onClick={() => {
                                  setEditing(item);
                                  setEditName(item.name);
                                }}
                              >
                                <Pencil />
                                Edit
                              </button>
                              <button
                                type="button"
                                className="admin-danger-soft"
                                disabled={action.isPending}
                                onClick={() => setTarget(item)}
                              >
                                <Trash2 />
                                Delete
                              </button>
                            </div>
                          )}
                        </td>
                      </tr>
                    );
                  })}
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
        open={!!target}
        title={`Delete “${target?.name}”?`}
        description={
          isCat
            ? "Categories currently used by a job offer cannot be deleted (409 Conflict)."
            : "This skill will be removed from all job offers that reference it."
        }
        confirmLabel="Delete"
        danger
        busy={action.isPending}
        onClose={() => setTarget(null)}
        onConfirm={() => {
          if (!target) return;
          const item = target;
          setTarget(null);
          action.mutate(async () => {
            await api(`${kind}/${item.id}`, "DELETE");
            toast(`${singular} deleted.`);
          });
        }}
      />
    </div>
  );
}
