import { test, expect } from "@playwright/test";
async function login(page) {
    page.on("dialog", (dialog) => dialog.accept());
    await page.goto("/login");
    if (await page.getByLabel("Your name", { exact: true }).isVisible()) {
        await page
            .getByLabel("Your name", { exact: true })
            .fill("Library operator");
        await page.getByLabel("Confirm password").fill("Song-import-password!");
    }
    await page.getByLabel("Email address").fill("song-import@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Song-import-password!");
    await page
        .getByRole("button", { name: /Create studio|Sign in/ })
        .click();
    await expect(
        page.getByRole("navigation", { name: "Content sections" }),
    ).toBeVisible();
}
const section = (page, name) =>
    page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name, exact: true });
for (const [label, kind] of [
    ["Excerpts", "excerpt"],
    ["Lower thirds", "lower_third"],
    ["Ticker", "ticker"],
]) {
    test(`${label} keeps library editing separate from presentation and live`, async ({
        page,
    }) => {
        const errors = [];
        page.on("pageerror", (error) => errors.push(error.message));
        await login(page);
        await section(page, label).click();
        const library = page.locator(
            kind === "ticker"
                ? ".ticker-workspace > .library"
                : ".workspace > .library",
        );
        const middle = page.locator(
            kind === "ticker"
                ? ".ticker-workspace > .editor"
                : ".workspace > .editor",
        );
        const editor = library.getByRole("region", { name: "Group editor" });
        const name = `Library ${kind} ${Date.now()}`;
        const firstWords = `First ${kind} ${Date.now()}`;
        const create = async (suffix, words) => {
            await library
                .getByRole("button", { name: "Create", exact: true })
                .click();
            await library
                .getByRole("button", { name: "Create group", exact: true })
                .click();
            await editor
                .getByLabel("Group name", { exact: true })
                .fill(`${name} ${suffix}`);
            await editor
                .getByRole("button", {
                    name: `Add ${kind === "ticker" ? "message" : kind === "excerpt" ? "excerpt" : "name"}`,
                    exact: true,
                })
                .click();
            await editor
                .getByLabel(
                    kind === "ticker"
                        ? "Message 1"
                        : kind === "excerpt"
                          ? "Excerpt 1"
                          : "Speaker name 1",
                    { exact: true },
                )
                .fill(words);
            await editor
                .getByRole("button", { name: "Save group", exact: true })
                .click();
            await expect(library.getByRole("button", { name: "All groups", exact: true })).toHaveAttribute("aria-pressed", "true");
        };
        const choose = async (suffix) => {
            await library
                .getByRole("button", { name: "All groups", exact: true })
                .click();
            await library
                .locator(".library-item")
                .filter({ hasText: `${name} ${suffix}` })
                .click();
        };
        await create("first", firstWords);
        await create("second", "Second presentation words");
        await choose("first");
        await expect(middle).toContainText(firstWords);
        await page
            .getByRole("button", { name: "Send Live", exact: true })
            .click();
        await library
            .getByRole("button", { name: `Edit ${name} second`, exact: true })
            .click();
        await editor
            .getByLabel(
                kind === "ticker"
                    ? "Message 1"
                    : kind === "excerpt"
                      ? "Excerpt 1"
                      : "Speaker name 1",
                { exact: true },
            )
            .fill("Revised independent content");
        await choose("first");
        await library
            .getByRole("button", {
                name: `Bookmark ${name} first`,
                exact: true,
            })
            .click();
        await library
            .getByRole("button", { name: "Bookmarked", exact: true })
            .click();
        await expect(
            library
                .locator(".library-item")
                .filter({ hasText: `${name} first` }),
        ).toBeVisible();
        await expect(
            library
                .locator(".library-item")
                .filter({ hasText: `${name} second` }),
        ).toHaveCount(0);
        await library
            .getByRole("button", { name: "Create", exact: true })
            .click();
        await expect(
            editor.getByLabel(
                kind === "ticker"
                    ? "Message 1"
                    : kind === "excerpt"
                      ? "Excerpt 1"
                      : "Speaker name 1",
                { exact: true },
            ),
        ).toHaveValue("Revised independent content");
        await page.reload();
        await expect(
            editor.getByLabel(
                kind === "ticker"
                    ? "Message 1"
                    : kind === "excerpt"
                      ? "Excerpt 1"
                      : "Speaker name 1",
                { exact: true },
            ),
        ).toHaveValue("Revised independent content");
        await editor
            .getByRole("button", { name: "Save changes", exact: true })
            .click();
        await expect(library.getByRole("button", { name: "All groups", exact: true })).toHaveAttribute("aria-pressed", "true");
        if (kind !== "ticker") {
            await expect(middle).toContainText(firstWords);
            await expect(page.locator(".live-monitor .canvas")).toContainText(
                firstWords,
            );
        } else {
            await choose("first");
            await expect(middle).toContainText(firstWords);
            await expect(page.locator(".live-monitor")).toContainText(
                firstWords,
            );
        }
        await choose("second");
        await expect(middle).toContainText("Revised independent content");
        if (kind === "lower_third") {
            await library
                .getByRole("button", {
                    name: `Edit ${name} second`,
                    exact: true,
                })
                .click();
            await editor
                .getByLabel("Title 1", { exact: true })
                .fill("New organisation");
            await editor
                .getByRole("button", { name: "Save changes", exact: true })
                .click();
            await expect(middle).toContainText("New organisation");
            await expect(
                page
                    .locator(".monitor:not(.live-monitor) .tag-subtitle")
                    .last(),
            ).toHaveText("New organisation");
            await expect(page.locator(".live-monitor .canvas")).toContainText(
                firstWords,
            );
        }
        expect(errors).toEqual([]);
    });
}

