import { QueryClient, useQuery, useMutation } from "@tanstack/react-query";
export type Job = {
  id: number;
  title: string;
  description: string;
  location: string;
  contractType: string;
  salary: string | null;
  status: string;
  createdAt: string;
  companyId: number;
  companyName: string;
  categoryId: number | null;
  categoryName: string | null;
  skillIds: number[];
  skillNames: string[];
};
export type Item = { id: number; name: string };
export type Saved = {
  id: number;
  jobOfferId: number;
  jobOfferTitle: string;
  savedAt: string;
};
export type Application = Pick<Saved, "id" | "jobOfferId" | "jobOfferTitle"> & {
  candidateId: number;
  candidateName: string;
  candidateHasCv: boolean;
  status: string;
  appliedAt: string;
};
export type Profile = {
  id: number;
  firstName?: string;
  lastName?: string;
  companyName?: string;
  location: string | null;
  phone: string | null;
  bio?: string | null;
  description?: string | null;
  hasPhoto?: boolean;
  hasLogo?: boolean;
  hasCv?: boolean;
};
export type Notice = {
  id: number;
  message: string;
  isRead: boolean;
  createdAt: string;
  userId?: number;
};
export type Interview = {
  id: number;
  scheduledAt: string;
  location: string | null;
  status: string;
  notes: string | null;
  applicationId: number;
  candidateName: string;
  jobOfferTitle: string;
};
export type Conversation = {
  id: number;
  createdAt: string;
  candidateId: number;
  candidateName: string;
  companyId: number;
  companyName: string;
};
export type Message = {
  id: number;
  content: string;
  sentAt: string;
  conversationId: number;
  senderId: number;
  senderName: string;
};
export type SavedOfferAdmin = Saved & {
  candidateId: number;
  candidateName: string;
};
export const cache = new QueryClient({
  defaultOptions: { queries: { retry: false, staleTime: 15000 } },
});
export function decode(token: string) {
  const payload = JSON.parse(
    new TextDecoder().decode(
      Uint8Array.from(
        atob(token.split(".")[1].replaceAll("-", "+").replaceAll("_", "/")),
        (c) => c.charCodeAt(0),
      ),
    ),
  ) as { roles: string[]; username: string; exp: number };
  const has = (r: string) => payload.roles.includes("ROLE_" + r);
  const roleCount =
    Number(has("ADMIN")) + Number(has("ENTERPRISE")) + Number(has("CLIENT"));
  if (roleCount !== 1 || !(payload.exp * 1000 > Date.now()))
    throw Error("Your session is invalid or has expired.");
  return {
    ...payload,
    token,
    admin: has("ADMIN"),
    company: has("ENTERPRISE"),
  };
}
function restore() {
  try {
    return decode(sessionStorage.jwt);
  } catch {
    sessionStorage.removeItem("jwt");
  }
}
export const session = restore(),
  admin = !!session?.admin,
  company = !!session?.company && !admin,
  candidate = !!session && !company && !admin,
  me = company ? "company-profile/me" : "candidate-profile/me",
  home = admin ? "/admin" : company ? "/entreprise" : "/candidat";
export function logout(expired = false) {
  sessionStorage.removeItem("jwt");
  cache.clear();
  location.replace(expired ? "/connexion?expire" : "/");
}
if (session) setTimeout(() => logout(true), session.exp * 1000 - Date.now());
window.addEventListener("pageshow", (e) => {
  if (e.persisted) location.reload();
});
const errors: Record<number, string> = {
  400: "Check the form fields.",
  401: "Incorrect email address or password.",
  403: "Access denied.",
  404: "This resource is unavailable.",
  409: "This action could not be completed.",
  413: "The file is too large.",
  415: "Unsupported file format.",
  429: "Too many attempts. Try again later.",
  500: "Server error.",
};
export async function api<T = void>(
  path: string,
  method = "GET",
  body?: unknown,
  signal?: AbortSignal,
  binary = false,
): Promise<T> {
  const form = body instanceof FormData;
  const res = await fetch(
    (import.meta.env.VITE_API_URL || "http://localhost:8000") + "/api/" + path,
    {
      method,
      signal,
      credentials: "omit",
      cache: "no-store",
      headers: {
        Accept: binary ? "*/*" : "application/json",
        ...(session && { Authorization: "Bearer " + session.token }),
        ...(body && !form ? { "Content-Type": "application/json" } : {}),
      },
      body: form ? body : JSON.stringify(body),
    },
  ).catch(() => {
    throw Error("The server is unreachable. Check your connection.");
  });
  if (res.status === 204) return undefined as T;
  if (res.ok && binary) return (await res.blob()) as T;
  const data = await res.json().catch(() => null);
  if (!res.ok) {
    if (res.status === 401 && session) logout(true);
    const details = Object.entries(data?.errors || {})
      .map(([k, v]) => k + " · " + v)
      .join(" ");
    throw Object.assign(
      Error(
        [
          errors[res.status] || "Network error.",
          details,
          res.status === 409 ? data?.message : "",
        ]
          .filter(Boolean)
          .join(" "),
      ),
      { status: res.status },
    );
  }
  if (!data) throw Error("Invalid response.");
  return data;
}
export function useGet<T>(
  path: string,
  enabled = true,
  refetchInterval?: number,
) {
  return useQuery({
    queryKey: [path],
    queryFn: ({ signal }) => api<T>(path, "GET", undefined, signal),
    enabled,
    refetchInterval,
  });
}
export function toast(message: string) {
  window.dispatchEvent(new CustomEvent("toast", { detail: message }));
}
export function useAction() {
  return useMutation({
    mutationFn: (action: () => Promise<void>) => action(),
    onError: (e) => toast(e.message),
    onSuccess: () => cache.invalidateQueries(),
  });
}
export const date = (s: string, time = false) =>
  new Date(s).toLocaleString("en-GB", {
    dateStyle: "medium",
    timeStyle: time ? "short" : undefined,
    hourCycle: "h23",
    timeZone: "Africa/Tunis",
  });
