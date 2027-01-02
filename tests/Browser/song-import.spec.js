import { copyProgrammeLink } from "./copy-programme-link.js";
import { test, expect } from "@playwright/test";
const songEdit = (page) =>
    page.locator(".library-row:has(.library-item.selected) .library-edit");
const sourceOrigin = "https://app.cloudofworship.com";
const lyrics =
    "[Verse 1]\nFirst saved lyric line\nSecond saved lyric line\n\n[Chorus]\nA complete chorus\n[force-verse-break]\nFinal saved line";
async function signIn(page) {
    await page.goto("/login");
    if (await page.getByLabel("Your name", { exact: true }).isVisible()) {
        await page
            .getByLabel("Your name", { exact: true })
            .fill("Song import operator");
        await page.getByLabel("Confirm password").fill("Song-import-password!");
    }
    await page.getByLabel("Email address").fill("song-import@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Song-import-password!");
    await page.getByRole("button", { name: /Create studio|Sign in/ }).click();
    await expect(
        page.getByRole("navigation", { name: "Content sections" }),
    ).toBeVisible();
    await page.goto("/studio/songs/import");
    await expect(
        page.getByRole("heading", { name: "Import songs", exact: true }),
    ).toBeVisible();
}
async function sourcePage(context, songs) {
    const page = await context.newPage();
    await page.route("https://app.cloudofworship.com/**", (route) =>
        route.fulfill({
            contentType: "text/html",
            body: "<!doctype html><html><head><title>Isolated saved-song fixture</title></head><body>Cloud of Worship test library</body></html>",
        }),
    );
    await page.goto(sourceOrigin);
    await page.evaluate(async (songs) => {
        const database = await new Promise((resolve, reject) => {
            const request = indexedDB.open("WorshipCloudDatabase", 1);
            request.onupgradeneeded = () =>
                request.result
                    .createObjectStore("library", { keyPath: "id" })
                    .createIndex("type", "type");
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
        const transaction = database.transaction("library", "readwrite");
        for (const song of songs)
            transaction
                .objectStore("library")
                .put({ id: song.id, type: "song", content: song });
        await new Promise((resolve) => (transaction.oncomplete = resolve));
        database.close();
        window.sourceNetworkCalls = 0;
        window.fetch = () => {
            window.sourceNetworkCalls++;
            throw Error("The source library must stay read-only");
        };
    }, songs);
    return page;
}
async function runBookmark(source, bookmark) {
    await source.evaluate((url) => {
        location.href = url;
    }, bookmark);
    return source.frameLocator("#cuepath-song-library-import");
}
function confirmation(page) {
    return page.getByRole("checkbox", {
        name: /^I have reviewed the selected records/,
    });
}

test("signed-in bookmark transfers songs for scoped review, imports selection and skips duplicates on repeat", async ({
    page,
    context,
}) => {
    await signIn(page);
    const prefix = Date.now();
    const songs = [
        {
            id: `${prefix}-one`,
            title: `Imported one ${prefix}`,
            artist: "Artist credit",
            lyrics,
            churchId: "workspace-a",
        },
        {
            id: `${prefix}-two`,
            title: `Imported two ${prefix}`,
            artist: "Artist credit",
            lyrics: "Another complete song",
            churchId: "workspace-b",
        },
        {
            id: `${prefix}-three`,
            title: `Imported three ${prefix}`,
            artist: "Artist credit",
            lyrics: "A third complete song",
            churchId: "workspace-a",
        },
        {
            id: `${prefix}-bad`,
            title: `Unfinished song ${prefix}`,
            artist: "",
            lyrics: "",
            churchId: "",
        },
    ];
    const bookmark = await page
        .getByRole("link", { name: "Send songs to CuePath", exact: true })
        .getAttribute("href");
    const source = await sourcePage(context, songs);
    const panel = await runBookmark(source, bookmark);
    const popupPromise = context.waitForEvent("page");
    await panel
        .getByRole("button", { name: "Review in CuePath", exact: true })
        .click();
    const review = await popupPromise;
    await expect(
        review.getByText("4 cached records", { exact: false }),
    ).toBeVisible();
    await expect(
        review.getByLabel("Source workspace IDs", { exact: true }),
    ).toHaveValue("");
    await expect(
        review.getByRole("button", { name: "Import 0 songs", exact: true }),
    ).toBeDisabled();
    await review
        .getByLabel("Source workspace IDs", { exact: true })
        .selectOption("id:workspace-a");
    await expect(
        review.getByRole("checkbox", {
            name: `Select ${songs[0].title}`,
            exact: true,
        }),
    ).toBeChecked();
    await review
        .getByRole("button", { name: `Preview ${songs[0].title}`, exact: true })
        .click();
    expect(await review.getByLabel("Original song lyrics").textContent()).toBe(
        lyrics,
    );
    await expect(review.locator(".import-slide").first()).toContainText(
        "Verse 1",
    );
    await expect(review.locator(".import-slide").nth(1)).toContainText(
        "Chorus",
    );
    await confirmation(review).check();
    await review
        .getByRole("button", { name: "Import 2 songs", exact: true })
        .click();
    await expect(
        review
            .getByRole("status")
            .filter({ hasText: "2 imported · 0 skipped. Import complete." }),
    ).toBeVisible();
    await review.screenshot({
        path: "/tmp/cuepath-song-import-complete.png",
        fullPage: true,
    });
    await review
        .getByRole("button", { name: "Open Songs", exact: true })
        .click();
    await expect(
        review
            .getByRole("navigation", { name: "Content sections" })
            .getByRole("button", { name: "Songs", exact: true }),
    ).toHaveClass(/active/);
    await expect(
        review.locator(".library-item").filter({ hasText: songs[0].title }),
    ).toBeVisible();
    const sourceCount = await source.evaluate(async () => {
        const db = await new Promise((resolve) => {
            const request = indexedDB.open("WorshipCloudDatabase");
            request.onsuccess = () => resolve(request.result);
        });
        const transaction = db.transaction("library", "readonly");
        const count = transaction.objectStore("library").count();
        await new Promise((resolve) => (transaction.oncomplete = resolve));
        db.close();
        return count.result;
    });
    expect(sourceCount).toBe(4);
    expect(await source.evaluate(() => window.sourceNetworkCalls)).toBe(0);
    await panel
        .getByRole("button", { name: "Review in CuePath", exact: true })
        .click();
    await expect(
        review.getByText(/4 cached records.*1 new.*2 duplicates/),
    ).toBeVisible();
    await review
        .getByLabel("Source workspace IDs", { exact: true })
        .selectOption("ALL");
    await expect(
        review.getByRole("checkbox", {
            name: `Select ${songs[0].title}`,
            exact: true,
        }),
    ).toBeDisabled();
    await expect(
        review.getByRole("checkbox", {
            name: `Select ${songs[1].title}`,
            exact: true,
        }),
    ).toBeChecked();
    await expect(
        review.getByRole("checkbox", {
            name: `Select ${songs[3].title}`,
            exact: true,
        }),
    ).toBeDisabled();
    await review.screenshot({
        path: "/tmp/cuepath-song-import-review.png",
        fullPage: true,
    });
    await review.setViewportSize({ width: 390, height: 844 });
    expect(
        await review.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
    ).toBe(true);
    await review.close();
    await source.close();
});

test("transfer-file fallback safely retries a committed request without creating another song", async ({
    page,
}) => {
    await signIn(page);
    const prefix = Date.now();
    const song = {
        id: `retry-${prefix}`,
        title: `Retry song ${prefix}`,
        artist: "Artist",
        lyrics,
        churchId: "workspace-a",
    };
    await page.getByLabel("Song transfer file", { exact: true }).setInputFiles({
        name: "transfer.json",
        mimeType: "application/json",
        buffer: Buffer.from(
            JSON.stringify({
                source: "cloudofworship",
                version: 1,
                songs: [song],
            }),
        ),
    });
    await expect(
        page.getByRole("checkbox", {
            name: `Select ${song.title}`,
            exact: true,
        }),
    ).toBeChecked();
    let aborted = false;
    await page.route("**/studio/songs/import", async (route) => {
        if (route.request().method() !== "POST" || aborted)
            return route.continue();
        aborted = true;
        await route.fetch();
        await route.abort("failed");
    });
    await confirmation(page).check();
    await page
        .getByRole("button", { name: "Import 1 songs", exact: true })
        .click();
    await expect(page.getByRole("alert")).toContainText("Import paused.");
    await page
        .getByRole("button", { name: "Retry import", exact: true })
        .click();
    await expect(
        page
            .getByRole("status")
            .filter({ hasText: "1 imported · 0 skipped. Import complete." }),
    ).toBeVisible();
    const found = await page.evaluate(async (title) => {
        const data = await (
            await fetch("/studio/library", {
                headers: { Accept: "application/json" },
            })
        ).json();
        return data.items.filter((item) => item.title === title).length;
    }, song.title);
    expect(found).toBe(1);
});

test("long songs open the lyrics editor immediately and personal bookmarks survive reload", async ({
    page,
}) => {
    await signIn(page);
    const title = `Bookmarked long song ${Date.now()}`;
    const longLyrics = Array.from(
        { length: 35 },
        (_, i) => `Verse ${i + 1}\nSaved lyric number ${i + 1}`,
    ).join("\n\n");
    await page.getByLabel("Song transfer file", { exact: true }).setInputFiles({
        name: "songs.json",
        mimeType: "application/json",
        buffer: Buffer.from(
            JSON.stringify({
                source: "cloudofworship",
                version: 1,
                songs: [
                    {
                        id: title,
                        title,
                        artist: "Choir",
                        lyrics: longLyrics,
                        churchId: "one",
                    },
                ],
            }),
        ),
    });
    await confirmation(page).check();
    await page
        .getByRole("button", { name: "Import 1 songs", exact: true })
        .click();
    await page.getByRole("button", { name: "Open Songs", exact: true }).click();
    const song = page.locator(".library-item").filter({ hasText: title });
    await song.click();
    await songEdit(page).click();
    const lyricsField = page.getByLabel("Lyrics", { exact: true });
    await expect(lyricsField).toBeFocused();
    await expect(lyricsField).toBeInViewport();
    await expect(lyricsField).toHaveValue(longLyrics);
    await page.setViewportSize({ width: 1218, height: 806 });
    expect(
        await lyricsField.evaluate((el) => el.getBoundingClientRect().height),
    ).toBeGreaterThan(330);
    await expect(
        page.getByRole("button", { name: "Save changes", exact: true }),
    ).toHaveCount(1);
    await expect(
        page.getByRole("button", { name: "Save lyrics", exact: true }),
    ).toHaveCount(0);
    await expect(page.locator(".workspace-footer")).toHaveCount(0);
    expect(
        await page.evaluate(() => document.documentElement.scrollHeight),
    ).toBeLessThanOrEqual(806);
    await page.screenshot({
        path: "/tmp/cuepath-compact-lyrics.png",
        fullPage: true,
    });
    await page.getByLabel("Profile menu", { exact: true }).click();
    await expect(
        page.getByRole("button", { name: "Team members", exact: true }),
    ).toBeVisible();
    await page.locator(".presentation-heading").click();
    await expect(
        page.getByRole("button", { name: "Team members", exact: true }),
    ).not.toBeVisible();
    await page.setViewportSize({ width: 1456, height: 806 });
    await lyricsField.fill(`${longLyrics}\n\nA changed ending`);
    await page
        .getByRole("button", { name: "Save changes", exact: true })
        .click();
    await expect(page.getByRole("button", { name: "All songs", exact: true })).toHaveAttribute("aria-pressed", "true");
    await page.getByRole("button", { name: "All songs", exact: true }).click();
    await page.locator(".library-item").filter({ hasText: title }).click();
    await expect(page.locator(".song-slide")).toHaveCount(37);
    const bookmark = page.getByRole("button", {
        name: `Bookmark ${title}`,
        exact: true,
    });
    await bookmark.click();
    await expect(bookmark).toHaveAttribute("aria-pressed", "true");
    await page.getByRole("button", { name: "Bookmarked", exact: true }).click();
    await expect(song).toBeVisible();
    await page.reload();
    await page.getByRole("button", { name: "Bookmarked", exact: true }).click();
    await expect(
        page.getByRole("button", { name: `Bookmark ${title}`, exact: true }),
    ).toHaveAttribute("aria-pressed", "true");
    await page.locator(".library-item").filter({ hasText: title }).click();
    await expect(page.locator(".monitor .kind-song .card-accent")).toHaveCount(
        0,
    );
    const editorWidth = await page
        .locator(".workspace > .editor")
        .evaluate((el) => el.getBoundingClientRect().width);
    expect(editorWidth).toBeGreaterThan(450);
    await page.screenshot({
        path: "/tmp/cuepath-song-bookmarks.png",
        fullPage: true,
    });
    await page
        .getByRole("button", { name: `Bookmark ${title}`, exact: true })
        .click();
    await expect(
        page.locator(".library-item").filter({ hasText: title }),
    ).toHaveCount(0);
});

test("one Save song action persists a new song title, lyrics, artist and design", async ({
    page,
}) => {
    page.on("dialog", (dialog) => dialog.accept());
    await signIn(page);
    await page.goto("/?section=song");
    await page.getByRole("button", { name: "Create", exact: true }).click();
    await page
        .getByRole("button", { name: "Create song", exact: true })
        .click();
    const title = `Single save song ${Date.now()}`;
    const words = "First line\nSecond line\n\nA chorus to keep";
    await page.getByLabel("Song title", { exact: true }).fill(title);
    await page.getByLabel("Author or artist").fill("Test choir");
    await page.getByLabel("Lyrics", { exact: true }).fill(words);
    await expect(
        page
            .getByRole("region", { name: "Song editor" })
            .locator(".display-controls"),
    ).toHaveCount(0);
    await page.getByRole("button", { name: "Save song", exact: true }).click();
    await expect(page.getByRole("button", { name: "All songs", exact: true })).toHaveAttribute("aria-pressed", "true");
    await page.getByRole("button", { name: "All songs", exact: true }).click();
    await page.locator(".library-item").filter({ hasText: title }).click();
    await expect(songEdit(page)).toBeVisible();
    await expect(page.locator(".song-slide")).toHaveCount(3);
    await page.getByRole("button", { name: "Italic", exact: true }).click();
    await page
        .getByLabel("Screen format", { exact: true })
        .selectOption("left");
    await expect(page.locator(".appearance-status")).toHaveText(
        "Appearance saved",
    );
    await expect(
        page.locator(".notification-region .banner.success"),
    ).toHaveCount(0);
    await page.screenshot({
        path: "/tmp/cuepath-inline-saved.png",
        fullPage: true,
    });
    await expect(
        page.getByRole("button", { name: "Save changes", exact: true }),
    ).toHaveCount(0);
    await songEdit(page).click();
    await page
        .getByLabel("Song title", { exact: true })
        .fill(title + " edited");
    await expect(
        page.getByRole("button", { name: "Save changes", exact: true }),
    ).toBeEnabled();
    await page.getByRole("button", { name: "Cancel", exact: true }).click();
    await expect(page.getByLabel("Song title", { exact: true })).toHaveCount(0);
    const saved = await page.evaluate(async (title) => {
        const data = await (
            await fetch("/studio/library", {
                headers: { Accept: "application/json" },
            })
        ).json();
        return data.items.find((item) => item.title === title);
    }, title);
    expect(saved.artist).toBe("Test choir");
    expect(saved.lyrics).toBe(words);
    expect(saved.config.italic).toBe(true);
    expect(saved.config.layout).toBe("left");
    await page.getByRole("button", { name: "Send Live", exact: true }).click();
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        title,
    );
    await expect(page.locator('.song-slides [aria-label="Live"]')).toHaveCount(
        1,
    );
    await expect(
        page.locator(".notification-region .banner.success"),
    ).toHaveCount(0);
    await expect(page.getByText("Sent to Live.", { exact: true })).toHaveCount(
        0,
    );
    await page.getByRole("button", { name: "Outputs", exact: true }).click();
    await page.getByText("Programme link", { exact: true }).click();
    await page.getByRole("button", { name: "Copy programme link", exact: true }).click();
    await expect(page.locator('.broadcast [role="status"]')).toHaveText(
        "Live output link copied.",
    );
    await page
        .getByRole("button", { name: "Dismiss Outputs", exact: true })
        .click();
    await songEdit(page).click();
    await page
        .getByLabel("Lyrics", { exact: true })
        .fill(words + "\nA change that must survive");
    await page.route("**/studio/items/*/content", (route) =>
        route.request().method() === "PATCH"
            ? route.fulfill({
                  status: 422,
                  contentType: "application/json",
                  body: JSON.stringify({ message: "Please review the song." }),
              })
            : route.continue(),
    );
    await page
        .getByRole("button", { name: "Save changes", exact: true })
        .click();
    await expect(page.getByLabel("Lyrics", { exact: true })).toHaveValue(
        words + "\nA change that must survive",
    );
    await expect(page.getByRole("alert")).toContainText(
        "Please review the song.",
    );
    await page.waitForTimeout(8500);
    await expect(page.getByRole("alert")).toContainText(
        "Please review the song.",
    );
    await page
        .getByRole("button", { name: "Dismiss error", exact: true })
        .click();
    await expect(page.getByRole("alert")).toHaveCount(0);
});

test("song slides use smaller margins and fit long lyrics into the larger text area", async ({
    page,
    context,
}) => {
    await signIn(page);
    const title = `Roomy lyrics ${Date.now()}`;
    const lines = Array.from({ length: 22 }, (_, index) =>
        index % 2
            ? "There is no place for argument"
            : "You are God from beginning to the end",
    ).join("\n");
    const config = {
        template: "plain",
        layout: "full",
        background: "#172239",
        foreground: "#FFFFFF",
        accent: "#B89A5A",
        logo_id: null,
        font_size: 86,
        body: "",
        reference: "",
    };
    async function post(url, body) {
        return page.evaluate(
            async ({ url, body }) => {
                const cookie = document.cookie
                    .split("; ")
                    .find((c) => c.startsWith("XSRF-TOKEN="));
                const response = await fetch(url, {
                    method: "POST",
                    headers: {
                        Accept: "application/json",
                        "Content-Type": "application/json",
                        "X-XSRF-TOKEN": decodeURIComponent(cookie.slice(11)),
                    },
                    body: JSON.stringify(body),
                });
                if (!response.ok) throw Error(await response.text());
                return response.json();
            },
            { url, body },
        );
    }
    await post("/studio/items", {
        kind: "song",
        title,
        lyrics: lines,
        artist: "",
        sections: [],
        config,
    });
    await page.goto("/?section=song");
    await page.locator(".library-item").filter({ hasText: title }).click();
    await page
        .getByRole("button", { name: "Preview lyrics 1", exact: true })
        .click();
    const preview = page.locator(
        ".monitor:not(.live-monitor) .kind-song .card-body",
    );
    await expect(preview).toContainText(lines);
    expect(
        await preview.evaluate((el) =>
            parseFloat(getComputedStyle(el).fontSize),
        ),
    ).toBeGreaterThanOrEqual(32);
    await expect(
        page.locator(".monitor:not(.live-monitor) .kind-song .text-card"),
    ).toHaveCSS("padding", "20px");
    await page.getByRole("button", { name: "Send Live", exact: true }).click();
    await page.getByRole("button", { name: "Outputs", exact: true }).click();
    const link = await copyProgrammeLink(page);
    await page
        .getByRole("button", { name: "Dismiss Outputs", exact: true })
        .click();
    const output = await context.newPage();
    await output.goto(link);
    const body = output.locator(".kind-song .card-body");
    await expect(body).toContainText(lines);
    expect(
        await body.evaluate((el) => parseFloat(getComputedStyle(el).fontSize)),
    ).toBeGreaterThanOrEqual(32);
    async function fitsCard() {
        const bounds = await output
            .locator(".kind-song .text-card")
            .evaluate((card) => {
                const c = card.getBoundingClientRect(),
                    t = card
                        .querySelector(".card-body")
                        .getBoundingClientRect();
                return {
                    fits:
                        t.top >= c.top - 1 &&
                        t.bottom <= c.bottom + 1 &&
                        t.left >= c.left - 1 &&
                        t.right <= c.right + 1,
                };
            });
        expect(bounds.fits).toBe(true);
    }
    await fitsCard();
    await output.setViewportSize({ width: 1920, height: 1080 });
    await expect
        .poll(() =>
            output.locator(".canvas").evaluate((el) => {
                const box = el.getBoundingClientRect();
                return [
                    Math.round(box.x),
                    Math.round(box.y),
                    Math.round(box.width),
                    Math.round(box.height),
                ];
            }),
        )
        .toEqual([0, 0, 1920, 1080]);
    await output.screenshot({
        path: "/tmp/cuepath-song-padding-review/native-1920-song.png",
    });
    await page.setViewportSize({ width: 1218, height: 806 });
    await page.screenshot({
        path: "/tmp/cuepath-song-padding-review/full-song.png",
        fullPage: true,
    });
    for (const layout of ["left", "right", "quarter"]) {
        await post("/studio/live", {
            kind: "song",
            title,
            sections: [
                {
                    label: "Verse",
                    text: "You are God\nFrom beginning to the end\nThere is no place for argument",
                },
            ],
            config: { ...config, layout },
        });
        await expect(output.locator(`.kind-song.layout-${layout}`)).toHaveCount(
            1,
        );
        await expect(output.locator(".kind-song")).toHaveCount(1);
        await expect(output.locator(".kind-song .text-card")).toHaveCSS(
            "padding",
            layout === "quarter" ? "7px 17px" : "17px",
        );
        await fitsCard();
    }
    await post("/studio/live", {
        kind: "excerpt",
        title: "Unchanged excerpt spacing",
        sections: [],
        config: { ...config, body: "Excerpt text" },
    });
    await expect(output.locator(".kind-excerpt .text-card")).toHaveCSS(
        "padding",
        "95px 140px",
    );
    await output.close();
});

test("song Create tab keeps a text-only draft independent of presentation, output and reload", async ({
    page,
}) => {
    await signIn(page);
    await page.goto("/?section=song");
    const prefix = `Independent ${Date.now()}`;
    const select = async (title) => {
        await page
            .getByRole("button", { name: "All songs", exact: true })
            .click();
        await page.locator(".library-item").filter({ hasText: title }).click();
    };
    const create = async (title, words) => {
        await page
            .getByRole("button", { name: "All songs", exact: true })
            .click();
        await page.getByRole("button", { name: "Create", exact: true }).click();
        await page
            .getByRole("button", { name: "Create song", exact: true })
            .click();
        await page.getByLabel("Song title", { exact: true }).fill(title);
        await page.getByLabel("Author or artist").fill("Review choir");
        await page.getByLabel("Lyrics", { exact: true }).fill(words);
        await page
            .getByRole("button", { name: "Save song", exact: true })
            .click();
        await expect(page.getByRole("button", { name: "All songs", exact: true })).toHaveAttribute("aria-pressed", "true");
    };
    const first = prefix + " first",
        second = prefix + " second";
    await create(first, "Original first line\nSecond line\n\nFirst chorus");
    await create(second, "Second song words");
    await select(first);
    await page
        .getByLabel("Screen format", { exact: true })
        .selectOption("left");
    await page.getByRole("button", { name: "Italic", exact: true }).click();
    await expect(page.locator(".appearance-status")).toHaveText(
        "Appearance saved",
    );
    await page
        .getByRole("button", { name: `Edit ${first}`, exact: true })
        .click();
    await expect(page.getByLabel("Lyrics", { exact: true })).toHaveValue(
        "Original first line\nSecond line\n\nFirst chorus",
    );
    await page
        .getByLabel("Lyrics", { exact: true })
        .fill("Revised first verse\nAnother line\n\nRevised chorus");
    await expect(
        page.locator(".song-library-filters .editor-draft-dot"),
    ).toHaveCount(1);
    await expect(
        page.locator(".song-library-editor .display-controls"),
    ).toHaveCount(0);
    await select(second);
    await page
        .getByRole("button", { name: "Preview lyrics 1", exact: true })
        .click();
    await page.getByRole("button", { name: "Send Live", exact: true }).click();
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second song words",
    );
    await page.getByRole("button", { name: "Create", exact: true }).click();
    await expect(page.getByLabel("Song title", { exact: true })).toHaveValue(
        first,
    );
    await expect(page.getByLabel("Lyrics", { exact: true })).toHaveValue(
        "Revised first verse\nAnother line\n\nRevised chorus",
    );
    await page.reload();
    await expect(page.getByLabel("Lyrics", { exact: true })).toHaveValue(
        "Revised first verse\nAnother line\n\nRevised chorus",
    );
    await expect(page.locator(".presentation-title h2")).toHaveText(second);
    let releaseSave;
    const heldSave = new Promise((resolve) => {
        releaseSave = resolve;
    });
    await page.route(
        "**/studio/items/*/content",
        async (route) => {
            await heldSave;
            await route.continue();
        },
        { times: 1 },
    );
    await page
        .getByRole("button", { name: "Save changes", exact: true })
        .click();
    const savingRail = page.getByRole("navigation", {
        name: "Content sections",
    });
    await savingRail
        .getByRole("button", { name: "Excerpts", exact: true })
        .click();
    await savingRail
        .getByRole("button", { name: "Songs", exact: true })
        .click();
    await expect(page.getByLabel("Lyrics", { exact: true })).toBeDisabled();
    releaseSave();

    await expect(page.getByRole("button", { name: "All songs", exact: true })).toHaveAttribute("aria-pressed", "true");
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("Second song words");
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second song words",
    );
    const stored = await page.evaluate(
        async (title) =>
            (
                await (
                    await fetch("/studio/library", {
                        headers: { Accept: "application/json" },
                    })
                ).json()
            ).items.find((item) => item.title === title),
        first,
    );
    expect(stored.config.layout).toBe("left");
    expect(stored.config.italic).toBe(true);
    expect(stored.sections.map((section) => section.text)).toEqual([
        "Revised first verse\nAnother line",
        "Revised chorus",
    ]);
    await select(first);
    await page
        .getByRole("button", { name: "Preview lyrics 1", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("Revised first verse\nAnother line");
    await page
        .getByRole("button", { name: `Edit ${first}`, exact: true })
        .click();
    await page
        .getByLabel("Lyrics", { exact: true })
        .fill("Saved again independently");
    await page
        .getByRole("button", { name: "Save changes", exact: true })
        .click();
    await expect(page.getByRole("button", { name: "All songs", exact: true })).toHaveAttribute("aria-pressed", "true");
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("Revised first verse\nAnother line");
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second song words",
    );
    await page.getByRole("button", { name: "Cancel", exact: true }).click();
    await page.getByRole("button", { name: "Create", exact: true }).click();
    await page
        .getByRole("button", { name: "Create song", exact: true })
        .click();
    await page
        .getByLabel("Song title", { exact: true })
        .fill(prefix + " new draft");
    await page.getByLabel("Lyrics", { exact: true }).fill("Unfinished words");
    const rail = page.getByRole("navigation", { name: "Content sections" });
    await rail.getByRole("button", { name: "Excerpts", exact: true }).click();
    await rail.getByRole("button", { name: "Songs", exact: true }).click();
    await expect(page.getByLabel("Song title", { exact: true })).toHaveValue(
        prefix + " new draft",
    );
    await expect(page.getByLabel("Lyrics", { exact: true })).toHaveValue(
        "Unfinished words",
    );
    await page.setViewportSize({ width: 390, height: 844 });
    await expect
        .poll(() =>
            page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        )
        .toBe(true);
    await expect(
        page.getByRole("button", { name: "Create", exact: true }),
    ).toBeVisible();
});

