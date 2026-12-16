import { useEffect, useRef, useState } from "react";
import { Link, NavLink, useParams } from "react-router-dom";
import { Bell, Send } from "lucide-react";
import {
  api,
  company,
  date,
  home,
  useAction,
  useGet,
  type Notice,
} from "./api";
import { State } from "./ui";
import { matches } from "./jobs";
type Conversation = { id: number; candidateName: string; companyName: string };
type Message = {
  id: number;
  senderName: string;
  senderId: number;
  content: string;
  sentAt: string;
  conversationId: number;
};
const name = (c: Conversation) => (company ? c.candidateName : c.companyName);
export function Messages() {
  const { id } = useParams(),
    q = useGet<Conversation[]>("conversations", true, 20000),
    active = useGet<Conversation>("conversations/" + id, !!id),
    messages = useGet<Message[]>("messages", true, 12000),
    [search, set] = useState("");
  const rows = q.data?.filter((c) => matches(name(c), search));
  return (
    <div className="stack">
      <h1>Messages</h1>
      <div className="chat">
        <div className="box stack">
          <input
            aria-label="Search conversations"
            placeholder="Search…"
            onChange={(e) => set(e.target.value)}
          />
          <State q={q} empty="No conversations yet.">
            {rows?.map((c) => (
              <NavLink
                className="row"
                to={home + "/messages/" + c.id}
                key={c.id}
              >
                {name(c)}
              </NavLink>
            ))}
            {!rows?.length && "No results"}
          </State>
        </div>
        {id ? (
          <State q={active}>
            {active.data &&
              (messages.data ? (
                <Thread
                  key={id}
                  c={active.data}
                  list={messages.data
                    .filter((m) => m.conversationId === +id)
                    .sort(
                      (a, b) => Date.parse(a.sentAt) - Date.parse(b.sentAt),
                    )}
                />
              ) : (
                <State q={messages} />
              ))}
          </State>
        ) : (
          <p>
            Select a conversation.{" "}
            {company
              ? "Open an application to contact the applicant."
              : "A recruiter can contact you after you apply."}
          </p>
        )}
      </div>
    </div>
  );
}
function Thread({ c, list }: { c: Conversation; list: Message[] }) {
  const action = useAction(),
    [text, set] = useState(""),
    ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (ref.current) ref.current.scrollTop = ref.current.scrollHeight;
  }, [list.length]);
  return (
    <div className="box stack">
      <h2>{name(c)}</h2>
      <div
        ref={ref}
        className="stack"
        style={{ height: "46vh", overflow: "auto" }}
      >
        {!list.length && <p>No messages yet.</p>}
        {list.map((m) => {
          const mine =
            m.senderName === (company ? c.companyName : c.candidateName) &&
            c.companyName !== c.candidateName &&
            !list.some(
              (n) => n.senderName === m.senderName && n.senderId !== m.senderId,
            );
          return (
            <div key={m.id} className={"bubble " + (mine ? "mine" : "")}>
              <small>
                {m.senderName} · {date(m.sentAt, true)}
              </small>
              <div>{m.content}</div>
            </div>
          );
        })}
      </div>
      <form
        className="compose"
        onSubmit={(e) => {
          e.preventDefault();
          if (text.trim())
            action.mutate(async () => {
              await api("messages", "POST", {
                conversationId: c.id,
                content: text.trim(),
              });
              set("");
            });
        }}
      >
        <input
          aria-label="Message"
          placeholder="Your message…"
          value={text}
          disabled={action.isPending}
          onChange={(e) => set(e.target.value)}
        />
        <button aria-label="Send" disabled={!text.trim() || action.isPending}>
          <Send />
        </button>
      </form>
    </div>
  );
}
export function Notifications({ preview = false }: { preview?: boolean }) {
  const { id } = useParams(),
    q = useGet<Notice[]>("notifications", true, 60000),
    one = useGet<Notice>("notifications/" + id, !!id && !preview),
    action = useAction();
  const rows = q.data
      ?.slice()
      .sort((a, b) => Date.parse(b.createdAt) - Date.parse(a.createdAt)),
    unread = rows?.filter((n) => !n.isRead);
  const mark = (list: Notice[]) =>
    action.mutate(async () => {
      for (const n of list)
        await api("notifications/" + n.id, "PATCH", { isRead: true });
    });
  const entry = (n: Notice) => (
    <div
      className="box stack"
      key={n.id}
      style={{ borderLeft: n.isRead ? "" : "4px solid var(--accent)" }}
    >
      <small>
        {date(n.createdAt, true)} · {n.isRead ? "Read" : "Unread"}
      </small>
      <Link to={home + "/notifications/" + n.id}>{n.message}</Link>
      {!preview && !n.isRead && (
        <button
          className="soft"
          disabled={action.isPending}
          onClick={() => mark([n])}
        >
          Mark as read
        </button>
      )}
    </div>
  );
  if (preview)
    return (
      <details className="bell">
        <summary className="row">
          <Bell /> Notifications ({unread?.length ?? "…"})
        </summary>
        <div className="box stack">
          <State q={q}>{rows?.slice(0, 3).map(entry)}</State>
          <Link to={home + "/notifications"}>View all →</Link>
        </div>
      </details>
    );
  if (id) return <State q={one}>{one.data && entry(one.data)}</State>;
  return (
    <div className="stack">
      <div className="between">
        <h1>Notifications</h1>
        <button
          disabled={!unread?.length || action.isPending}
          onClick={() => mark(unread!)}
        >
          Mark all as read
        </button>
      </div>
      <State q={q} empty="No notifications.">
        {rows?.map(entry)}
      </State>
    </div>
  );
}
