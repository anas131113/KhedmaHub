import { test, expect, type Page } from "@playwright/test";
import { randomUUID } from "node:crypto";
const widths = [360, 390, 768, 1024, 1440, 1920];
async function check(page: Page, name: string) {
  await page.evaluate(() => document.fonts.ready);
  for (const width of widths) {
    await page.setViewportSize({ width, height: 950 });
    await page.waitForTimeout(120);
    expect
      .soft(
        await page.evaluate(() => document.documentElement.scrollWidth),
        name + " at " + width,
      )
      .toBeLessThanOrEqual(width);
    if (width === 390 || width === 1440)
      await page.screenshot({
        path: "test-results/" + name + width + ".png",
        fullPage: true,
        animations: "disabled",
      });
  }
}
test("landing page and reduced motion", async ({ page }) => {
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.goto("/");
  await expect(page.locator("html")).toHaveAttribute("lang", "en");
  await expect(
    page.getByRole("heading", { name: /Your next opportunity/ }),
  ).toBeVisible();
  await expect(page.locator(".resume")).toBeVisible();
  await expect(page.locator(".resume")).toHaveCSS("animation-name", "none");
  await page.waitForLoadState("networkidle");
  await check(page, "accueil");
});
test("candidate and employer journeys on the isolated API", async ({
  browser,
  request,
}) => {
  const api = process.env.TEST_API,
    token = process.env.TEST_ADMIN_TOKEN;
  test.skip(
    !token || !api || !/^http:\/\/localhost:\d+$/.test(api),
    "Requires local isolated Symfony test fixtures",
  );
  const root = api + "/api/",
    uid = randomUUID().slice(0, 8),
    password = randomUUID(),
    errors: string[] = [];
  const btn = (p: Page, name: string) =>
    p.getByRole("button", { name, exact: true });
  const fill = async (p: Page, fields: Record<string, string>) => {
    for (const [name, v] of Object.entries(fields))
      await p.locator("[name=" + name + "]").fill(v);
  };
  const upload = async (
    p: Page,
    file: { name: string; mimeType: string; buffer: Buffer },
  ) => {
    await expect(p.locator("input[type=file]")).toBeEnabled();
    await p.locator("input[type=file]").setInputFiles(file);
    await expect(p.getByText("File uploaded")).toBeVisible();
  };
  async function account(isCompany: boolean) {
    const p = await browser.newPage({ baseURL: "http://localhost:3000" });
    await p.route("**/api/**", (route) =>
      route.request().url().startsWith(root) ? route.continue() : route.abort(),
    );
    p.on("pageerror", (e) => errors.push(e.message));
    const role = isCompany ? "entreprise" : "candidat",
      credentials = { email: role + uid + "@example.test", password };
    await p.goto(
      "/inscription?type=" + (isCompany ? "enterprise" : "candidate"),
    );
    await fill(p, {
      firstName: isCompany ? "Inès" : "Amine",
      lastName: "Test",
      ...credentials,
    });
    await btn(p, "Create my account").click();
    await p.waitForURL("**/connexion");
    await fill(p, credentials);
    await btn(p, "Log in").click();
    await p.waitForURL("**/" + role);
    await p.goto(isCompany ? "/candidat" : "/entreprise");
    await expect(p).toHaveURL(new RegExp("/" + role + "$"));
    await p.goto("/" + role + "/profil");
    await fill(p, {
      location: "Tunis",
      phone: "+216 22 333 444",
      ...(isCompany
        ? { companyName: "Atelier Test", description: "Entreprise de test" }
        : { bio: "Développement web" }),
    });
    await btn(p, "Save").click();
    await expect(p.getByText("Profile updated")).toBeVisible();
    await upload(p, {
      name: "test.png",
      mimeType: "image/png",
      buffer: await p.locator(".brand i").screenshot(),
    });
    await expect(p.locator("img")).toBeVisible();
    return p;
  }
  const e = await account(true);
  await e.goto("/entreprise/publier");
  await fill(e, {
    title: "Développeur web",
    description: "Stage de développement frontend",
    location: "Tunis",
    contractType: "Stage",
    salary: "Selon profil",
  });
  const response = e.waitForResponse(
    (r) => r.url() === root + "job-offers" && r.request().method() === "POST",
  );
  await btn(e, "Save job").click();
  const job = await (await response).json();
  expect(job.status).toBe("pending");
  await e.waitForURL("**/entreprise/offres");
  await e.goto("/entreprise/modifier/" + job.id);
  await fill(e, { title: "Développeur React" });
  await btn(e, "Save job").click();
  await e.waitForURL("**/entreprise/offres");
  expect(
    (
      await request.post(root + "job-offers/" + job.id + "/approve", {
        headers: { Authorization: "Bearer " + token },
      })
    ).status(),
  ).toBe(200);
  const c = await account(false);
  await c.goto("/candidat/cv");
  const privateHeaders = {
    Authorization: "Bearer " + (await c.evaluate(() => sessionStorage.jwt)),
  };
  const profile = await (
    await request.get(root + "candidate-profile/me", {
      headers: privateHeaders,
    })
  ).json();
  expect(
    (
      await request.get(root + "candidate-profile/" + profile.id + "/cv", {
        headers: privateHeaders,
      })
    ).status(),
  ).toBe(404);
  expect(
    (
      await request.get(root + "company-profile/me", {
        headers: privateHeaders,
      })
    ).status(),
  ).toBe(403);
  const input = c.locator("input[type=file]");
  for (const [size, msg] of [
    [5 * 1024 * 1024 + 1, "The file is empty or too large."],
    [10, "Choose a PDF file."],
  ] as const) {
    await expect(input).toBeEnabled();
    await input.setInputFiles({
      name: "test.pdf",
      mimeType: "application/pdf",
      buffer: Buffer.alloc(size),
    });
    await expect(c.getByText(msg)).toBeVisible();
  }
  await upload(c, {
    name: "cv.pdf",
    mimeType: "application/pdf",
    buffer: await c.pdf({ pageRanges: "1" }),
  });
  await expect(c.locator("iframe")).toBeVisible();
  await c.goto("/offres?q=React&lieu=Tunis");
  await c.locator('a[href="/offres/' + job.id + '"]').click();
  await btn(c, "Save").click();
  await expect(btn(c, "Remove")).toBeVisible();
  await btn(c, "Apply").click();
  await expect(btn(c, "Application submitted")).toBeVisible();
  const headers = {
    Authorization: "Bearer " + (await c.evaluate(() => sessionStorage.jwt)),
  };
  expect(
    (
      await request.post(root + "saved-offers", {
        headers,
        data: { jobOfferId: job.id },
      })
    ).status(),
  ).toBe(409);
  expect(
    (
      await request.post(root + "job-offers/" + job.id + "/apply", { headers })
    ).status(),
  ).toBe(409);
  await c.goto("/candidat/candidatures");
  await c.getByText("View application").click();
  await c.waitForURL("**/candidat/candidatures/*");
  await expect(c.locator("article").getByText("pending")).toBeVisible();
  await c.goto("/candidat/favoris");
  await btn(c, "Remove").click();
  await expect(c.getByText("Save a job to find it here.")).toBeVisible();
  await e.goto("/entreprise/candidatures");
  await e.getByText("View application").click();
  await expect(e.locator("iframe")).toBeVisible();
  await btn(e, "Contact applicant").click();
  await e.getByPlaceholder("Your message…").fill("Bonjour Amine");
  await btn(e, "Send").click();
  await expect(e.getByText("Bonjour Amine")).toBeVisible();
  await c.goto("/candidat/messages");
  await c.getByText("Atelier Test").click();
  await c.getByPlaceholder("Your message…").fill("Hello, merci !");
  await btn(c, "Send").click();
  await expect(c.getByText("Hello, merci !")).toBeVisible();
  await check(c, "messages");
  await e.goto("/entreprise/notifications");
  await btn(e, "Mark all as read").click();
  await expect(
    e
      .locator("small:visible")
      .filter({ hasText: /· Read/ })
      .first(),
  ).toBeVisible();
  for (const [p, role] of [
    [c, "candidat"],
    [e, "entreprise"],
  ] as const) {
    await p.goto("/" + role);
    await expect(
      p.locator("article").getByText("Développeur React").first(),
    ).toBeVisible();
    await p.waitForLoadState("networkidle");
    await check(p, role);
    await btn(p, "Log out").click();
    await p.waitForURL("http://localhost:3000/");
    await p.close();
  }
  expect(errors).toEqual([]);
});