test("appearance autosaves and dark mode persists without changing the graphic", async ({
    page,
}) => {
    await signIn(page);
    await page.goto("/?section=song");
    await page.getByRole("button", { name: "Create", exact: true }).click();
    await page
        .getByRole("button", { name: "Create song", exact: true })
        .click();
    const title = `Autosave ${Date.now()}`;
    await page.getByLabel("Song title", { exact: true }).fill(title);
    await page.getByLabel("Lyrics", { exact: true }).fill("A verse to display");
    await page.getByRole("button", { name: "Save song", exact: true }).click();
    await expect(page.getByRole("button", { name: "All songs", exact: true })).toHaveAttribute("aria-pressed", "true");
    await page.getByRole("button", { name: "All songs", exact: true }).click();
    await expect(
        page.getByRole("button", { name: "Create song", exact: true }),
    ).toBeHidden();
    await page.locator(".library-item").filter({ hasText: title }).click();
    await page
        .getByLabel("Screen format", { exact: true })
        .selectOption("right");
    await expect(page.locator(".appearance-status")).toHaveText(
        "Appearance saved",
    );
    await expect(
        page.getByRole("button", { name: "Save appearance", exact: true }),
    ).toBeHidden();
    const canvas = page.locator(".monitor:not(.live-monitor) .canvas").first();
    const graphicStyle = () =>
        canvas.locator(".graphic").evaluate((element) => ({
            style: element.getAttribute("style"),
            background: getComputedStyle(element).backgroundColor,
            text: element.textContent,
        }));
    const before = await graphicStyle();
    await page.locator(".profile-menu summary").click();
    await page
        .getByRole("button", { name: "Use Dark theme", exact: true })
        .click();
    await expect(page.locator(".studio-app")).toHaveClass(/dark-mode/);
    expect(await graphicStyle()).toEqual(before);
    await page.reload();
    await expect(page.locator(".studio-app")).toHaveClass(/dark-mode/);
    await expect(page.getByLabel("Screen format", { exact: true })).toHaveValue(
        "right",
    );
    await page.screenshot({
        path: "/tmp/cuepath-dark-mode.png",
        fullPage: true,
    });
    await page.locator(".profile-menu summary").click();
    await page
        .getByRole("button", { name: "Use Aurora theme", exact: true })
        .click();
    await expect(page.locator(".studio-app")).toHaveClass(/aurora-mode/);
    await expect(page.locator(".studio-app")).not.toHaveClass(/dark-mode/);
    expect(await graphicStyle()).toEqual(before);
    await page.reload();
    await expect(page.locator(".studio-app")).toHaveClass(/aurora-mode/);
    await expect(page.getByLabel("Screen format", { exact: true })).toHaveValue(
        "right",
    );
});
