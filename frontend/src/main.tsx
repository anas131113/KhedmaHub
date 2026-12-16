import "./base.css";
import { createRoot } from "react-dom/client";
import { BrowserRouter, Routes, Route, Navigate } from "react-router-dom";
import { QueryClientProvider } from "@tanstack/react-query";
import { cache, session, home } from "./api";
import { Public, Landing } from "./Public";
import { Jobs, Detail } from "./jobs";
import { Toast } from "./ui";
import { Auth } from "./Auth";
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
          element={
            session ? <Navigate to="/offres" /> : <Navigate to="/connexion" />
          }
        />
        <Route
          path="*"
          element={<Navigate replace to={session ? home : "/connexion"} />}
        />
      </Routes>
    </BrowserRouter>
  </QueryClientProvider>,
);