test("Bible bookmarks and recents reopen licensed verse references without changing Live", async ({
    page,
}) => {
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.route("https://pkg.api.bible/**", (route) =>
        route.fulfill({ body: "", contentType: "text/javascript" }),
    );
    await page.route("**/studio/bible/**", async (route) => {
        const path = new URL(route.request().url()).pathname;
        const data = path.endsWith("translations")
            ? [{ code: "NIV", name: "Fixture translation" }]
            : path.endsWith("books")
              ? [
                    {
                        id: "JHN",
                        name: "John",
                        chapters: [{ id: "JHN.1", number: 1 }],
                    },
                ]
              : {
                    reference: "John 1",
                    verses: [
                        { number: 1, text: "Fixture first verse" },
                        { number: 2, text: "Fixture second verse" },
                    ],
                    copyright: "Fixture attribution",
                };
        await route.fulfill({ json: data });
    });
    await login(page);
    await section(page, "Bible").click();
    const library = page.locator(".bible-library");
    await library
        .getByRole("combobox", { name: "Bible book", exact: true })
        .click();
    await page.getByRole("option", { name: "John", exact: true }).click();
    await library
        .getByRole("combobox", { name: "Bible chapter", exact: true })
        .click();
    await page.getByRole("option", { name: "1", exact: true }).click();
    await page.getByRole("button", { name: "Verse 1", exact: true }).click();
    await library
        .getByRole("button", { name: "Bookmark selection", exact: true })
        .click();
    await page.getByRole("button", { name: "Verse 2", exact: true }).click();
    await library.getByRole("button", { name: "Recent", exact: true }).click();
    await expect(library).toContainText("John 1:2 · NIV");
    await library
        .getByRole("button", { name: "Bookmarked", exact: true })
        .click();
    await library
        .locator(".library-item")
        .filter({ hasText: "John 1:1 · NIV" })
        .click();
    await expect(
        page.getByRole("button", { name: "Verse 1", exact: true }),
    ).toHaveAttribute("aria-pressed", "true");
    await expect(
        page.locator(".monitor:not(.live-monitor) .canvas"),
    ).toContainText("Fixture first verse");
    await page.reload();
    await expect(
        library.locator(".library-item").filter({ hasText: "John 1:1 · NIV" }),
    ).toBeVisible();
    await library.getByRole("button", { name: "Browse", exact: true }).click();
    await expect(
        library.getByRole("combobox", { name: "Bible book", exact: true }),
    ).toBeVisible();
    expect(errors).toEqual([]);
});
