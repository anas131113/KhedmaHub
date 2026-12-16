import { test, expect } from "@playwright/test";
test("invalid registration never submits", async ({ page }) => {
  await page.goto("/inscription");
  await page.getByRole("button", { name: "Create my account" }).click();
  await expect(page.locator("input[name=email]:invalid")).toHaveCount(1);
  await expect(page).toHaveURL(/inscription/);
});
test("expired token is removed and workspace redirects", async ({ page }) => {
  await page.addInitScript(
    () =>
      (sessionStorage.jwt =
        "x." + btoa(JSON.stringify({ exp: 1, roles: ["ROLE_CLIENT"] })) + ".x"),
  );
  await page.goto("/candidat/cv");
  await expect(page).toHaveURL(/connexion/);
  expect(await page.evaluate(() => sessionStorage.jwt)).toBeUndefined();
});
test("offline API provides retry and the illustration works without WebGL", async ({
  page,
}) => {
  await page.addInitScript(() => {
    HTMLCanvasElement.prototype.getContext = () => null;
  });
  await page.route("**/api/**", (route) => route.abort());
  await page.goto("/");
  await expect(page.locator(".bag")).toBeVisible();
  await expect(
    page.getByText(/The server is unreachable/).first(),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Try again" }).first(),
  ).toBeVisible();
});
test("unavailable job", async ({ page }) => {
  test.skip(!process.env.TEST_API);
  await page.goto("/offres/0");
  await expect(page.getByText(/Ressource indisponible/)).toBeVisible();
});
