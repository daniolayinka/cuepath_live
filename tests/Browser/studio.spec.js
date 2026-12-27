import { copyProgrammeLink } from "./copy-programme-link.js";
import { test, expect } from "@playwright/test";
import fs from "node:fs";
import { fileURLToPath } from "node:url";
test("operator prepares, publishes, switches, clears, and rotates a live output link", async ({
    page,
    context,
}) => {
    const errors = [];
    let currentName = "Ada Nwosu";
    async function editName(next) {
        await page.getByRole("button", { name: "Names", exact: true }).click();
        await page
            .getByRole("button", { name: `Edit ${currentName}`, exact: true })
            .click();
        await page.getByLabel("Speaker name").fill(next);
        await page
            .getByRole("button", { name: "Save name", exact: true })
            .click();
        await expect(page.getByRole("status")).toContainText(
            "Name list saved.",
        );
        currentName = next;
    }
    page.on("pageerror", (e) => errors.push(e.message));
    page.on("dialog", (d) => d.accept());
    await page.goto("/login");
    await expect(page.getByLabel("Email address")).toBeVisible();
    if (
        await page
            .getByRole("heading", { name: "Create your studio" })
            .isVisible()
    ) {
        await page.getByLabel("Your name").fill("Studio Operator");
        await page.getByLabel("Email address").fill("operator@example.test");
        await page
            .getByLabel("Password", { exact: true })
            .fill("Browser-test-password!");
        await page
            .getByLabel("Confirm password")
            .fill("Browser-test-password!");
        await page
            .getByRole("button", { name: "Create studio", exact: true })
            .click();
    } else {
        await page.getByLabel("Email address").fill("operator@example.test");
        await page
            .getByLabel("Password", { exact: true })
            .fill("Browser-test-password!");
        await page
            .getByRole("button", { name: "Sign in", exact: true })
            .click();
    }
    await expect(
        page.getByRole("heading", { name: "Prepare the next moment." }),
    ).toBeVisible();
    const unprotected = await context.request.post("/studio/live", {
        headers: { Accept: "application/json" },
        data: {},
    });
    expect(unprotected.status()).toBe(419);
    if (
        await page
            .getByRole("button", { name: "Clear Live", exact: true })
            .isEnabled()
    )
        await page
            .getByRole("button", { name: "Clear Live", exact: true })
            .click();
    await page.getByRole("button", { name: "Outputs", exact: true }).click();
    const url = await copyProgrammeLink(page);
    await page.getByLabel("Close Outputs").click();
    const output = await context.newPage();
    const frames = [];
    output.on("websocket", (ws) =>
        ws.on("framereceived", (frame) => frames.push(String(frame.payload))),
    );
    output.on("pageerror", (e) => errors.push(e.message));
    await output.setViewportSize({ width: 1920, height: 1080 });
    await output.goto(url);
    await expect(output.locator(".graphic")).toHaveCount(0);
    await page.getByLabel("Group name").fill("Sunday host");
    await page.getByLabel("Speaker name").fill("Ada Nwosu");
    await page.getByLabel("Title or organisation").fill("Guest speaker");
    await page
        .getByRole("button", { name: "Add to list", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText("Name list saved.");
    await page.getByRole("button", { name: "Design", exact: true }).click();
    const logo = fileURLToPath(
        new URL("../Fixtures/sample-logo.png", import.meta.url),
    );
    if (fs.existsSync(logo)) {
        await page.locator("input[type=file]").setInputFiles(logo);
        await expect(page.getByRole("status")).toContainText("Logo uploaded.");
    } else {
        await page
            .getByRole("button", { name: "Without logo", exact: true })
            .click();
    }
    await page.getByRole("button", { name: "Save group", exact: true }).click();
    await expect(page.getByRole("status")).toContainText("Saved.");
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(output.locator(".tag-name").last()).toHaveText("Ada Nwosu");
    await expect
        .poll(() =>
            frames.some(
                (f) => f.includes("live.changed") && f.includes("Ada Nwosu"),
            ),
        )
        .toBeTruthy();
    await expect(output.locator("body")).toHaveCSS(
        "background-color",
        "rgba(0, 0, 0, 0)",
    );
    await editName("Changed in Preview");
    await page.waitForTimeout(2100);
    await expect(output.locator(".tag-name").last()).toHaveText("Ada Nwosu");
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(output.locator(".tag-name").last()).toHaveText(
        "Changed in Preview",
    );
    await expect(page.locator(".live-monitor .tag-name").last()).toHaveText(
        "Changed in Preview",
    );
    await expect(page.locator(".live-monitor .graphic").last()).toHaveCSS(
        "opacity",
        "1",
    );
    await page.screenshot({
        path: "test-results/control-room.png",
        fullPage: true,
    });
    await expect(output.locator(".graphic").last()).toHaveCSS("opacity", "1");
    await output.screenshot({
        path: "test-results/lower-third.png",
        omitBackground: true,
    });
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await page
        .getByRole("button", { name: "Without logo", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(output.locator(".tag-logo")).toHaveCount(0);
    await page.getByRole("button", { name: "With logo", exact: true }).click();
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(output.locator(".tag-logo img")).toBeVisible();
    const fallback = await context.newPage();
    await fallback.routeWebSocket("ws://127.0.0.1:8087/**", (socket) =>
        socket.close(),
    );
    await fallback.goto(url);
    await editName("Recovered without WebSockets");
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(fallback.locator(".tag-name").last()).toHaveText(
        "Recovered without WebSockets",
        { timeout: 6000 },
    );
    await fallback.close();
    await editName("Changed in Preview");
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await output.reload();
    await expect(output.locator(".tag-name").last()).toHaveText(
        "Changed in Preview",
    );
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Excerpts", exact: true })
        .click();
    await page.getByLabel("Group name").fill("Opening scripture");
    await page
        .getByLabel("Excerpt", { exact: true })
        .fill(
            "Serve the LORD with gladness:\ncome before his presence with singing.",
        );
    await page.getByLabel("Reference or attribution").fill("Psalm 100:2 · KJV");
    await page
        .getByRole("button", { name: "Add to list", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText("Excerpt list saved.");
    await page.getByRole("button", { name: "Design", exact: true }).click();
    for (const [label, layout] of [
        ["Left half", "left"],
        ["Right half", "right"],
        ["Lower quarter", "quarter"],
        ["Fullscreen", "full"],
    ]) {
        await page.getByRole("button", { name: label, exact: true }).click();
        await page
            .getByRole("button", { name: "Send Live", exact: true })
            .click();
        await expect(output.locator(`.layout-${layout}`)).toHaveCount(1);
    }
    await page.getByRole("button", { name: "Save group", exact: true }).click();
    await expect(page.getByRole("status")).toContainText("Saved.");
    await output.screenshot({
        path: "test-results/excerpt.png",
        omitBackground: true,
    });
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Songs", exact: true })
        .click();
    await page.getByLabel("Song title").fill("An original song");
    await page.getByLabel("Author or artist").fill("Studio Choir");
    await page
        .getByLabel("Lyrics", { exact: true })
        .fill(
            "We gather with grateful hearts\nWe lift our voices together\n\nA new song rises\nA song of hope and praise",
        );
    await page.getByRole("button", { name: "Save song", exact: true }).click();
    await expect(page.getByRole("status")).toContainText("Saved.");
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await page
        .getByRole("button", { name: "Lower quarter", exact: true })
        .click();
    await page.getByRole("button", { name: "Slides", exact: true }).click();
    await page
        .getByRole("button", { name: "Preview lyrics 2", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(output.locator(".card-body").last()).toContainText(
        "A new song rises",
    );
    await page
        .getByRole("button", { name: "Preview lyrics 1", exact: true })
        .click();
    await expect(output.locator(".card-body").last()).toContainText(
        "A new song rises",
    );
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(output.locator(".card-body").last()).toContainText(
        "We gather with grateful hearts",
    );
    await page.getByRole("button", { name: "Clear Live", exact: true }).click();
    await expect(output.locator(".graphic")).toHaveCount(0);
    await page.getByRole("button", { name: "Studio settings", exact: true }).click();
    await page
        .getByRole("button", { name: "Transitions", exact: true })
        .click();
    await page.getByLabel("Fade duration", { exact: false }).focus();
    await page.keyboard.press("Home");
    for (let i = 0; i < 11; i++) await page.keyboard.press("ArrowRight");
    await page
        .getByRole("button", { name: "Save transition settings", exact: false })
        .click();
    await expect(page.getByRole("group", { name: "Studio settings" }).getByRole("status")).toContainText("Saved.");
    await page.getByLabel("Close Studio settings").click();
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(output.locator(".card-body").last()).toBeVisible();
    await expect(output.locator(".canvas")).toHaveCSS("--fade", "650ms");
    await page.getByRole("button", { name: "Outputs", exact: true }).click();
    await page
        .getByRole("button", { name: "Regenerate output link", exact: false })
        .click();
    await page.getByRole("button", { name: "Regenerate link", exact: true }).click();
    const nextUrl = await copyProgrammeLink(page);
    expect(nextUrl).not.toBe(url);
    await expect(output.locator(".graphic")).toHaveCount(0);
    await page.getByLabel("Close Outputs").click();
    await output.goto(nextUrl);
    await expect(output.locator(".card-body").last()).toContainText(
        "We gather with grateful hearts",
    );
    await output.goto(url);
    await expect(output.locator("body")).toContainText("404");
    await page.getByRole("button", { name: "Clear Live", exact: true }).click();
    await expect(page.locator(".live-monitor .graphic")).toHaveCount(0);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.screenshot({ path: "test-results/mobile.png", fullPage: true });
    await expect
        .poll(() =>
            page.evaluate(
                () => document.documentElement.scrollWidth <= window.innerWidth,
            ),
        )
        .toBeTruthy();
    await page.getByRole("button", { name: "Sign out", exact: true }).click();
    await expect(page.getByLabel("Email address")).toBeVisible();
    await page.getByLabel("Email address").fill("operator@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Browser-test-password!");
    await page
        .getByRole("button", { name: "Sign in", exact: true })
        .click();
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Lower thirds", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    await expect(page.getByLabel("Speaker name")).toBeVisible();
    await page.getByLabel("Group name").fill("After signing in again");
    await page.getByLabel("Speaker name").fill("Signed in again");
    await page
        .getByRole("button", { name: "Add to list", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText("Name list saved.");
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await page
        .getByRole("button", { name: "Without logo", exact: true })
        .click();
    await page.getByRole("button", { name: "Save group", exact: true }).click();
    await expect(page.getByRole("status")).toContainText("Saved.");
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(page.locator(".live-monitor .tag-name").last()).toHaveText(
        "Signed in again",
    );
    expect(errors).toEqual([]);
});
