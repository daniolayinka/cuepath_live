import { copyProgrammeLink } from "./copy-programme-link.js";
import { test, expect } from "@playwright/test";
import path from "node:path";
const workspace = (page) => page.locator(".ticker-workspace:visible");
const editor = (page) => workspace(page).locator(".editor");
const library = (page) => workspace(page).locator(".library");
const contentEditor = (page) =>
    library(page).getByRole("region", { name: "Group editor" });
async function createTicker(page) {
    await library(page)
        .getByRole("button", { name: "Create", exact: true })
        .click();
    await library(page)
        .getByRole("button", { name: "Create group", exact: true })
        .click();
}
async function saveContent(page, name) {
    await contentEditor(page)
        .getByRole("button", { name: "Save group", exact: true })
        .click();
    await expect(library(page).getByRole("button", { name: "All groups", exact: true })).toHaveAttribute("aria-pressed", "true");
    await library(page)
        .getByRole("button", { name: "All groups", exact: true })
        .click();
    await library(page)
        .locator(".library-item")
        .filter({ hasText: name })
        .first()
        .click();
}
const tab = (page, name) =>
    page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name, exact: true });
async function signIn(page) {
    page.on("dialog", (dialog) => dialog.accept());
    await page.goto("/login");
    if (await page.getByLabel("Your name", { exact: true }).isVisible()) {
        await page
            .getByLabel("Your name", { exact: true })
            .fill("Ticker operator");
        await page.getByLabel("Confirm password").fill("Ticker-browser-test!");
    }
    await page.getByLabel("Email address").fill("ticker-operator@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Ticker-browser-test!");
    await page
        .getByRole("button", { name: /Create studio|Sign in/ })
        .click();
    await tab(page, "Ticker").click();
}
async function request(page, url, method, body) {
    return page.evaluate(
        async ({ url, method, body }) => {
            const cookie = document.cookie
                .split("; ")
                .find((c) => c.startsWith("XSRF-TOKEN="));
            const response = await fetch(url, {
                method,
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-XSRF-TOKEN": decodeURIComponent(cookie.slice(11)),
                },
                body: body ? JSON.stringify(body) : undefined,
            });
            if (!response.ok) throw Error(await response.text());
            return response.json();
        },
        { url, method, body },
    );
}
async function outputLink(page) {
    await page.getByRole("button", { name: "Outputs", exact: true }).click();
    const link = await copyProgrammeLink(page);
    await page
        .getByRole("button", { name: "Close Outputs", exact: true })
        .click();
    return link;
}
const x = (locator) =>
    locator.evaluate((el) => new DOMMatrix(getComputedStyle(el).transform).m41);
