import { copyProgrammeLink, readProgrammeState } from "./copy-programme-link.js";
import { test, expect } from "@playwright/test";
import path from "node:path";
const fixture = (name) => path.resolve("tests/Fixtures", name);
async function signIn(page) {
    page.on("dialog", (dialog) => dialog.accept());
    await page.goto("/login");
    if (await page.getByLabel("Your name", { exact: true }).isVisible()) {
        await page
            .getByLabel("Your name", { exact: true })
            .fill("Media operator");
        await page.getByLabel("Confirm password").fill("Media-browser-test!");
    }
    await page.getByLabel("Email address").fill("media-operator@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Media-browser-test!");
    await page.getByRole("button", { name: /Create studio|Sign in/ }).click();
    await expect(
        page.getByRole("navigation", { name: "Content sections" }),
    ).toBeVisible();
}
const tab = (page, name) =>
    page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name, exact: true });
const editor = (page) => page.locator(".media-workspace:visible .editor");
const input = (page) =>
    page.locator(".media-workspace:visible input[type=file]").first();
async function createGroup(page, name, type = "Video") {
    const workspace = page.locator(".media-workspace:visible");
    const createFiles = workspace.getByRole("button", {
        name: "Create",
        exact: true,
    });
    if (await createFiles.isVisible()) await createFiles.click();
    await workspace
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    const types = workspace.getByRole("group", {
        name: "Group type",
        exact: true,
    });
    if (await types.isVisible())
        await types.getByRole("button", { name: type, exact: true }).click();
    await workspace
        .getByLabel(type === "Slideshow" ? "Slideshow name" : "Group name", {
            exact: true,
        })
        .fill(name);
    await workspace
        .getByRole("button", { name: "Save group", exact: true })
        .click();
    await expect(
        editor(page).getByRole("heading", { name, exact: true }),
    ).toBeVisible();
}
async function uploadVideo(page) {
    await tab(page, "Video").click();
    await createGroup(page, `Video fixture ${Date.now()}`);
    await input(page).setInputFiles(fixture("media-test.mp4"));
    await expect(
        editor(page)
            .locator(".media-item.chosen")
            .filter({ hasText: "media-test.mp4" }),
    ).toBeVisible();
    await expect(
        editor(page).getByText("File uploaded.", {
            exact: true,
        }),
    ).toBeVisible();
}
async function outputLink(page) {
    await page.getByRole("button", { name: "Outputs", exact: true }).click();
    const url = await copyProgrammeLink(page);
    await page
        .getByRole("button", { name: "Dismiss Outputs", exact: true })
        .click();
    return url;
}
test.describe.configure({ mode: "serial" });
test("direct cloud upload plays in an independent output page and keeps running under text", async ({
    page,
    context,
}) => {
    const errors = [];
    page.on("pageerror", (e) => errors.push(e.message));
    await signIn(page);
    await uploadVideo(page);
    const previewPlayer = page.locator(".monitor:not(.live-monitor) video").first();
    await page.getByRole("group", { name: "Preview playback controls" })
        .getByRole("button", { name: "Play preview", exact: true }).click();
    await expect.poll(() => previewPlayer.evaluate(el => el.paused)).toBe(false);
    await page
        .locator(".media-workspace:visible")
        .getByRole("button", { name: "Send background to Live", exact: true })
        .click();
    await expect.poll(() => previewPlayer.evaluate(el => el.paused)).toBe(true);
    const state = await page.evaluate(async () => {
        const r = await fetch("/studio/media");
        return r.json();
    });
    const asset = state.assets.find(
        (a) => a.title === "media-test.mp4" && a.status === "ready",
    );
    expect(asset.source).toBe("r2");
    const token = await page.evaluate(() =>
        document.querySelector('a[href^="/output/"]')?.getAttribute("href"),
    );
    await page.getByRole("button", { name: "Outputs", exact: true }).click();
    const modal = page.getByRole("group", { name: "Outputs", exact: true });
    const link = await copyProgrammeLink(page);
    await modal
        .getByRole("button", { name: "Dismiss Outputs", exact: true })
        .click();
    const output = await context.newPage();
    await output.goto(link);
    const video = output.locator("video");
    await expect(video).toBeVisible();
    await expect
        .poll(() => video.evaluate((el) => el.currentTime))
        .toBeGreaterThan(0.2);
    if (
        await output
            .getByRole("button", { name: "Enable sound", exact: true })
            .isVisible()
    )
        await output
            .getByRole("button", { name: "Enable sound", exact: true })
            .click();
    await expect.poll(() => video.evaluate((el) => el.muted)).toBe(false);
    await video.evaluate((el) => {
        el.dataset.identity = "persistent-player";
        el.dataset.reloads = "0";
        el.addEventListener(
            "loadstart",
            () => (el.dataset.reloads = String(Number(el.dataset.reloads) + 1)),
        );
    });
    await tab(page, "Excerpts").click();
    await page
        .getByRole("checkbox", { name: /Transparent background/ })
        .check();
    const liveBefore = await output
        .locator("video")
        .evaluate((el) => el.currentTime);
    await page.evaluate(async () => {
        const cookie = document.cookie
            .split("; ")
            .find((c) => c.startsWith("XSRF-TOKEN="));
        await fetch("/studio/live", {
            method: "POST",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-XSRF-TOKEN": decodeURIComponent(cookie.slice(11)),
            },
            body: JSON.stringify({
                kind: "excerpt",
                title: "Overlay fixture",
                config: {
                    body: "Words over a moving background",
                    reference: "",
                    template: "plain",
                    layout: "quarter",
                    background: "#172239",
                    foreground: "#FFFFFF",
                    accent: "#B89A5A",
                    logo_id: null,
                    font_size: 86,
                    transparent: true,
                },
                sections: [],
            }),
        });
    });
    await expect(output.locator(".card-body")).toHaveText(
        "Words over a moving background",
    );
    expect(await video.getAttribute("data-identity")).toBe("persistent-player");
    expect(await video.getAttribute("data-reloads")).toBe("0");
    await expect
        .poll(() => video.evaluate((el) => el.currentTime))
        .toBeGreaterThan(liveBefore);
    await page.reload();
    await tab(page, "Video").click();
    await editor(page)
        .getByRole("button", { name: "Pause live", exact: true })
        .click();
    await expect.poll(() => video.evaluate((el) => el.paused)).toBe(true);
    await editor(page)
        .getByRole("button", { name: "Play live", exact: true })
        .click();
    await expect.poll(() => video.evaluate((el) => el.paused)).toBe(false);
    await page.screenshot({
        path: "/tmp/cuepath-media-review/video.png",
        fullPage: true,
    });
    await editor(page)
        .getByRole("button", { name: "Stop background", exact: true })
        .click();
    await expect(output.locator("video")).toHaveCount(0);
    await expect(output.locator(".card-body")).toHaveText(
        "Words over a moving background",
    );
    expect(errors).toEqual([]);
    await output.close();
});
test("PDF pages render locally, upload directly, and follow operator page selection at the output", async ({
    page,
    context,
}) => {
    await signIn(page);
    await tab(page, "Files").click();
    await createGroup(page, `PDF fixture ${Date.now()}`);
    await input(page).setInputFiles(fixture("media-slides.pdf"));
    await expect(
        editor(page).getByText("File uploaded.", {
            exact: true,
        }),
    ).toBeVisible();
    await expect(
        editor(page)
            .locator(".media-item.chosen")
            .filter({ hasText: "media-slides.pdf" }),
    ).toBeVisible();
    await editor(page)
        .getByRole("button", { name: "Pages", exact: true })
        .click();
    await expect(
        editor(page).getByRole("button", {
            name: "Preview page 3",
            exact: true,
        }),
    ).toBeVisible();
    await editor(page)
        .getByRole("button", { name: "Preview page 2", exact: true })
        .click();
    await page
        .locator(".media-workspace:visible")
        .getByRole("button", { name: "Send background to Live", exact: true })
        .click();
    const output = await context.newPage();
    await output.goto(await outputLink(page));
    await expect(output.locator(".pdf-page canvas")).toBeVisible();
    await expect(output.locator(".pdf-message")).toHaveCount(0);
    await expect
        .poll(() =>
            output
                .locator(".pdf-page canvas")
                .evaluate(
                    (el) =>
                        el.getContext("2d").getImageData(0, 0, 1, 1).data[3],
                ),
        )
        .toBe(255);
    await expect(page.locator(".live-monitor canvas")).toBeVisible();
    await expect
        .poll(() =>
            page.locator(".live-monitor canvas").evaluate((el) => el.width),
        )
        .toBeGreaterThan(0);
    await editor(page)
        .getByRole("button", { name: "Next live", exact: true })
        .click();
    await expect(
        page
            .locator(".media-workspace:visible .field-row")
            .filter({ hasText: "PDF pages" }),
    ).toContainText("2 / 3");
    await expect(
        editor(page).getByRole("button", { name: "Next live", exact: true }),
    ).toBeDisabled();
    await editor(page)
        .getByRole("button", { name: "Previous live", exact: true })
        .click();
    await expect(
        editor(page).getByRole("button", { name: "Next live", exact: true }),
    ).toBeEnabled();
    await expect(output.locator(".pdf-message")).toHaveCount(0);
    await output.screenshot({
        path: "/tmp/cuepath-media-review/pdf-output.png",
        fullPage: true,
    });
    await page.screenshot({
        path: "/tmp/cuepath-media-review/files.png",
        fullPage: true,
    });
    await editor(page)
        .getByRole("button", { name: "Stop background", exact: true })
        .click();
});
test("media has one upload action and no separate local-file choice", async ({
    page,
}) => {
    await signIn(page);
    for (const name of ["Video", "Files"]) {
        await tab(page, name).click();
        await createGroup(page, `Upload choice ${name} ${Date.now()}`);
        const workspace = page.locator(".media-workspace:visible");
        await expect(
            workspace.getByRole("button", { name: "Upload file", exact: true }),
        ).toHaveCount(1);
        await expect(
            workspace.getByRole("button", {
                name: "Reference local file",
                exact: true,
            }),
        ).toHaveCount(0);
        await expect(workspace.locator("input[type=file]")).toHaveCount(1);
    }
});

