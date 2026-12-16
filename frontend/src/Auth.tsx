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
              toast("Compte créé. Connectez-vous.");
              go("/connexion");
            } else {
              const { token } = await api<{ token: string }>(
                "login_check",
                "POST",
                body,
              );
              const user = decode(token);
              sessionStorage.jwt = token;
              location.replace(user.company ? "/entreprise" : "/candidat");
            }
          });
        }}
      >
        <Brand />
        <h1>{register ? "Créer un compte" : "Bon retour !"}</h1>
        {params.has("expire") && (
          <p>Votre session a expiré. Reconnectez-vous.</p>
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
                  {i ? "Je recrute des talents" : "Je recherche un emploi"}
                </label>
              ))}
            </div>
            <div className="grid">
              <Field name="firstName" label="Prénom" />
              <Field name="lastName" label="Nom" />
            </div>
          </>
        )}
        <Field name="email" type="email" max={180} label="Adresse e-mail" />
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
            label="Mot de passe (6 caractères minimum)"
            max={4096}
          />
          <button
            type="button"
            className="plain"
            aria-label="Afficher le mot de passe"
            aria-pressed={visible}
            onClick={() => set(!visible)}
          >
            {visible ? <EyeOff /> : <Eye />}
          </button>
        </div>
        <button disabled={action.isPending}>
          {action.isPending
            ? "Veuillez patienter…"
            : register
              ? "Créer mon compte"
              : "Se connecter"}
        </button>
        <Link className="link" to={register ? "/connexion" : "/inscription"}>
          {register ? "Déjà inscrit ? Connexion" : "Créer un compte"}
        </Link>
      </form>
      <Art />
    </main>
  );
}
