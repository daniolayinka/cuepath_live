import { test, expect } from "@playwright/test";
async function login(page) {
    page.on("dialog", (dialog) => dialog.accept());
    await page.goto("/login");
    await expect(
        page.getByRole("img", { name: "Borderline", exact: true }),
    ).toBeVisible();
    await expect(page.locator(".auth-brand")).toContainText("CuePath");
    await page
        .getByLabel("Email address")
        .fill(process.env.OPERATOR_EMAIL || "operator@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill(process.env.OPERATOR_PASSWORD || "Browser-test-password!");
    await page
        .getByRole("button", { name: "Sign in", exact: true })
        .click();
    await expect(
        page.getByRole("navigation", { name: "Content sections" }),
    ).toBeVisible({ timeout: 20000 });
}
function tab(page, name) {
    return page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name, exact: true });
}

const library = (page) => page.locator(".workspace > .library");
const groupEditor = (page) =>
    library(page).getByRole("region", { name: "Group editor" });
async function selectGroup(page, title) {
    await library(page)
        .getByRole("button", { name: "All groups", exact: true })
        .click();
    await library(page)
        .locator(".library-item")
        .filter({ hasText: title })
        .first()
        .click();
}
async function createGroup(page, title, kind, words) {
    await library(page)
        .getByRole("button", { name: "Create", exact: true })
        .click();
    await library(page)
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    await groupEditor(page)
        .getByLabel("Group name", { exact: true })
        .fill(title);
    for (const [index, text] of words.entries()) {
        await groupEditor(page)
            .getByRole("button", {
                name: kind === "excerpt" ? "Add excerpt" : "Add name",
                exact: true,
            })
            .click();
        await groupEditor(page)
            .getByLabel(
                `${kind === "excerpt" ? "Excerpt" : "Speaker name"} ${index + 1}`,
                { exact: true },
            )
            .fill(text);
    }
    await groupEditor(page)
        .getByRole("button", { name: "Save group", exact: true })
        .click();
    await expect(library(page).getByRole("button", { name: "All groups", exact: true })).toHaveAttribute("aria-pressed", "true");
    await selectGroup(page, title);
}
async function editGroup(page, title) {
    await library(page)
        .getByRole("button", { name: `Edit ${title}`, exact: true })
        .first()
        .click();
}
async function saveGroup(page, title) {
    await groupEditor(page)
        .getByRole("button", { name: "Save group", exact: true })
        .click();
    await expect(library(page).getByRole("button", { name: "All groups", exact: true })).toHaveAttribute("aria-pressed", "true");
    await selectGroup(page, title);
}

test("workspaces retain independent drafts and row sends after editor reordering", async ({
    page,
}) => {
    await login(page);
    await tab(page, "Lower thirds").click();
    await createGroup(page, "Remembered Sunday", "lower_third", [
        "First Speaker",
        "Second Speaker",
    ]);
    await page
        .getByRole("button", {
            name: "Send Second Speaker to Live",
            exact: true,
        })
        .click();
    await expect(page.locator(".live-monitor .tag-name").last()).toHaveText(
        "Second Speaker",
    );
    await editGroup(page, "Remembered Sunday");
    await groupEditor(page)
        .getByRole("button", { name: "Move name 2 up", exact: true })
        .click();
    await expect(
        page.locator(".people-list .person-description strong"),
    ).toHaveText(["First Speaker", "Second Speaker"]);
    await saveGroup(page, "Remembered Sunday");
    await expect(
        page.locator(".people-list .person-description strong"),
    ).toHaveText(["Second Speaker", "First Speaker"]);
    await expect(page.locator(".live-monitor .tag-name").last()).toHaveText(
        "Second Speaker",
    );
    await tab(page, "Excerpts").click();
    await library(page)
        .getByRole("button", { name: "Create", exact: true })
        .click();
    await library(page)
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    await groupEditor(page)
        .getByLabel("Group name", { exact: true })
        .fill("Unfinished excerpt group");
    await groupEditor(page)
        .getByRole("button", { name: "Add excerpt", exact: true })
        .click();
    await groupEditor(page)
        .getByLabel("Excerpt 1", { exact: true })
        .fill("Keep this unfinished excerpt.");
    await tab(page, "Songs").click();
    await library(page)
        .getByRole("button", { name: "Create", exact: true })
        .click();
    await library(page)
        .getByRole("button", { name: "Create song", exact: true })
        .click();
    await page
        .getByLabel("Song title", { exact: true })
        .fill("Unfinished song");
    await page
        .getByLabel("Lyrics", { exact: true })
        .fill("Keep this lyric draft.\n\nSecond slide.");
    await tab(page, "Excerpts").click();
    await expect(
        groupEditor(page).getByLabel("Excerpt 1", { exact: true }),
    ).toHaveValue("Keep this unfinished excerpt.");
    await tab(page, "Songs").click();
    await page.reload();
    await expect(page.getByLabel("Song title", { exact: true })).toHaveValue(
        "Unfinished song",
    );
    await expect(page.getByLabel("Lyrics", { exact: true })).toHaveValue(
        "Keep this lyric draft.\n\nSecond slide.",
    );
    await expect(page.locator(".live-monitor .tag-name").last()).toHaveText(
        "Second Speaker",
    );
});