test("storage stays in the application environment and both sections enable cloud upload when configured", async ({
    page,
}) => {
    let configured = false;
    await page.route("**/studio/media", async (route) => {
        if (route.request().method() !== "GET") return route.continue();
        await route.fulfill({
            json: {
                assets: [],
                cloud_ready: configured,
                max_upload_bytes: 524288000,
            },
        });
    });
    await signIn(page);
    await page.setViewportSize({ width: 1218, height: 806 });
    for (const name of ["Video", "Files"]) {
        await tab(page, name).click();
        const workspace = page.locator(".media-workspace:visible");
        await expect(
            workspace.getByRole("button", {
                name: "Upload file",
                exact: true,
            }),
        ).toBeDisabled();
        await expect(
            workspace.getByRole("button", { name: "Storage", exact: true }),
        ).toHaveCount(0);
        await expect(
            workspace.getByText(
                /R2_ENDPOINT|R2_ACCESS_KEY_ID|Refresh storage settings/,
            ),
        ).toHaveCount(0);
    }
    configured = true;
    for (const name of ["Video", "Files"]) {
        await tab(page, name).click();
        await expect(
            page
                .locator(".media-workspace:visible")
                .getByRole("button", { name: "Upload file", exact: true }),
        ).toBeEnabled();
    }
    await page.screenshot({
        path: "/tmp/cuepath-media-review/storage-removed.png",
        fullPage: true,
    });
});

