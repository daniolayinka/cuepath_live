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
    await page
        .getByRole("button", { name: /Create studio|Open studio/ })
        .click();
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
async function createGroup(page, name) {
    const workspace = page.locator(".media-workspace:visible");
    await workspace
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    await workspace.getByLabel("Group name", { exact: true }).fill(name);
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
    await page
        .getByRole("button", { name: "OBS output link", exact: true })
        .click();
    const url = await page
        .getByLabel("OBS output URL", { exact: true })
        .inputValue();
    await page
        .getByRole("button", { name: "Close dialog", exact: true })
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
    await page
        .locator(".media-workspace:visible")
        .getByRole("button", { name: "Send background to Live", exact: true })
        .click();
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
    await page
        .getByRole("button", { name: "OBS output link", exact: true })
        .click();
    const modal = page.locator(".modal");
    const link = await modal.locator("input[readonly]").first().inputValue();
    await modal
        .getByRole("button", { name: "Close dialog", exact: true })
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
    await page.getByRole("button", { name: "Design", exact: true }).click();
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
        .getByRole("button", { name: "Playback", exact: true })
        .click();
    await editor(page)
        .getByRole("button", { name: "Pause live", exact: true })
        .click();
    await expect.poll(() => video.evaluate((el) => el.paused)).toBe(true);
    await editor(page)
        .getByRole("button", { name: "Play live", exact: true })
        .click();
    await expect.poll(() => video.evaluate((el) => el.paused)).toBe(false);
    await page.screenshot({
        path: "/tmp/stream-assets-media-review/video.png",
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
        path: "/tmp/stream-assets-media-review/pdf-output.png",
        fullPage: true,
    });
    await page.screenshot({
        path: "/tmp/stream-assets-media-review/files.png",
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
        path: "/tmp/stream-assets-media-review/storage-removed.png",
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
        workspace.getByLabel("Group name", { exact: true }),
    ).toHaveValue(name);
    await expect(editor(page).locator(".media-item.chosen")).toHaveAttribute(
        "data-asset-id",
        originalId,
    );
    await expect(
        workspace.getByLabel("Group item", { exact: true }),
    ).toHaveCount(0);
    await page.screenshot({
        path: "/tmp/stream-assets-media-review/video-groups.png",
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
        path: "/tmp/stream-assets-media-review/file-groups.png",
        fullPage: true,
    });
    await tab(page, "Video").click();
    await workspace
        .getByRole("button", { name: "Delete group", exact: true })
        .click();
    await expect(
        workspace.locator(".library-item").filter({ hasText: name }),
    ).toHaveCount(0);
    await expect(
        editor(page).locator(`[data-asset-id="${originalId}"]`),
    ).toBeVisible();
});

test("background library updates preserve the group draft, item form, focus and preview player", async ({
    page,
}) => {
    await signIn(page);
    await uploadVideo(page);
    await editor(page)
        .getByRole("button", { name: "Playback", exact: true })
        .click();
    await editor(page)
        .getByRole("button", { name: "Play preview", exact: true })
        .click();
    const player = page.locator(".monitor:not(.live-monitor) video");
    await expect
        .poll(() => player.evaluate((el) => el.currentTime))
        .toBeGreaterThan(0.1);
    await player.evaluate((el) => (el.dataset.identity = "stable-preview"));
    await editor(page)
        .getByRole("button", { name: "Videos", exact: true })
        .click();
    await editor(page)
        .getByRole("button", { name: "Add item", exact: true })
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
        path: "/tmp/stream-assets-media-review/video-create-group.png",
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
        editor(page).getByLabel("Group name", { exact: true }),
    ).toHaveValue(name);
    await expect(
        editor(page).getByLabel("Item name", { exact: true }),
    ).toHaveValue("Unfinished public video");
    await expect(
        editor(page).getByLabel("Public link", { exact: true }),
    ).toHaveValue("https://example.test/pending.mp4");
    await tab(page, "Files").click();
    await workspace
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    await expect(
        editor(page).getByRole("heading", {
            name: "Create a group",
            exact: true,
        }),
    ).toBeVisible();
    await page.screenshot({
        path: "/tmp/stream-assets-media-review/files-create-group.png",
        fullPage: true,
    });
});
