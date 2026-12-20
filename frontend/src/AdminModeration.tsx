import { useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { ArrowLeft, Pencil, Plus, Trash2, X } from "lucide-react";
import {
  api,
  date,
  toast,
  useAction,
  useGet,
  type Conversation,
  type Message,
  type Notice,
  type SavedOfferAdmin,
} from "./api";
import { Badge, Field, State, values } from "./ui";
import { matches } from "./jobs";
import { ConfirmDialog, Pager, usePagination } from "./AdminLayout";

export function AdminNotifications() {
  const q = useGet<Notice[]>("notifications");
  const action = useAction();

  const [search, setSearch] = useState("");
  const [readFilter, setReadFilter] = useState("");
  const [showCreate, setShowCreate] = useState(false);
  const [editing, setEditing] = useState<Notice | null>(null);
  const [delTarget, setDelTarget] = useState<Notice | null>(null);

  const filtered = (q.data ?? [])
    .filter(
      (n) =>
        (!readFilter || (readFilter === "read" ? n.isRead : !n.isRead)) &&
        matches(`${n.message} ${n.userId ?? ""}`, search),
    )
    .sort((a, b) => Date.parse(b.createdAt) - Date.parse(a.createdAt));

  const pager = usePagination(filtered, 8);

  return (
    <div className="stack">
      <div className="between">
        <h1>Notifications</h1>
        <button
          type="button"
          className={showCreate ? "plain" : ""}
          onClick={() => setShowCreate(!showCreate)}
        >
          <Plus />
          {showCreate ? "Hide form" : "New notification"}
        </button>
      </div>

      {showCreate && (
        <form
          className="box stack"
          onSubmit={(e) => {
            e.preventDefault();
            const form = e.currentTarget;
            const data = values(form);
            const userId = Number(data.userId);
            if (!Number.isInteger(userId) || userId <= 0) {
              toast("Enter a valid integer user ID.");
              return;
            }
            const isRead = new FormData(form).get("isRead") === "on";
            action.mutate(async () => {
              await api("notifications", "POST", {
                userId,
                message: data.message,
                isRead,
                createdAt: new Date().toISOString(),
              });
              toast("Notification created.");
              form.reset();
              setShowCreate(false);
            });
          }}
        >
          <h3>Create notification</h3>
          <div className="grid">
            <label>
              Recipient user ID
              <input type="number" name="userId" min={1} step={1} required />
            </label>
            <label className="row" style={{ alignSelf: "end" }}>
              <input style={{ width: "auto" }} type="checkbox" name="isRead" />
              Mark as already read
            </label>
          </div>
          <Field
            name="message"
            label="Message"
            type="area"
            max={5000}
            required
          />
          <button type="submit" disabled={action.isPending}>
            Send notification
          </button>
        </form>
      )}

      {editing && (
        <form
          className="box stack"
          onSubmit={(e) => {
            e.preventDefault();
            const data = values(e.currentTarget);
            const isRead = new FormData(e.currentTarget).get("isRead") === "on";
            action.mutate(async () => {
              await api("notifications/" + editing.id, "PATCH", {
                message: data.message,
                isRead,
              });
              toast("Notification updated.");
              setEditing(null);
            });
          }}
        >
          <div className="between">
            <h3>Edit notification</h3>
            <button
              type="button"
              className="plain"
              aria-label="Cancel edit"
              onClick={() => setEditing(null)}
            >
              <X />
            </button>
          </div>
          <Field
            name="message"
            label="Message"
            type="area"
            max={5000}
            value={editing.message}
          />
          <label className="row">
            <input
              style={{ width: "auto" }}
              type="checkbox"
              name="isRead"
              defaultChecked={editing.isRead}
            />
            Read
          </label>
          <button type="submit" disabled={action.isPending}>
            Save changes
          </button>
        </form>
      )}

      <div className="admin-filters">
        <input
          type="search"
          aria-label="Search notifications"
          placeholder="Search message or user ID…"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            pager.reset();
          }}
        />
        <select
          aria-label="Filter by read status"
          value={readFilter}
          onChange={(e) => {
            setReadFilter(e.target.value);
            pager.reset();
          }}
        >
          <option value="">All states</option>
          <option value="unread">Unread</option>
          <option value="read">Read</option>
        </select>
      </div>

      <State q={q} empty="No notifications yet.">
        <div className="box stack">
          {filtered.length === 0 ? (
            <p>No notifications match your filters.</p>
          ) : (
            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Recipient</th>
                    <th>Message</th>
                    <th>State</th>
                    <th>Created</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {pager.slice.map((n) => (
                    <tr key={n.id}>
                      <td className="nowrap">
                        {n.userId ? `User ${n.userId}` : "—"}
                      </td>
                      <td>{n.message}</td>
                      <td>
                        <Badge status={n.isRead ? "read" : "unread"} />
                      </td>
                      <td>{date(n.createdAt, true)}</td>
                      <td>
                        <div className="row">
                          <button
                            type="button"
                            className="plain"
                            disabled={action.isPending}
                            onClick={() =>
                              action.mutate(async () => {
                                await api("notifications/" + n.id, "PATCH", {
                                  isRead: !n.isRead,
                                });
                                toast(
                                  n.isRead
                                    ? "Marked as unread."
                                    : "Marked as read.",
                                );
                              })
                            }
                          >
                            {n.isRead ? "Unread" : "Read"}
                          </button>
                          <button
                            type="button"
                            className="plain"
                            aria-label="Edit notification"
                            onClick={() => setEditing(n)}
                          >
                            <Pencil />
                          </button>
                          <button
                            type="button"
                            className="admin-danger-soft"
                            aria-label="Delete notification"
                            disabled={action.isPending}
                            onClick={() => setDelTarget(n)}
                          >
                            <Trash2 />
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
        title="Delete notification?"
        description="This notification will be permanently removed."
        confirmLabel="Delete"
        danger
        busy={action.isPending}
        onClose={() => setDelTarget(null)}
        onConfirm={() => {
          if (!delTarget) return;
          const target = delTarget;
          setDelTarget(null);
          action.mutate(async () => {
            await api("notifications/" + target.id, "DELETE");
            toast("Notification deleted.");
          });
        }}
      />
    </div>
  );
}

export function AdminConversations() {
  const { id } = useParams();
  const go = useNavigate();
  const convs = useGet<Conversation[]>("conversations");
  const msgs = useGet<Message[]>("messages");
  const action = useAction();

  const [search, setSearch] = useState("");
  const [delConv, setDelConv] = useState<Conversation | null>(null);
  const [delMsg, setDelMsg] = useState<Message | null>(null);

  const countMsgs = (convId: number) =>
    (msgs.data ?? []).filter((m) => m.conversationId === convId).length;

  const filtered = (convs.data ?? [])
    .filter((c) =>
      matches(`${c.candidateName} ${c.companyName} ${c.id}`, search),
    )
    .sort((a, b) => Date.parse(b.createdAt) - Date.parse(a.createdAt));

  const pager = usePagination(filtered, 8);

  if (id) {
    const conv = convs.data?.find((c) => c.id === Number(id));
    const thread = (msgs.data ?? [])
      .filter((m) => m.conversationId === Number(id))
      .sort((a, b) => Date.parse(a.sentAt) - Date.parse(b.sentAt));

    return (
      <div className="stack">
        <Link className="row link" to="/admin/conversations">
          <ArrowLeft />
          Back to conversations
        </Link>
        <State q={convs}>
          {!conv ? (
            <p className="box">Conversation not found.</p>
          ) : (
            <>
              <div className="box between">
                <div className="stack" style={{ gap: 4 }}>
                  <h1>
                    {conv.candidateName} ↔ {conv.companyName}
                  </h1>
                  <small>
                    Started {date(conv.createdAt, true)} · {thread.length}{" "}
                    {thread.length === 1 ? "message" : "messages"}
                  </small>
                </div>
                <button
                  type="button"
                  className="admin-danger-soft"
                  disabled={action.isPending}
                  onClick={() => setDelConv(conv)}
                >
                  <Trash2 />
                  Delete conversation
                </button>
              </div>

              <section className="box stack">
                <div className="between">
                  <h3>Messages (read-only moderation)</h3>
                  <small>
                    Admins moderate messages without sending on behalf of users.
                  </small>
                </div>
                <State q={msgs} empty="No messages in this conversation.">
                  {thread.length === 0 ? (
                    <p>No messages in this conversation.</p>
                  ) : (
                    thread.map((m) => (
                      <div className="stack admin-thread-item" key={m.id}>
                        <div className="between">
                          <div>
                            <strong>{m.senderName}</strong>{" "}
                            <small>· {date(m.sentAt, true)}</small>
                          </div>
                          <button
                            type="button"
                            className="admin-danger-soft"
                            disabled={action.isPending}
                            onClick={() => setDelMsg(m)}
                          >
                            <Trash2 />
                            Remove
                          </button>
                        </div>
                        <p
                          className="admin-desc"
                          style={{ color: "var(--ink)" }}
                        >
                          {m.content}
                        </p>
                      </div>
                    ))
                  )}
                </State>
              </section>
            </>
          )}
        </State>

        <ConfirmDialog
          open={!!delMsg}
          title="Delete this message?"
          description="This message will be permanently removed from the conversation."
          confirmLabel="Delete message"
          danger
          busy={action.isPending}
          onClose={() => setDelMsg(null)}
          onConfirm={() => {
            if (!delMsg) return;
            const target = delMsg;
            setDelMsg(null);
            action.mutate(async () => {
              await api("messages/" + target.id, "DELETE");
              toast("Message deleted.");
            });
          }}
        />
        <ConfirmDialog
          open={!!delConv}
          title="Delete this conversation?"
          description="Conversations containing messages may return 409 Conflict until their messages are removed."
          confirmLabel="Delete"
          danger
          busy={action.isPending}
          onClose={() => setDelConv(null)}
          onConfirm={() => {
            if (!delConv) return;
            const target = delConv;
            setDelConv(null);
            action.mutate(async () => {
              await api("conversations/" + target.id, "DELETE");
              toast("Conversation deleted.");
              go("/admin/conversations");
            });
          }}
        />
      </div>
    );
  }

  return (
    <div className="stack">
      <div className="between">
        <h1>Conversations &amp; messages</h1>
        <small>
          {convs.data?.length ?? "—"} conversations ·{" "}
          {msgs.data ? msgs.data.length : "—"} messages
        </small>
      </div>
      <p>
        Read-only moderation view. Administrators cannot send messages on behalf
        of candidates or companies.
      </p>
      <input
        type="search"
        aria-label="Search conversations"
        placeholder="Search candidate or company…"
        value={search}
        onChange={(e) => {
          setSearch(e.target.value);
          pager.reset();
        }}
      />
      <State q={convs} empty="No conversations yet.">
        <div className="box stack">
          {filtered.length === 0 ? (
            <p>No conversations match your search.</p>
          ) : (
            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Candidate</th>
                    <th>Company</th>
                    <th>Messages</th>
                    <th>Started</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {pager.slice.map((c) => (
                    <tr key={c.id}>
                      <td>{c.candidateName}</td>
                      <td>{c.companyName}</td>
                      <td>{msgs.data ? countMsgs(c.id) : "—"}</td>
                      <td>{date(c.createdAt, true)}</td>
                      <td>
                        <div className="row">
                          <Link
                            className="btn plain"
                            to={"/admin/conversations/" + c.id}
                          >
                            Inspect
                          </Link>
                          <button
                            type="button"
                            className="admin-danger-soft"
                            disabled={action.isPending}
                            onClick={() => setDelConv(c)}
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
        open={!!delConv}
        title="Delete this conversation?"
        description="Conversations containing messages may return 409 Conflict until their messages are removed."
        confirmLabel="Delete"
        danger
        busy={action.isPending}
        onClose={() => setDelConv(null)}
        onConfirm={() => {
          if (!delConv) return;
          const target = delConv;
          setDelConv(null);
          action.mutate(async () => {
            await api("conversations/" + target.id, "DELETE");
            toast("Conversation deleted.");
          });
        }}
      />
    </div>
  );
}

export function AdminSavedOffers() {
  const q = useGet<SavedOfferAdmin[]>("saved-offers");
  const action = useAction();
  const [search, setSearch] = useState("");
  const [delTarget, setDelTarget] = useState<SavedOfferAdmin | null>(null);

  const filtered = (q.data ?? [])
    .filter((s) => matches(`${s.candidateName} ${s.jobOfferTitle}`, search))
    .sort((a, b) => Date.parse(b.savedAt) - Date.parse(a.savedAt));

  const pager = usePagination(filtered, 10);

  return (
    <div className="stack">
      <div className="between">
        <h1>Saved offers</h1>
        <small>{filtered.length} total</small>
      </div>
      <input
        type="search"
        aria-label="Search saved offers"
        placeholder="Search candidate or job offer…"
        value={search}
        onChange={(e) => {
          setSearch(e.target.value);
          pager.reset();
        }}
      />
      <State q={q} empty="No saved offers yet.">
        <div className="box stack">
          {filtered.length === 0 ? (
            <p>No saved offers match your search.</p>
          ) : (
            <div className="admin-table-wrap">
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>Candidate</th>
                    <th>Job offer</th>
                    <th>Saved at</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {pager.slice.map((s) => (
                    <tr key={s.id}>
                      <td>{s.candidateName}</td>
                      <td>
                        <Link to={"/admin/offers/" + s.jobOfferId}>
                          {s.jobOfferTitle}
                        </Link>
                      </td>
                      <td>{date(s.savedAt, true)}</td>
                      <td>
                        <button
                          type="button"
                          className="admin-danger-soft"
                          disabled={action.isPending}
                          onClick={() => setDelTarget(s)}
                        >
                          <Trash2 />
                          Delete
                        </button>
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
        title="Remove saved offer record?"
        description={`Remove “${delTarget?.jobOfferTitle}” from ${delTarget?.candidateName}’s saved offers.`}
        confirmLabel="Delete"
        danger
        busy={action.isPending}
        onClose={() => setDelTarget(null)}
        onConfirm={() => {
          if (!delTarget) return;
          const target = delTarget;
          setDelTarget(null);
          action.mutate(async () => {
            await api("saved-offers/" + target.id, "DELETE");
            toast("Saved offer removed.");
          });
        }}
      />
    </div>
  );
}