test("video and files follow the create-group editor flow and preserve items when groups are removed", async ({
    page,
}) => {
    await signIn(page);
    await tab(page, "Video").click();
    const workspace = page.locator(".media-workspace:visible");
    const name = `Service ${Date.now()}`;
    await createGroup(page, name);
    await input(page).setInputFiles(fixture("media-test.mp4"));
    await expect(
        editor(page).getByText("File uploaded.", {
            exact: true,
        }),
    ).toBeVisible();
    const originalId = await editor(page)
        .locator(".media-item.chosen")
        .getAttribute("data-asset-id");
    await page.reload();
    await tab(page, "Video").click();
    await expect(
        editor(page).getByRole("heading", { name, exact: true }),
    ).toBeVisible();
    await expect(editor(page).locator(".media-item.chosen")).toHaveAttribute(
        "data-asset-id",
        originalId,
    );
    await expect(
        workspace.getByLabel("Group item", { exact: true }),
    ).toHaveCount(0);
    await page.screenshot({
        path: "/tmp/cuepath-media-review/video-groups.png",
        fullPage: true,
    });
    await tab(page, "Files").click();
    await expect(
        workspace.locator(".library-item").filter({ hasText: name }),
    ).toHaveCount(0);
    const fileName = `Documents ${Date.now()}`;
    await createGroup(page, fileName);
    await input(page).setInputFiles(fixture("media-slides.pdf"));
    await expect(
        editor(page).getByText("File uploaded.", {
            exact: true,
        }),
    ).toBeVisible();
    await expect(
        workspace.locator(".library-item").filter({ hasText: fileName }),
    ).toContainText("1 item");
    await page.screenshot({
        path: "/tmp/cuepath-media-review/file-groups.png",
        fullPage: true,
    });
    await tab(page, "Video").click();
    await editor(page)
        .getByRole("button", { name: "Edit group", exact: true })
        .click();
    await workspace
        .getByRole("button", { name: "Delete group", exact: true })
        .click();
    await expect(
        workspace.locator(".library-item").filter({ hasText: name }),
    ).toHaveCount(0);
    await expect(
        editor(page).locator(`[data-asset-id="${originalId}"]`),
    ).toHaveCount(0);
});