test("Bible remembers references and searches, jumps to verses, and sends only on an explicit action", async ({
    page,
}) => {
    let published = null,
        publishCount = 0;
    await page.route("https://pkg.api.bible/**", (route) =>
        route.fulfill({ body: "", contentType: "text/javascript" }),
    );
    const verses = Array.from({ length: 40 }, (_, index) => ({
        number: index + 1,
        text: `Fixture verse ${index + 1}. Source words stay read-only.`,
    }));
    await page.route("**/studio/bible/**", async (route) => {
        const path = new URL(route.request().url()).pathname;
        let data;
        if (path.endsWith("/translations"))
            data = ["NIV", "NKJV", "NLT"].map((code) => ({ code, name: code }));
        else if (path.endsWith("/books"))
            data = [
                {
                    id: "JHN",
                    name: "John",
                    chapters: [{ id: "JHN.3", number: 3 }],
                },
            ];
        else if (path.endsWith("/chapter"))
            data = {
                reference: "John 3",
                verses,
                copyright: "© Fixture only.",
                fums_token: "fixture-token",
            };
        else {
            const body = route.request().postDataJSON();
            const selected = verses.filter((verse) =>
                body.verses.includes(verse.number),
            );
            const reference = `John 3:${selected[0].number}${selected.length > 1 ? `–${selected.at(-1).number}` : ""} · ${body.translation}`;
            const snapshot = {
                kind: "bible",
                ...body.config,
                body: selected
                    .map((verse) => `${verse.number} ${verse.text}`)
                    .join("\n"),
                reference,
                copyright: "© Fixture only.",
                fums_token: "fixture-token",
            };
            if (path.endsWith("/preview")) data = { slides: [snapshot] };
            else {
                publishCount++;
                published = {
                    snapshot,
                    revision: 1000000 + publishCount,
                    fade_ms: 200,
                    reduced_motion: false,
                };
                data = published;
            }
        }
        await route.fulfill({ json: data });
    });
    await page.route("**/output/*/state*", (route) =>
        published ? route.fulfill({ json: published }) : route.continue(),
    );
    await login(page);
    await tab(page, "Bible").click();
    await expect(page.locator(".bible-editor .display-controls")).toBeVisible();
    expect(
        await page
            .locator(".bible-editor .display-controls")
            .evaluate((el) => !!el.closest(".editor-scroll")),
    ).toBe(false);

    await page.getByLabel("Bible translation").selectOption("NLT");
    await page
        .getByRole("combobox", { name: "Bible book", exact: true })
        .fill("Joh");
    await page.getByRole("option", { name: "John", exact: true }).click();
    await page
        .getByRole("combobox", { name: "Bible chapter", exact: true })
        .fill("3");
    await page
        .getByRole("listbox", { name: "Bible chapters" })
        .getByRole("option", { name: "3", exact: true })
        .click();
    await expect(
        page.getByRole("button", { name: "Verse 16", exact: true }),
    ).toBeVisible();
    await page.getByLabel("Jump to verse").fill("16-18");
    await page.getByLabel("Jump to verse").press("Enter");
    await expect(
        page.getByRole("button", { name: "Verse 17", exact: true }),
    ).toHaveAttribute("aria-pressed", "true");
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-reference").last(),
    ).toHaveText("John 3:16–18 · NLT");
    expect(publishCount).toBe(0);
    const scroll = await page
        .locator(".bible-editor .editor-scroll")
        .evaluate((el) => el.scrollTop);
    expect(scroll).toBeGreaterThan(0);
    await tab(page, "Songs").click();
    await tab(page, "Bible").click();
    await expect(page.getByLabel("Jump to verse")).toHaveValue("16-18");
    await expect(
        page.getByRole("button", { name: "Verse 17", exact: true }),
    ).toHaveAttribute("aria-pressed", "true");
    await expect
        .poll(() =>
            page
                .locator(".bible-editor .editor-scroll")
                .evaluate((el) => el.scrollTop),
        )
        .toBe(scroll);
    await page.reload();
    await expect(tab(page, "Bible")).toHaveAttribute("aria-current", "page");
    await expect(page.getByLabel("Bible translation")).toHaveValue("NLT");
    await expect(
        page.getByRole("combobox", { name: "Bible book", exact: true }),
    ).toHaveValue("John");
    await expect(page.getByLabel("Jump to verse")).toHaveValue("16-18");
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-reference").last(),
    ).toHaveText("John 3:16–18 · NLT");
    expect(publishCount).toBe(0);
    await page
        .getByRole("combobox", { name: "Bible book", exact: true })
        .click();
    await expect(
        page.getByRole("combobox", { name: "Bible book", exact: true }),
    ).toHaveValue("Joh");
    await page
        .getByRole("combobox", { name: "Bible book", exact: true })
        .press("Escape");
    await page
        .getByRole("button", {
            name: "Send selected verses to Live",
            exact: true,
        })
        .click();
    await expect(
        page.locator(".live-monitor .card-reference").last(),
    ).toHaveText("John 3:16–18 · NLT");
    await page
        .getByRole("button", { name: "Send verse 19 to Live", exact: true })
        .click();
    await expect(
        page.locator(".live-monitor .card-reference").last(),
    ).toHaveText("John 3:19 · NLT");
    expect(publishCount).toBe(2);
    const remembered = await page.evaluate(() =>
        JSON.stringify(
            Object.fromEntries(
                Object.entries(localStorage).filter(([key]) =>
                    key.startsWith("cuepath.workspace."),
                ),
            ),
        ),
    );
    expect(remembered).not.toContain("Source words stay read-only");
});

