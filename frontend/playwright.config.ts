import { defineConfig } from "@playwright/test";
export default defineConfig({
  testDir: "tests",
  timeout: 240000,
  expect: { timeout: 25000 },
  use: {
    baseURL: "http://localhost:3000",
    channel: "chrome",
    actionTimeout: 25000,
  },
  workers: 1,
});