test("background library updates preserve the group draft, item form, focus and preview player", async ({
    page,
}) => {
    await signIn(page);
    await uploadVideo(page);
    await editor(page)
        .getByRole("button", { name: "Play preview", exact: true })
        .click();
    const player = page.locator(".monitor:not(.live-monitor) video");
    await expect
        .poll(() => player.evaluate((el) => el.currentTime))
        .toBeGreaterThan(0.1);
    await player.evaluate((el) => (el.dataset.identity = "stable-preview"));
    await editor(page)
        .getByRole("button", { name: "Add item", exact: true })
        .click();
    await editor(page)
        .getByRole("button", { name: "Edit group", exact: true })
        .click();
    await editor(page)
        .getByLabel("Group name", { exact: true })
        .fill("Unsaved group rename");
    await editor(page)
        .getByLabel("Item name", { exact: true })
        .fill("My unfinished item");
    const link = editor(page).getByLabel("Public link", { exact: true });
    await link.fill("https://example.test/unfinished.mp4");
    await link.focus();
    await page.evaluate(() => {
        window.loadingFlickers = 0;
        window.observer = new MutationObserver(() => {
            if (
                document
                    .querySelector(".media-workspace .media-help")
                    ?.textContent.includes("Loading library")
            )
                window.loadingFlickers++;
        });
        window.observer.observe(document.querySelector(".media-workspace"), {
            childList: true,
            subtree: true,
        });
    });
    await page.waitForResponse(
        (response) =>
            response.url().endsWith("/studio/media") &&
            response.request().method() === "GET",
    );
    await expect(
        editor(page).getByLabel("Group name", { exact: true }),
    ).toHaveValue("Unsaved group rename");
    await expect(
        editor(page).getByLabel("Item name", { exact: true }),
    ).toHaveValue("My unfinished item");
    await expect(link).toBeFocused();
    await expect(link).toHaveValue("https://example.test/unfinished.mp4");
    expect(await player.getAttribute("data-identity")).toBe("stable-preview");
    expect(await page.evaluate(() => window.loadingFlickers)).toBe(0);
    await page.reload();
    await tab(page, "Video").click();
    await expect(
        editor(page).getByLabel("Group name", { exact: true }),
    ).toHaveValue("Unsaved group rename");
    await expect(
        editor(page).getByLabel("Item name", { exact: true }),
    ).toHaveValue("My unfinished item");
    await expect(
        editor(page).getByLabel("Public link", { exact: true }),
    ).toHaveValue("https://example.test/unfinished.mp4");
});