test("projector fits different screens, enters fullscreen and follows the existing live output", async ({
    page,
    context,
}) => {
    await login(page);
    for (const name of ["Stop ticker", "Stop background"]) {
        const button = page
            .locator(".live-monitor")
            .getByRole("button", { name, exact: true });
        if (await button.isVisible()) {
            await button.click();
            await expect(button).toHaveCount(0);
        }
    }

    await tab(page, "Lower thirds").click();
    await createGroup(page, "Projector check", "lower_third", [
        "Projector speaker",
    ]);
    await page.getByRole("button", { name: "Appearance", exact: true }).click();
    await page.getByLabel("Template", { exact: true }).selectOption("plain");
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await page.getByRole("button", { name: "Outputs", exact: true }).click();
    const popup = context.waitForEvent("page");
    await page
        .getByRole("button", { name: "Open projector", exact: true })
        .click();
    const projector = await popup;
    await projector.setViewportSize({ width: 1024, height: 768 });
    await expect(projector.locator(".tag-name").last()).toHaveText(
        "Projector speaker",
    );
    await expect(projector.locator(".projector-screen")).toHaveCSS(
        "background-color",
        "rgb(0, 0, 0)",
    );
    const bounds = await projector.locator(".canvas").boundingBox();
    expect(bounds.width).toBeCloseTo(1024, 0);
    expect(bounds.height).toBeCloseTo(576, 0);
    expect(bounds.y).toBeCloseTo(96, 0);
    const instructions = await projector
        .locator(".projector-controls")
        .boundingBox();
    expect(instructions.y).toBe(0);
    expect(instructions.height).toBeLessThanOrEqual(40);
    await expect(projector.locator(".projector-controls")).toContainText(
        "Double-click",
    );
    await projector
        .locator(".projector-screen")
        .dblclick({ position: { x: 500, y: 300 } });
    await expect
        .poll(() => projector.evaluate(() => !!document.fullscreenElement))
        .toBe(true);
    await expect(projector.locator(".projector-controls")).toHaveCount(0);
    await projector.evaluate(() => document.exitFullscreen());
    await expect(
        projector.getByRole("button", {
            name: "Enter fullscreen",
            exact: true,
        }),
    ).toBeVisible();
    await projector.setViewportSize({ width: 1200, height: 600 });
    await expect
        .poll(() =>
            projector
                .locator(".canvas")
                .evaluate((el) =>
                    Math.round(el.getBoundingClientRect().height),
                ),
        )
        .toBe(600);
    const wide = await projector.locator(".canvas").boundingBox();
    expect(wide.x).toBeGreaterThan(0);
    expect(wide.y).toBeCloseTo(0, 0);
    await page.getByRole("button", { name: "Clear Live", exact: true }).click();
    await expect(projector.locator(".graphic")).toHaveCount(0);
    await expect(projector.locator(".projector-screen")).toHaveCSS(
        "background-color",
        "rgb(0, 0, 0)",
    );
});

