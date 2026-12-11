import { test, expect } from "@playwright/test";
import fs from "node:fs";

test("admin themes switch immediately and persist across layouts and reloads", async ({ page }, testInfo) => {
    test.setTimeout(90000);
    page.setDefaultTimeout(15000);
    test.skip(!process.env.ADMIN_BROWSER_EMAIL || !process.env.ADMIN_BROWSER_MAIL_LOG, "Requires an isolated staff fixture and test mail log.");
    expect(process.env.PLAYWRIGHT_BASE_URL).toBe("http://127.0.0.1:8100");
    const errors = [];
    page.on("pageerror", error => errors.push(error.message));
    async function choose(theme) {
        await page.getByLabel("Choose admin appearance", { exact: true }).click();
        await page.getByRole("button", { name: `Use ${theme} theme`, exact: true }).click();
        await expect(page.getByLabel("Choose admin appearance", { exact: true })).toBeFocused();
        await expect.poll(() => page.evaluate(() => localStorage.getItem("cuepath-theme"))).toBe(theme.toLowerCase());
    }
    await page.goto("/admin");
    await page.getByLabel("Email address").fill(process.env.ADMIN_BROWSER_EMAIL);
    await page.getByLabel("Password", { exact: true }).fill("password");
    await page.getByRole("button", { name: "Sign in", exact: true }).click();
    await choose("Light");
    await page.getByRole("button", { name: "Send a new code" }).click();
    await expect(page.getByRole("status")).toContainText("A verification code has been sent", { timeout: 15000 });
    const code = [...fs.readFileSync(process.env.ADMIN_BROWSER_MAIL_LOG, "utf8").matchAll(/^\s*(\d{6})\s*$/gm)].at(-1)?.[1];
    expect(code).toBeTruthy();
    await page.getByLabel("Six-digit verification code").fill(code);
    await page.getByRole("button", { name: "Open admin" }).click();
    const colours = {};
    for (const theme of ["Light", "Dark", "Aurora"]) {
        await choose(theme);
        colours[theme] = await page.locator("main.admin-page").evaluate(element => getComputedStyle(element).backgroundColor);
        await page.getByRole("link", { name: "Customer journey", exact: true }).click();
        await expect(page.locator("main.admin-shell")).toHaveCSS("background-color", colours[theme]);
        await page.reload();
        await expect(page.locator("main.admin-shell")).toHaveCSS("background-color", colours[theme]);
        await page.getByLabel("Choose admin appearance", { exact: true }).click();
        await expect(page.getByRole("button", { name: `Use ${theme} theme`, exact: true })).toHaveAttribute("aria-pressed", "true");
        await page.keyboard.press("Escape");
        await page.screenshot({ path: testInfo.outputPath(`admin-${theme.toLowerCase()}.png`), fullPage: true });
        await page.getByRole("link", { name: "Overview", exact: true }).click();
        await expect(page.locator("main.admin-page")).toHaveCSS("background-color", colours[theme]);
    }
    expect(new Set(Object.values(colours)).size).toBe(3);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole("link", { name: "Customer journey", exact: true }).click();
    await choose("Light");
    await page.screenshot({ path: testInfo.outputPath("admin-mobile-light.png"), fullPage: true });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await choose("Dark");
    await expect(page.locator("main.admin-shell")).toHaveCSS("background-color", colours.Dark);
    expect(errors).toEqual([]);
});