test("a late library response cannot undo a newly saved group or its unfinished item", async ({
    page,
}) => {
    await signIn(page);
    await tab(page, "Files").click();
    await expect(
        editor(page).getByLabel("Group name", { exact: true }),
    ).toBeVisible();
    let release, started;
    const held = new Promise((resolve) => (release = resolve));
    const requested = new Promise((resolve) => (started = resolve));
    let intercepted = false;
    await page.route("**/studio/media", async (route) => {
        if (route.request().method() !== "GET" || intercepted)
            return route.continue();
        intercepted = true;
        const response = await route.fetch();
        started();
        await held;
        await route.fulfill({ response });
    });
    await tab(page, "Video").click();
    await requested;
    const workspace = page.locator(".media-workspace:visible");
    await workspace
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    await workspace
        .getByRole("group", { name: "Group type", exact: true })
        .getByRole("button", { name: "Video", exact: true })
        .click();
    const name = `Pending service ${Date.now()}`;
    await editor(page).getByLabel("Group name", { exact: true }).fill(name);
    await editor(page)
        .getByLabel("Item name", { exact: true })
        .fill("Unfinished public video");
    await editor(page)
        .getByLabel("Public link", { exact: true })
        .fill("https://example.test/pending.mp4");
    await page.setViewportSize({ width: 1218, height: 806 });
    await page.screenshot({
        path: "/tmp/cuepath-media-review/video-create-group.png",
        fullPage: true,
    });
    await workspace
        .getByRole("button", { name: "Save group", exact: true })
        .click();
    await expect(
        editor(page).getByRole("heading", { name, exact: true }),
    ).toBeVisible();
    const refreshed = page.waitForResponse(
        (r) =>
            r.url().endsWith("/studio/media") && r.request().method() === "GET",
    );
    release();
    await refreshed;
    await expect(
        editor(page).getByRole("heading", { name, exact: true }),
    ).toBeVisible();
    await expect(
        editor(page).getByRole("heading", { name, exact: true }),
    ).toBeVisible();
    await expect(
        editor(page).getByLabel("Item name", { exact: true }),
    ).toHaveValue("Unfinished public video");
    await expect(
        editor(page).getByLabel("Public link", { exact: true }),
    ).toHaveValue("https://example.test/pending.mp4");
    await tab(page, "Files").click();
    await workspace
        .getByRole("button", { name: "Create", exact: true })
        .click();
    await workspace
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    const groupTypes = workspace.getByRole("group", {
        name: "Group type",
        exact: true,
    });
    if (await groupTypes.isVisible())
        await groupTypes
            .getByRole("button", { name: "Video", exact: true })
            .click();
    await expect(
        editor(page).getByRole("heading", {
            name: "Create a group",
            exact: true,
        }),
    ).toBeVisible();
    await page.screenshot({
        path: "/tmp/cuepath-media-review/files-create-group.png",
        fullPage: true,
    });
});

