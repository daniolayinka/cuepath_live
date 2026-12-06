import { test, expect } from "@playwright/test";

test.use({ ignoreHTTPSErrors: true });
const setupUrl = "https://newtribes-graphics.test/song-library-trial.html";
const sourceUrl = "https://app.cloudofworship.com/";
const trial = (page) => page.frameLocator("#stream-assets-song-library-trial");
const rawLyrics =
    "[Verse 1]\nA complete first line\nA complete second line\n\n[Chorus]\nThe chorus stays together\n\n[force-verse-break]\nA final section";
async function bookmark(page) {
    await page.goto(setupUrl);
    const link = page.getByRole("link", {
        name: "Check Cloud of Worship songs",
        exact: true,
    });
    await expect(link).toHaveAttribute("href", /^javascript:/);
    return link.getAttribute("href");
}
async function openSource(page) {
    await page.route("https://app.cloudofworship.com/**", (route) =>
        route.fulfill({
            contentType: "text/html",
            body: '<!doctype html><html><head><title>Isolated song cache fixture</title></head><body><button id="original">Original library</button></body></html>',
        }),
    );
    await page.goto(sourceUrl);
}
async function seed(page, withLibrary = true) {
    await page.evaluate(
        async ({ rawLyrics, withLibrary }) => {
            const db = await new Promise((resolve, reject) => {
                const request = indexedDB.open("WorshipCloudDatabase", 1);
                request.onupgradeneeded = () => {
                    if (withLibrary)
                        request.result
                            .createObjectStore("library", { keyPath: "id" })
                            .createIndex("type", "type");
                    request.result.createObjectStore("auth", { keyPath: "id" });
                };
                request.onsuccess = () => resolve(request.result);
                request.onerror = () => reject(request.error);
            });
            const transaction = db.transaction(
                withLibrary ? ["library", "auth"] : ["auth"],
                "readwrite",
            );
            transaction.objectStore("auth").put({
                id: "private-login-fixture",
                secret: "must-not-be-read",
            });
            if (withLibrary) {
                const library = transaction.objectStore("library");
                for (let index = 0; index < 40; index++)
                    library.put({
                        id: String(index),
                        type: "song",
                        content: {
                            id: String(index),
                            title:
                                index === 0
                                    ? '<img src=x onerror="window.injected=true">'
                                    : `Song ${String(index).padStart(3, "0")}`,
                            artist: "Test artist",
                            lyrics: index === 38 ? "" : rawLyrics,
                            verses:
                                index === 38
                                    ? ["Cached verse only"]
                                    : ["Verse 1", "Chorus"],
                        },
                    });
                library.put({
                    id: "slide",
                    type: "slide",
                    content: { title: "A slide, not a song" },
                });
            }
            await new Promise((resolve, reject) => {
                transaction.oncomplete = resolve;
                transaction.onerror = () => reject(transaction.error);
            });
            db.close();
            window.trialTransactions = [];
            const originalTransaction = IDBDatabase.prototype.transaction;
            IDBDatabase.prototype.transaction = function (
                stores,
                mode,
                ...rest
            ) {
                window.trialTransactions.push({ stores, mode });
                return originalTransaction.call(this, stores, mode, ...rest);
            };
            window.sourceKeyboardEvents = 0;
            window.addEventListener(
                "keydown",
                () => window.sourceKeyboardEvents++,
                true,
            );
            window.trialNetworkCalls = 0;
            window.fetch = () => {
                window.trialNetworkCalls++;
                throw Error("Trial must not fetch anything");
            };
            XMLHttpRequest.prototype.open = () => {
                window.trialNetworkCalls++;
                throw Error("Trial must not send a request");
            };
        },
        { rawLyrics, withLibrary },
    );
}
async function run(page, url) {
    await page.evaluate((bookmarkUrl) => {
        location.href = bookmarkUrl;
    }, url);
}