test("excerpts and song slides reorder without replacing Live; the navigation stays accessible", async ({
    page,
}) => {
    await login(page);
    await tab(page, "Excerpts").click();
    await createGroup(page, "Reordered excerpts", "excerpt", [
        "First excerpt",
        "Second excerpt",
    ]);
    await page
        .getByRole("button", {
            name: "Send Second excerpt to Live",
            exact: true,
        })
        .click();
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second excerpt",
    );
    await editGroup(page, "Reordered excerpts");
    await groupEditor(page)
        .getByRole("button", { name: "Move excerpt 2 up", exact: true })
        .click();
    await saveGroup(page, "Reordered excerpts");
    await expect(
        page.locator(".people-list .person-description strong"),
    ).toHaveText(["Second excerpt", "First excerpt"]);
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second excerpt",
    );
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Songs", exact: true })
        .click();
    await expect(
        page
            .getByRole("navigation", { name: "Content sections" })
            .getByRole("button", { name: "Songs", exact: true }),
    ).toHaveAttribute("aria-current", "page");
    await expect(
        page.getByRole("group", { name: "Display controls" }),
    ).toBeVisible();
    expect(
        await page
            .getByRole("group", { name: "Display controls" })
            .evaluate((el) => !!el.closest(".editor-scroll")),
    ).toBe(false);
    await library(page)
        .getByRole("button", { name: "Create", exact: true })
        .click();
    await library(page)
        .getByRole("button", { name: "Create song", exact: true })
        .click();
    await page.getByLabel("Song title").fill("Reordering song");
    await page
        .getByLabel("Lyrics", { exact: true })
        .fill("First lyric slide.\n\nSecond lyric slide.");
    await page.getByRole("button", { name: "Save song", exact: true }).click();
    await expect(page.getByRole("button", { name: "All songs", exact: true })).toHaveAttribute("aria-pressed", "true");
    await library(page)
        .getByRole("button", { name: "All songs", exact: true })
        .click();
    await library(page)
        .locator(".library-item")
        .filter({ hasText: "Reordering song" })
        .first()
        .click();
    await page
        .getByRole("button", { name: "Send lyrics 2 to Live", exact: true })
        .click();
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second lyric slide.",
    );
    await page
        .getByRole("button", { name: "Reorder slides", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Move lyrics 2 up", exact: true })
        .click();
    await expect(
        page.locator(".song-slide .person-description strong"),
    ).toHaveText([
        "Reordering song",
        "Second lyric slide.",
        "First lyric slide.",
    ]);
    await expect(page.locator(".song-slide.selected")).toContainText(
        "Second lyric slide.",
    );
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second lyric slide.",
    );
    await page.reload();
    await expect(page.locator(".song-slide.selected")).toContainText(
        "Second lyric slide.",
    );
    await expect(
        page.locator(".song-slide .person-description strong"),
    ).toHaveText([
        "Reordering song",
        "Second lyric slide.",
        "First lyric slide.",
    ]);
    await page.evaluate(() => window.scrollTo(0, 300));
    expect((await page.locator(".topbar").boundingBox()).y).toBe(0);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(tab(page, "Bible")).toBeVisible();
    expect(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
    ).toBe(true);
    const rail = await page
        .getByRole("navigation", { name: "Content sections" })
        .boundingBox();
    expect(Math.round(rail.y + rail.height)).toBe(844);
    await page.evaluate(() => window.scrollTo(0, 500));
    await tab(page, "Excerpts").click();
    await tab(page, "Songs").click();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(500);
    await expect
        .poll(() =>
            page.evaluate(() => {
                const key = Object.keys(localStorage).find((key) =>
                    key.startsWith("cuepath.workspace.v2."),
                );
                return JSON.parse(localStorage.getItem(key) || "{}").sections
                    ?.song?.pageScroll;
            }),
        )
        .toBe(500);
    await page.reload();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(500);
    await page.screenshot({
        path: "/tmp/cuepath-workspace-mobile.png",
        fullPage: true,
    });
});