test("optimised multi-image slideshow prepares remotely, preserves live edits and follows controls", async ({
    page,
    context,
}) => {
    await signIn(page);
    await tab(page, "Video").click();
    await createGroup(page, `Slideshow ${Date.now()}`, "Slideshow");
    const stop = page
        .locator(".live-monitor")
        .getByRole("button", { name: "Stop background", exact: true });
    if (await stop.isVisible()) await stop.click();
    const errors = [];
    page.on("pageerror", (e) => errors.push(e.message));
    const output = await context.newPage();
    const link = await outputLink(page);
    await output.goto(link);
    await output.route("**/output/*/state*", (route) => route.abort());
    const remoteContext = await context.browser().newContext();
    const remote = await remoteContext.newPage();
    await remote.goto(link);
    await remote.route("**/output/**/media/**", (route) => route.abort());
    if (
        !(await editor(page)
            .getByLabel("Slideshow name", { exact: true })
            .isVisible())
    )
        await editor(page)
            .getByRole("button", { name: "Edit group", exact: true })
            .click();
    await editor(page)
        .getByLabel("Slideshow name", { exact: true })
        .fill("Weekly announcements");
    const pictures = await page.evaluate(() =>
        ["#a21932", "#16785b"].map((colour) => {
            const canvas = document.createElement("canvas");
            canvas.width = 4200;
            canvas.height = 2400;
            const context = canvas.getContext("2d");
            context.fillStyle = colour;
            context.fillRect(0, 0, canvas.width, canvas.height);
            return canvas.toDataURL("image/png").split(",")[1];
        }),
    );
    await editor(page)
        .locator("input[multiple]")
        .setInputFiles(
            pictures.map((data, index) => ({
                name: `slide-${index + 1}.png`,
                mimeType: "image/png",
                buffer: Buffer.from(data, "base64"),
            })),
        );
    await expect(editor(page).locator(".slide-thumbnail")).toHaveCount(2);
    await expect(editor(page).locator(".media-upload")).toHaveCount(0);
    await editor(page)
        .getByLabel("Move slide 2 earlier", { exact: true })
        .click();
    await expect(
        editor(page).locator(".slide-thumbnail").first(),
    ).toContainText("slide-2.png");
    await editor(page).locator(".slideshow-options summary").click();
    await editor(page)
        .getByLabel("Playback mode", { exact: true })
        .selectOption("false");
    await editor(page)
        .getByLabel("Seconds per image", { exact: true })
        .fill("2");
    await editor(page).getByLabel("Loop slideshow", { exact: true }).uncheck();
    await editor(page)
        .getByRole("button", { name: "Save slideshow", exact: true })
        .click();
    await expect(editor(page).locator(".slideshow-editor")).toHaveCount(1);
    const library = await page.evaluate(async () =>
        (await fetch("/studio/media")).json(),
    );
    const asset = library.assets.find(
        (a) => a.title === "Weekly announcements",
    );
    const images = library.assets.filter((a) =>
        asset.metadata.image_ids.includes(a.id),
    );
    expect(images.every((a) => a.content_type === "image/webp")).toBe(true);
    await expect(editor(page).locator(".media-item")).toHaveCount(1);
    await expect(editor(page).locator(".media-item")).toContainText(
        "Weekly announcements",
    );
    await expect(
        editor(page).getByRole("button", {
            name: "Create slideshow",
            exact: true,
        }),
    ).toHaveCount(0);
    expect(images[0].size).toBeLessThan(
        Buffer.from(pictures[0], "base64").length,
    );
    await expect(
        output.locator(".media-buffer.prepared .slideshow-layer img"),
    ).toHaveCount(1);
    const prepared = output.locator(
        ".media-buffer.prepared .slideshow-layer img",
    );
    await prepared.evaluate((el) => (el.dataset.preloaded = "yes"));
    await expect(
        remote.locator(".media-buffer.prepared .slide-retry"),
    ).toHaveCount(1);
    await remote.unroute("**/output/**/media/**");
    await page.getByRole("button", { name: "Send Live", exact: true }).click();
    await expect(
        output.locator(".media-buffer:not(.prepared) .slideshow-layer img"),
    ).toHaveAttribute("data-preloaded", "yes");
    await expect(
        remote.getByRole("button", { name: "Retry media", exact: true }),
    ).toBeVisible();
    await remote
        .getByRole("button", { name: "Retry media", exact: true })
        .click();
    await expect(
        remote.locator(".media-buffer:not(.prepared) .slideshow-layer img"),
    ).toHaveAttribute("alt", "slide-2.png");
    const visibleSlide = output.locator(
        ".media-buffer:not(.prepared) .slideshow-layer img:last-of-type",
    );
    await expect(visibleSlide).toHaveAttribute("alt", "slide-2.png");
    await editor(page)
        .getByRole("button", { name: "Next slide", exact: true })
        .click();
    await expect(visibleSlide).toHaveAttribute("alt", "slide-1.png");
    await editor(page)
        .getByLabel("Move slide 2 earlier", { exact: true })
        .click();
    await editor(page)
        .getByRole("button", { name: "Save slideshow", exact: true })
        .click();
    await expect(visibleSlide).toHaveAttribute("alt", "slide-1.png");
    await editor(page)
        .getByRole("button", { name: "Previous slide", exact: true })
        .click();
    await expect(visibleSlide).toHaveAttribute("alt", "slide-2.png");
    await editor(page)
        .getByRole("button", { name: "Play slideshow", exact: true })
        .click();
    await expect(visibleSlide).toHaveAttribute("alt", "slide-1.png", {
        timeout: 8000,
    });
    await expect(
        remote.locator(
            ".media-buffer:not(.prepared) .slideshow-layer img:last-of-type",
        ),
    ).toHaveAttribute("alt", "slide-1.png", { timeout: 8000 });
    await page.setViewportSize({ width: 1218, height: 806 });
    await page.screenshot({
        path: "/tmp/cuepath-media-review/slideshow.png",
        fullPage: true,
    });
    await output.close();
    await remoteContext.close();
    expect(errors).toEqual([]);
});

