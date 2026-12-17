import "./base.css";
import { createRoot } from "react-dom/client";
import { BrowserRouter, Routes, Route, Navigate } from "react-router-dom";
import { QueryClientProvider } from "@tanstack/react-query";
import { cache, session, home } from "./api";
import { Public, Landing } from "./Public";
import { Jobs, Detail } from "./jobs";
import { Toast } from "./ui";
import { Auth } from "./Auth";
import { company } from "./api";
import { Workspace, Dashboard } from "./Workspace";
import { Messages, Notifications } from "./Inbox";
import { ProfilePage } from "./Profile";
import { Applications, Favorites } from "./Applications";
import { Manage, Editor } from "./Offers";
createRoot(document.getElementById("root")!).render(
  <QueryClientProvider client={cache}>
    <BrowserRouter>
      <Toast />
      <Routes>
        <Route element={<Public />}>
          <Route index element={<Landing />} />
          <Route path="offres" element={<Jobs />} />
          <Route path="offres/:id" element={<Detail />} />
        </Route>
        {["connexion", "inscription"].map((p) => (
          <Route
            key={p}
            path={p}
            element={
              session ? (
                <Navigate to={home} />
              ) : (
                <Auth key={p} register={p === "inscription"} />
              )
            }
          />
        ))}
        <Route
          path={home}
          element={session ? <Workspace /> : <Navigate to="/connexion" />}
        >
          <Route index element={<Dashboard />} />
          <Route path="profil" element={<ProfilePage />} />
          <Route path="messages/:id?" element={<Messages />} />
          <Route path="notifications/:id?" element={<Notifications />} />
          <Route path="candidatures/:id?" element={<Applications />} />
          {company ? (
            <>
              <Route path="offres" element={<Manage />} />
              <Route path="publier" element={<Editor key="new" />} />
              <Route path="modifier/:id" element={<Editor key="edit" />} />
            </>
          ) : (
            <>
              <Route path="cv" element={<ProfilePage cv />} />
              <Route path="favoris" element={<Favorites />} />
            </>
          )}
        </Route>
        <Route
          path="*"
          element={<Navigate replace to={session ? home : "/connexion"} />}
        />
      </Routes>
    </BrowserRouter>
  </QueryClientProvider>,
);
