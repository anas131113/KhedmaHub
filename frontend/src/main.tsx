import "./base.css";
import { createRoot } from "react-dom/client";
import { BrowserRouter, Routes, Route } from "react-router-dom";
import { QueryClientProvider } from "@tanstack/react-query";
import { cache } from "./api";
import { Public, Landing } from "./Public";
import { Jobs, Detail } from "./jobs";
import { Toast } from "./ui";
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
      </Routes>
    </BrowserRouter>
  </QueryClientProvider>,
);