test.describe.configure({ mode: "serial" });
test("ticker groups, pause and resume, overlay layout and independent output survive other content changes", async ({
    page,
    context,
}) => {
    test.setTimeout(45000);
    const errors = [];
    page.on("pageerror", (e) => errors.push(e.message));
    await signIn(page);
    await createTicker(page);
    await contentEditor(page)
        .getByLabel("Group name", { exact: true })
        .fill("Sunday notices");
    await contentEditor(page)
        .getByRole("button", { name: "Add message", exact: true })
        .click();
    await contentEditor(page)
        .getByLabel("Message 1", { exact: true })
        .fill("Welcome to Sunday worship");
    await contentEditor(page)
        .getByRole("button", { name: "Add message", exact: true })
        .click();
    await contentEditor(page)
        .getByLabel("Message 2", { exact: true })
        .fill("Join us again on Wednesday");
    await contentEditor(page)
        .getByRole("button", { name: "Move message 2 up", exact: true })
        .click();
    await expect(
        contentEditor(page).getByLabel("Message 1", { exact: true }),
    ).toHaveValue("Join us again on Wednesday");
    await saveContent(page, "Sunday notices");
    await editor(page).locator(".ticker-appearance summary").click();
    await editor(page)
        .getByLabel("Scroll direction", { exact: true })
        .selectOption("right");
    await editor(page)
        .getByLabel("Scroll speed", { exact: true })
        .evaluate((el) => {
            el.value = "120";
            el.dispatchEvent(new Event("input", { bubbles: true }));
        });
    await editor(page)
        .getByRole("button", { name: "Save settings", exact: true })
        .click();
    await expect(
        editor(page).getByRole("button", {
            name: "Save settings",
            exact: true,
        }),
    ).toBeDisabled();
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(page.getByRole("alert")).toHaveCount(0);
    const link = await outputLink(page),
        output = await context.newPage();
    output.on("pageerror", (e) => errors.push(e.message));
    await output.route(
        "https://ticker-media.example.test/background.png",
        (route) =>
            route.fulfill({
                path: path.resolve("tests/Fixtures/sample-logo.png"),
                contentType: "image/png",
            }),
    );
    expect(link).toContain("127.0.0.1:8098");
    const published = await (await page.request.get(link + "/state")).json();
    expect(published.ticker?.name).toBe("Sunday notices");
    await output.goto(link);
    expect(errors).toEqual([]);
    const band = output.locator(".ticker-layer"),
        line = output.locator(".ticker-line");
    await expect(band).toBeVisible();
    await expect(line).toContainText(
        "Join us again on Wednesday   •   Welcome to Sunday worship",
    );
    const start = await x(line);
    await expect.poll(() => x(line)).toBeGreaterThan(start + 25);
    await editor(page)
        .getByRole("button", { name: "Pause ticker", exact: true })
        .click();
    await expect
        .poll(async () => {
            const a = await x(line);
            await new Promise((r) => setTimeout(r, 250));
            return Math.abs((await x(line)) - a);
        })
        .toBeLessThan(1);
    const paused = await x(line);
    await editor(page)
        .getByRole("button", { name: "Resume ticker", exact: true })
        .click();
    await expect.poll(() => x(line)).toBeGreaterThan(paused + 25);
    const before = await (await page.request.get(link + "/state")).json();
    await tab(page, "Lower thirds").click();
    await expect(tab(page, "Ticker").locator(".capture-badge")).toBeVisible();
    const graphic = await request(page, "/studio/live", "POST", {
        kind: "lower_third",
        title: "Speaker",
        sections: [],
        config: {
            name: "Speaker name",
            subtitle: "Service host",
            template: "plain",
            layout: "lower",
            background: "#172239",
            foreground: "#FFFFFF",
            accent: "#B89A5A",
            logo_id: null,
            font_size: 80,
        },
    });
    expect(graphic.ticker.playback_id).toBe(before.ticker.playback_id);
    expect(graphic.ticker.anchor_at).toBe(before.ticker.anchor_at);
    await expect(output.locator(".tag")).toBeVisible();
    await expect(output.locator(".graphic-layer")).toHaveCSS(
        "height",
        "1080px",
    );
    await expect(output.locator(".graphic-layer")).toHaveCSS("top", "0px");
    await expect(output.locator(".graphic-layer")).toHaveCSS("bottom", "0px");
    const group = await request(page, "/studio/media/groups", "POST", { name: "Backdrops", kind: "image" });
    const asset = await request(page, "/studio/media/assets", "POST", {
        group_id: group.id,
        title: "Backdrop",
        kind: "image",
        url: "https://ticker-media.example.test/background.png",
    });
    const media = await request(page, "/studio/media/live", "POST", {
        asset_id: asset.id,
        keep_graphics: true,
    });
    expect(media.ticker.playback_id).toBe(before.ticker.playback_id);
    await expect(output.locator(".media-layer > img")).toBeVisible();
    await expect(output.locator(".media-layer > img")).toHaveCSS(
        "height",
        "1080px",
    );
    const projector = await context.newPage();
    await projector.route(
        "https://ticker-media.example.test/background.png",
        (route) =>
            route.fulfill({
                path: path.resolve("tests/Fixtures/sample-logo.png"),
                contentType: "image/png",
            }),
    );
    await projector.goto(link.replace("/output/", "/projector/"));
    await expect(projector.locator(".ticker-layer")).toBeVisible();
    await expect(projector.locator(".graphic-layer")).toHaveCSS(
        "height",
        "1080px",
    );
    await expect(projector.locator(".media-layer > img")).toHaveCSS(
        "height",
        "1080px",
    );
    await projector.close();
    await request(page, "/studio/live", "DELETE");
    await expect(output.locator(".tag")).toHaveCount(0);
    await expect(band).toBeVisible();
    await tab(page, "Ticker").click();
    await library(page)
        .getByRole("button", { name: "Edit Sunday notices", exact: true })
        .first()
        .click();
    await contentEditor(page)
        .getByLabel("Message 1", { exact: true })
        .fill("Updated announcement");
    await saveContent(page, "Sunday notices");
    await expect(line).not.toContainText("Updated announcement");
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(line).toContainText("Updated announcement");
    await page.setViewportSize({ width: 1218, height: 806 });
    await page.screenshot({
        path: "/tmp/cuepath-ticker-review/ticker.png",
        fullPage: true,
    });
    await page
        .locator(".live-monitor")
        .getByRole("button", { name: "Stop ticker", exact: true })
        .click();
    await expect(band).toHaveCount(0);
    await expect(output.locator(".media-layer > img")).toBeVisible();
    expect(errors).toEqual([]);
    await output.close();
});

test("ticker design supports a top band, draft persistence, ordering and narrow screens", async ({
    page,
}) => {
    await signIn(page);
    await createTicker(page);
    await contentEditor(page)
        .getByLabel("Group name", { exact: true })
        .fill("Top notices");
    await contentEditor(page)
        .getByRole("button", { name: "Add message", exact: true })
        .click();
    await contentEditor(page)
        .getByLabel("Message 1", { exact: true })
        .fill("A top announcement");
    await saveContent(page, "Top notices");
    await editor(page).locator(".ticker-appearance summary").click();
    await editor(page)
        .getByLabel("Ticker position", { exact: true })
        .selectOption("top");
    await editor(page)
        .getByLabel("Ticker text size", { exact: true })
        .fill("64");
    await editor(page)
        .getByLabel("Ticker font", { exact: true })
        .selectOption("Georgia");
    await tab(page, "Songs").click();
    await tab(page, "Ticker").click();
    await expect(
        editor(page).getByLabel("Ticker position", { exact: true }),
    ).toHaveValue("top");
    await editor(page)
        .getByRole("button", { name: "Save settings", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(page.locator(".live-monitor .ticker-layer")).toHaveCSS(
        "top",
        "0px",
    );
    await expect(page.locator(".live-monitor .graphic-layer")).toHaveCSS(
        "top",
        "0px",
    );
    await page.setViewportSize({ width: 390, height: 844 });
    expect(
        await page.evaluate(() => document.documentElement.scrollWidth),
    ).toBeLessThanOrEqual(390);
    await page.screenshot({
        path: "/tmp/cuepath-ticker-review/mobile.png",
        fullPage: true,
    });
    await editor(page)
        .getByRole("button", { name: "Stop ticker", exact: true })
        .click();
});
