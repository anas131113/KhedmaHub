import "./base.css";
import { createRoot } from "react-dom/client";
import { BrowserRouter, Routes, Route, Navigate } from "react-router-dom";
import { QueryClientProvider } from "@tanstack/react-query";
import { cache, session, home, admin, company } from "./api";
import { Public, Landing } from "./Public";
import { Jobs, Detail } from "./jobs";
import { Toast } from "./ui";
import { Auth } from "./Auth";
import { Workspace, Dashboard } from "./Workspace";
import { Messages, Notifications } from "./Inbox";
import { ProfilePage } from "./Profile";
import { Applications, Favorites } from "./Applications";
import { Manage, Editor } from "./Offers";
import { AdminLayout, AdminDenied } from "./AdminLayout";
import { AdminDashboard, AdminOffers } from "./AdminOverview";
import { AdminTaxonomy } from "./AdminCatalog";
import { AdminApplications, AdminInterviews } from "./AdminRecruitment";
import {
  AdminNotifications,
  AdminConversations,
  AdminSavedOffers,
} from "./AdminModeration";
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
          path="/admin"
          element={
            !session ? (
              <Navigate to="/connexion" replace />
            ) : !admin ? (
              <AdminDenied />
            ) : (
              <AdminLayout />
            )
          }
        >
          <Route index element={<AdminDashboard />} />
          <Route path="offers/:id?" element={<AdminOffers />} />
          <Route
            path="categories"
            element={<AdminTaxonomy key="categories" kind="categories" />}
          />
          <Route
            path="skills"
            element={<AdminTaxonomy key="skills" kind="skills" />}
          />
          <Route path="applications/:id?" element={<AdminApplications />} />
          <Route path="interviews/:id?" element={<AdminInterviews />} />
          <Route path="notifications" element={<AdminNotifications />} />
          <Route path="conversations/:id?" element={<AdminConversations />} />
          <Route path="saved-offers" element={<AdminSavedOffers />} />
        </Route>
        <Route
          path={company ? "/entreprise" : "/candidat"}
          element={
            !session ? (
              <Navigate to="/connexion" />
            ) : admin ? (
              <Navigate to="/admin" replace />
            ) : (
              <Workspace />
            )
          }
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
