import { useState, useEffect, type ReactNode } from "react";
import { Link } from "react-router-dom";
import { ArrowUpRight, Inbox, X } from "lucide-react";
export function Brand() {
  return (
    <Link className="brand row" to="/">
      <i>
        <ArrowUpRight strokeWidth={3} />
      </i>
      <span>
        Khedma<b>Hub</b>
      </span>
    </Link>
  );
}
export function Toast() {
  const [msg, set] = useState("");
  useEffect(() => {
    let timer: number;
    function show(e: Event) {
      set((e as CustomEvent).detail);
      clearTimeout(timer);
      timer = window.setTimeout(() => set(""), 6000);
    }
    window.addEventListener("toast", show);
    return () => {
      clearTimeout(timer);
      window.removeEventListener("toast", show);
    };
  }, []);
  return msg ? (
    <button className="toast" role="alert" onClick={() => set("")}>
      {msg}
      <X />
    </button>
  ) : null;
}
export function State({
  q,
  children,
  empty = "Aucun résultat pour le moment.",
}: {
  q: {
    isPending: boolean;
    error: Error | null;
    data?: unknown;
    refetch: () => unknown;
  };
  children?: ReactNode;
  empty?: string;
}) {
  if (q.error)
    return (
      <div role="alert" className="box">
        {q.error.message}{" "}
        <button className="soft" onClick={() => q.refetch()}>
          Réessayer
        </button>
      </div>
    );
  if (q.isPending)
    return (
      <div className="skeleton" role="status">
        Chargement…
      </div>
    );
  return Array.isArray(q.data) && !q.data.length ? (
    <p className="row box">
      <Inbox />
      {empty}
    </p>
  ) : (
    <>{children}</>
  );
}
export function Field({
  name,
  label,
  value,
  required = true,
  max = 255,
  type = "text",
}: {
  name: string;
  label: string;
  value?: string | null;
  required?: boolean;
  max?: number;
  type?: string;
}) {
  const attrs = { name, defaultValue: value || "", required, maxLength: max };
  return (
    <label>
      {label}
      {type === "area" ? (
        <textarea rows={6} {...attrs} />
      ) : (
        <input
          {...attrs}
          type={type}
          minLength={type === "password" || type === "tel" ? 6 : undefined}
        />
      )}
    </label>
  );
}
export function values(form: HTMLFormElement) {
  return Object.fromEntries(
    Array.from(new FormData(form), ([k, v]) => [
      k,
      k === "password" ? String(v) : String(v).trim(),
    ]),
  );
}
export function Badge({ status }: { status: string }) {
  const labels = new Map([
    ["approved", "Approuvée"],
    ["pending", "En attente"],
    ["rejected", "Refusée"],
  ]);
  return (
    <span className="tag" data-status={status}>
      {labels.get(status) || status}
    </span>
  );
}