test("Create group offers three media types and image groups have image-only items and settings", async ({
    page,
}) => {
    await signIn(page);
    await tab(page, "Video").click();
    const workspace = page.locator(".media-workspace:visible");
    await workspace
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    const types = workspace.getByRole("group", {
        name: "Group type",
        exact: true,
    });
    await expect(types.getByRole("button")).toHaveText([
        "Video",
        "Image",
        "Slideshow",
    ]);
    await page.setViewportSize({ width: 1218, height: 806 });
    await page.screenshot({
        path: "/tmp/cuepath-media-review/group-type-menu.png",
        fullPage: true,
    });
    await types.getByRole("button", { name: "Image", exact: true }).click();
    await expect(types).toHaveCount(0);
    await editor(page)
        .getByLabel("Group name", { exact: true })
        .fill(`Photos ${Date.now()}`);
    await expect(input(page)).toHaveAttribute(
        "accept",
        ".jpg,.jpeg,.png,.webp",
    );
    await expect(editor(page).getByLabel("Type", { exact: true })).toHaveCount(
        0,
    );
    await expect(
        editor(page).getByRole("button", {
            name: "Create slideshow",
            exact: true,
        }),
    ).toHaveCount(0);
    await input(page).setInputFiles(fixture("media-test.mp4"));
    await expect(editor(page).getByRole("alert")).toContainText(
        "Choose an image file for this group.",
    );
    await input(page).setInputFiles(fixture("sample-logo.png"));
    await expect(editor(page).locator(".media-item")).toHaveCount(1);
    await expect(editor(page).locator(".media-item")).toContainText(
        "sample-logo.png",
    );
    await page.screenshot({
        path: "/tmp/cuepath-media-review/image-group.png",
        fullPage: true,
    });
    await expect(
        editor(page).getByRole("button", {
            name: "Edit slideshow",
            exact: true,
        }),
    ).toHaveCount(0);
    await expect(
        editor(page).getByRole("button", { name: "Play preview", exact: true }),
    ).toHaveCount(0);
});

