import { test, expect } from "@playwright/test";
import fs from "node:fs";

// Run against an isolated test database, with a factory user and log-only mail.
test("staff verify access, inspect accounts and use admin on mobile", async ({ page }) => {
    test.skip(!process.env.ADMIN_BROWSER_EMAIL || !process.env.ADMIN_BROWSER_MAIL_LOG, "Requires an isolated staff fixture and test mail log.");
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.goto("/admin");
    await page.getByLabel("Email address").fill(process.env.ADMIN_BROWSER_EMAIL);
    await page.getByLabel("Password", { exact: true }).fill("password");
    await page.getByRole("button", { name: "Sign in", exact: true }).click();
    await expect(page.getByRole("heading", { name: "Verify your staff session" })).toBeVisible();
    await page.getByRole("button", { name: "Send a new code" }).click();
    await expect(page.getByRole("status")).toContainText("A verification code has been sent");
    const mail = fs.readFileSync(process.env.ADMIN_BROWSER_MAIL_LOG, "utf8");
    const code = [...mail.matchAll(/^\s*(\d{6})\s*$/gm)].at(-1)?.[1];
    expect(code, "Test-only verification mail contains a code").toBeTruthy();
    await page.getByLabel("Six-digit verification code").fill(code);
    await page.getByRole("button", { name: "Open admin" }).click();
    await expect(page.getByRole("heading", { name: "Overview", exact: true })).toBeVisible();
    await page.screenshot({ path: test.info().outputPath("admin-overview.png"), fullPage: true });
    await page.getByRole("link", { name: "Accounts", exact: true }).click();
    await page.getByLabel("Find an account").fill(process.env.ADMIN_BROWSER_EMAIL);
    await page.getByRole("button", { name: "Search", exact: true }).click();
    await expect(page.getByRole("table")).toContainText(process.env.ADMIN_BROWSER_EMAIL);
    await expect(page.getByRole("navigation", { name: "Pagination" })).toContainText("1 records");
    await page.getByRole("link", { name: "Payments", exact: true }).click();
    await expect(page.getByRole("heading", { name: "Payments", exact: true })).toBeVisible();
    await page.getByRole("link", { name: "Audit history", exact: true }).click();
    await expect(page.getByRole("table")).toContainText("admin.verification.confirm");
    await page.setViewportSize({ width: 390, height: 844 });
    await page.screenshot({ path: test.info().outputPath("admin-mobile.png"), fullPage: true });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.getByRole("button", { name: "Sign out" }).click();
    await expect(page.getByRole("button", { name: "Sign in", exact: true })).toBeVisible();
    expect(errors).toEqual([]);
});
