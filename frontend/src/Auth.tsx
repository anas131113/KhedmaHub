import { useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import { Eye, EyeOff } from "lucide-react";
import { api, decode, useAction, toast } from "./api";
import { Brand, Field, values } from "./ui";
import { Art } from "./Public";
export function Auth({ register }: { register: boolean }) {
  const [params] = useSearchParams(),
    [visible, set] = useState(false),
    action = useAction(),
    go = useNavigate();
  return (
    <main className="wrap split">
      <form
        className="box stack"
        onSubmit={(e) => {
          e.preventDefault();
          const body = values(e.currentTarget);
          action.mutate(async () => {
            if (register) {
              await api("register", "POST", body);
              toast("Account created. You can now log in.");
              go("/connexion");
            } else {
              const { token } = await api<{ token: string }>(
                "login_check",
                "POST",
                body,
              );
              const user = decode(token);
              sessionStorage.jwt = token;
              location.replace(
                user.admin
                  ? "/admin"
                  : user.company
                    ? "/entreprise"
                    : "/candidat",
              );
            }
          });
        }}
      >
        <Brand />
        <h1>{register ? "Create an account" : "Welcome back!"}</h1>
        {params.has("expire") && (
          <p>Your session has expired. Please log in again.</p>
        )}
        {register && (
          <>
            <div className="grid">
              {["candidate", "enterprise"].map((type, i) => (
                <label className="row box" key={type}>
                  <input
                    style={{ width: "auto" }}
                    type="radio"
                    name="accountType"
                    value={type}
                    defaultChecked={
                      type === (params.get("type") || "candidate")
                    }
                    required
                  />
                  {i ? "I’m hiring" : "I’m looking for a job"}
                </label>
              ))}
            </div>
            <div className="grid">
              <Field name="firstName" label="First name" />
              <Field name="lastName" label="Last name" />
            </div>
          </>
        )}
        <Field name="email" type="email" max={180} label="Email address" />
        <div
          style={{
            display: "grid",
            gridTemplateColumns: "1fr auto",
            gap: 8,
            alignItems: "end",
          }}
        >
          <Field
            type={visible ? "text" : "password"}
            name="password"
            label="Password (at least 6 characters)"
            max={4096}
          />
          <button
            type="button"
            className="plain"
            aria-label="Show password"
            aria-pressed={visible}
            onClick={() => set(!visible)}
          >
            {visible ? <EyeOff /> : <Eye />}
          </button>
        </div>
        <button disabled={action.isPending}>
          {action.isPending
            ? "Please wait…"
            : register
              ? "Create my account"
              : "Log in"}
        </button>
        <Link className="link" to={register ? "/connexion" : "/inscription"}>
          {register ? "Already have an account? Log in" : "Create an account"}
        </Link>
      </form>
      <Art />
    </main>
  );
}