test("slideshow Preview can be tested before Live then stays still while text is prepared and published", async ({
    page,
}) => {
    await signIn(page);
    await tab(page, "Video").click();
    await createGroup(page, `Preview isolation ${Date.now()}`, "Slideshow");
    const library = await page.evaluate(async () =>
        (await fetch("/studio/media")).json(),
    );
    const images = ["slide-1.png", "slide-2.png"].map((title) =>
        library.assets.find((a) => a.title === title && a.status === "ready"),
    );
    if (
        !(await editor(page)
            .getByLabel("Slideshow name", { exact: true })
            .isVisible())
    )
        await editor(page)
            .getByRole("button", { name: "Edit group", exact: true })
            .click();
    await editor(page)
        .getByLabel("Slideshow name", { exact: true })
        .fill("Preview isolation");
    await editor(page)
        .getByRole("button", { name: "Workspace images", exact: true })
        .click();
    for (const image of images)
        await page
            .getByRole("dialog")
            .getByRole("button", { name: `Add ${image.title}`, exact: true })
            .click();
    await page
        .getByRole("dialog")
        .getByRole("button", { name: "Done", exact: true })
        .click();
    await editor(page).locator(".slideshow-options summary").click();
    await editor(page)
        .getByLabel("Seconds per image", { exact: true })
        .fill("2");
    await editor(page)
        .getByRole("button", { name: "Save slideshow", exact: true })
        .click();
    await expect(editor(page).locator(".slideshow-editor")).toHaveCount(1);
    const preview = page.locator(
        ".monitor:not(.live-monitor) .media-buffer:not(.prepared) .slideshow-layer img:last-of-type",
    );
    const liveImage = page.locator(
        ".live-monitor .media-buffer:not(.prepared) .slideshow-layer img:last-of-type",
    );
    await expect(preview).toHaveAttribute("alt", images[0].title);
    await editor(page)
        .getByRole("button", { name: "Play preview", exact: true })
        .click();
    await expect(preview).toHaveAttribute("alt", images[1].title);
    await editor(page)
        .getByRole("button", { name: "Pause preview", exact: true })
        .click();
    await editor(page)
        .getByRole("button", { name: "Preview slide 2", exact: true })
        .click();
    await editor(page)
        .getByRole("button", { name: "Preview slide 1", exact: true })
        .click();
    await expect(preview).toHaveAttribute("alt", images[0].title);
    await page.getByRole("button", { name: "Send Live", exact: true }).click();
    await expect(
        editor(page).getByRole("button", { name: "Play preview", exact: true }),
    ).toBeDisabled();
    await expect(liveImage).toHaveAttribute("alt", images[1].title);
    await expect(preview).toHaveAttribute("alt", images[0].title);
    const outputUrl = await outputLink(page);
    await tab(page, "Excerpts").click();
    await expect(preview).toHaveCount(1);
    await expect(
        page.locator(".monitor:not(.live-monitor) .media-preparing"),
    ).toHaveCount(0);
    const frame = await preview.getAttribute("alt");
    const nextFrame = images.find((image) => image.title !== frame).title;
    await expect(liveImage).toHaveAttribute("alt", nextFrame, {
        timeout: 6000,
    });
    await expect(preview).toHaveAttribute("alt", frame);
    const before = await readProgrammeState(page, outputUrl);
    const published = await page.evaluate(async () => {
        const cookie = document.cookie
            .split("; ")
            .find((c) => c.startsWith("XSRF-TOKEN="));
        const response = await fetch("/studio/live", {
            method: "POST",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-XSRF-TOKEN": decodeURIComponent(cookie.slice(11)),
            },
            body: JSON.stringify({
                kind: "excerpt",
                title: "Slideshow overlay",
                sections: [],
                config: {
                    body: "Words over the slideshow",
                    reference: "",
                    template: "plain",
                    layout: "quarter",
                    background: "#172239",
                    foreground: "#FFFFFF",
                    accent: "#B89A5A",
                    logo_id: null,
                    font_size: 86,
                    transparent: true,
                },
            }),
        });
        if (!response.ok) throw Error(await response.text());
        return response.json();
    });
    expect(published.background.playback_id).toBe(
        before.background.playback_id,
    );
    expect(published.background.anchor_at).toBe(before.background.anchor_at);
    expect(published.background.playing).toBe(true);
    await expect(page.locator(".live-monitor .card-body")).toHaveText(
        "Words over the slideshow",
    );
    await expect(preview).toHaveAttribute("alt", frame);
    await page.screenshot({
        path: "/tmp/cuepath-media-review/still-slideshow-preview.png",
        fullPage: true,
    });
});