test("bookmark reads all cached songs without touching credentials, writing data or making requests", async ({
    page,
}) => {
    const url = await bookmark(page);
    await openSource(page);
    await seed(page);
    await page.locator("#original").focus();
    await run(page, url);
    const dialog = trial(page).getByRole("dialog", {
        name: "Cloud of Worship song library trial",
    });
    await expect(
        dialog.getByText("Cached songs found", { exact: true }).locator(".."),
    ).toContainText("40");
    await expect(
        dialog.getByText("With raw lyrics", { exact: true }).locator(".."),
    ).toContainText("39");
    await expect(
        dialog.getByText("Need lyric review", { exact: true }).locator(".."),
    ).toContainText("1");
    await dialog.getByLabel("Search cached songs").fill("Song 039");
    await dialog
        .getByRole("button", { name: "Song 039 Test artist", exact: true })
        .click();
    expect(await dialog.getByLabel("Cached song lyrics").textContent()).toBe(
        rawLyrics,
    );
    await expect(
        dialog.getByText(/Blank lines and section markers below are preserved/),
    ).toBeVisible();
    await dialog.getByLabel("Search cached songs").fill("img src");
    await dialog
        .getByRole("button", {
            name: '<img src=x onerror="window.injected=true"> Test artist',
            exact: true,
        })
        .click();
    expect(await page.evaluate(() => window.injected)).toBeUndefined();
    await expect(dialog.locator("img")).toHaveCount(0);
    await dialog.getByLabel("Search cached songs").press("Backspace");
    expect(await page.evaluate(() => window.sourceKeyboardEvents)).toBe(0);
    expect(await page.evaluate(() => window.trialNetworkCalls)).toBe(0);
    expect(await page.evaluate(() => window.trialTransactions)).toEqual([
        { stores: "library", mode: "readonly" },
    ]);
    await dialog.getByLabel("Search cached songs").fill("Song 039");
    await dialog
        .getByRole("button", { name: "Song 039 Test artist", exact: true })
        .click();
    await page.screenshot({
        path: "/tmp/stream-assets-song-trial-panel.png",
        fullPage: true,
    });
    await dialog
        .getByRole("button", { name: "Close library trial", exact: true })
        .click();
    await expect(page.locator("#stream-assets-song-library-trial")).toHaveCount(
        0,
    );
    await expect(page.locator("#original")).toBeFocused();
    const preserved = await page.evaluate(async () => {
        const db = await new Promise((resolve) => {
            const request = indexedDB.open("WorshipCloudDatabase");
            request.onsuccess = () => resolve(request.result);
        });
        const transaction = db.transaction(["library", "auth"], "readonly");
        const count = transaction.objectStore("library").count();
        const secret = transaction
            .objectStore("auth")
            .get("private-login-fixture");
        await new Promise((resolve) => (transaction.oncomplete = resolve));
        const result = {
            count: count.result,
            credentialsUntouched: secret.result.secret === "must-not-be-read",
        };
        db.close();
        return result;
    });
    expect(preserved).toEqual({ count: 41, credentialsUntouched: true });
});

test("an empty browser profile gets guidance without creating a song database", async ({
    page,
}) => {
    const url = await bookmark(page);
    await openSource(page);
    await run(page, url);
    await expect(
        trial(page).getByText(/No Cloud of Worship song cache was found/),
    ).toBeVisible();
    expect(
        await page.evaluate(async () =>
            (await indexedDB.databases()).map((db) => db.name),
        ),
    ).not.toContain("WorshipCloudDatabase");
});

test("an unknown cache schema stops instead of guessing song contents", async ({
    page,
}) => {
    const url = await bookmark(page);
    await openSource(page);
    await seed(page, false);
    await run(page, url);
    await expect(
        trial(page).getByText(/different library format/),
    ).toBeVisible();
    expect(await page.evaluate(() => window.trialTransactions)).toEqual([]);
    expect(await page.evaluate(() => window.trialNetworkCalls)).toBe(0);
});

test("setup page explains bookmark installation and the bookmark refuses another origin", async ({
    page,
}) => {
    await page.setViewportSize({ width: 1218, height: 806 });
    const url = await bookmark(page);
    await page
        .getByRole("link", {
            name: "Check Cloud of Worship songs",
            exact: true,
        })
        .click();
    await expect(page.locator("#bookmark-help")).toBeVisible();
    await page.screenshot({
        path: "/tmp/stream-assets-song-trial-setup.png",
        fullPage: true,
    });
    let message = "";
    page.on("dialog", async (dialog) => {
        message = dialog.message();
        await dialog.accept();
    });
    await run(page, url);
    await expect.poll(() => message).toContain("Open Cloud of Worship");
    await expect(page.getByRole("dialog")).toHaveCount(0);
});
