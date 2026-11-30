import { test, expect } from "@playwright/test";
async function login(page) {
    page.on("dialog", (dialog) => dialog.accept());
    await page.goto("/login");
    await expect(
        page.getByRole("img", { name: "NewTribes Assembly", exact: true }),
    ).toBeVisible();
    await expect(page.locator(".auth-brand")).toContainText("Stream Assets");
    await page.screenshot({
        path: "/tmp/newtribes-stream-assets-login.png",
        fullPage: true,
    });
    await page.getByLabel("Email address").fill("operator@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Browser-test-password!");
    await page
        .getByRole("button", { name: "Open studio", exact: true })
        .click();
    await expect(
        page.getByRole("navigation", { name: "Content sections" }),
    ).toBeVisible();
}
function tab(page, name) {
    return page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name, exact: true });
}

test("workspaces retain drafts and selection; row send and reordering keep the right name live", async ({
    page,
}) => {
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.setViewportSize({ width: 1456, height: 806 });
    await login(page);
    const columnBounds = await Promise.all(
        [
            ".workspace > .library",
            ".workspace > .editor",
            ".monitor-column",
        ].map((selector) => page.locator(selector).boundingBox()),
    );
    for (const bounds of columnBounds) {
        expect(bounds.y + bounds.height).toBeLessThanOrEqual(806);
        expect(bounds.height).toBeCloseTo(columnBounds[0].height, 0);
    }
    expect(columnBounds[1].width).toBeGreaterThan(360);
    const previewBounds = await page
        .locator(".monitor:not(.live-monitor)")
        .boundingBox();
    const liveBounds = await page.locator(".live-monitor").boundingBox();
    expect(liveBounds.y).toBeGreaterThanOrEqual(
        previewBounds.y + previewBounds.height,
    );
    expect(liveBounds.y + liveBounds.height).toBeLessThanOrEqual(806);
    expect(previewBounds.height).toBeGreaterThan(liveBounds.height * 1.3);
    await expect(
        page
            .locator(".monitor:not(.live-monitor) .monitor-heading")
            .getByRole("button", { name: "Send to Live", exact: true }),
    ).toBeVisible();
    await expect(
        page
            .locator(".live-monitor .monitor-heading")
            .getByRole("button", { name: "Clear Live", exact: true }),
    ).toBeVisible();
    await expect(page.locator(".publish-bar, .live-caption")).toHaveCount(0);
    const canvasBounds = await page
        .locator(".monitor:not(.live-monitor) .canvas")
        .boundingBox();
    expect(canvasBounds.width / canvasBounds.height).toBeCloseTo(16 / 9, 2);
    await expect(
        page.getByRole("navigation", { name: "Main navigation" }),
    ).toBeVisible();
    await expect(
        page.locator(".editor-fixed-controls .editor-tabs"),
    ).toBeVisible();
    expect(
        await page
            .locator(".editor-tabs")
            .evaluate((el) => !!el.closest(".editor-scroll")),
    ).toBe(false);
    await page.getByLabel("Group name").fill("Remembered Sunday");
    for (const [index, name] of ["First Speaker", "Second Speaker"].entries()) {
        if (index)
            await page
                .getByRole("button", { name: "Add name", exact: true })
                .click();
        await page.getByLabel("Speaker name").fill(name);
        await page
            .getByLabel("Title or organisation")
            .fill(index ? "Minister" : "Elder");
        await page
            .getByRole("button", { name: "Add to list", exact: true })
            .click();
        await expect(page.getByRole("status")).toContainText("Name list saved");
    }
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await page
        .getByRole("button", { name: "Without logo", exact: true })
        .click();
    await page.getByRole("button", { name: "Names", exact: true }).click();
    await page
        .getByRole("button", {
            name: "Send Second Speaker to Live",
            exact: true,
        })
        .click();
    await expect(page.locator(".live-monitor .tag-name").last()).toHaveText(
        "Second Speaker",
    );
    await page
        .getByRole("button", { name: "Move Second Speaker up", exact: true })
        .click();
    await expect(
        page.locator(".people-list .person-description strong"),
    ).toHaveText(["Second Speaker", "First Speaker"]);
    await expect(page.locator(".person-row.selected")).toContainText(
        "Second Speaker",
    );
    await expect(page.locator(".live-monitor .tag-name").last()).toHaveText(
        "Second Speaker",
    );
    await page
        .getByRole("button", { name: "Reorder First Speaker", exact: true })
        .dragTo(
            page.locator(".person-row").filter({
                has: page.getByRole("button", {
                    name: "Preview Second Speaker",
                    exact: true,
                }),
            }),
        );
    await expect(
        page.locator(".people-list .person-description strong"),
    ).toHaveText(["First Speaker", "Second Speaker"]);
    await expect(page.locator(".person-row.selected")).toContainText(
        "Second Speaker",
    );
    await expect(page.locator(".people-list .row-live")).toHaveText("");
    await expect(page.locator(".people-list .row-live")).toHaveCSS(
        "border-radius",
        "50%",
    );
    await page.screenshot({
        path: "/tmp/newtribes-workspace-operator.png",
        fullPage: true,
    });
    await page.getByLabel("Search saved items").fill("Remembered");
    await tab(page, "Excerpts").click();
    await page.getByLabel("Group name").fill("Unfinished excerpt group");
    await page
        .getByLabel("Excerpt", { exact: true })
        .fill("Keep this unfinished excerpt.");
    await tab(page, "Songs").click();
    await page.getByLabel("Song title").fill("Unfinished song");
    await page
        .getByLabel("Lyrics", { exact: true })
        .fill("Keep this lyric draft.\n\nSecond slide.");
    await tab(page, "Lower thirds").click();
    await expect(page.getByLabel("Group name")).toHaveValue(
        "Remembered Sunday",
    );
    await expect(page.getByLabel("Search saved items")).toHaveValue(
        "Remembered",
    );
    await expect(page.locator(".person-row.selected")).toContainText(
        "Second Speaker",
    );
    await tab(page, "Excerpts").click();
    await expect(page.getByLabel("Excerpt", { exact: true })).toHaveValue(
        "Keep this unfinished excerpt.",
    );
    await tab(page, "Songs").click();
    await expect(page.getByLabel("Lyrics", { exact: true })).toHaveValue(
        "Keep this lyric draft.\n\nSecond slide.",
    );
    await page.reload();
    await expect(tab(page, "Songs")).toHaveAttribute("aria-current", "page");
    await expect(page.getByLabel("Song title")).toHaveValue("Unfinished song");
    await expect(page.getByLabel("Lyrics", { exact: true })).toHaveValue(
        "Keep this lyric draft.\n\nSecond slide.",
    );
    await expect(page.locator(".live-monitor .tag-name").last()).toHaveText(
        "Second Speaker",
    );
    expect(errors).toEqual([]);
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
    await page.route("**/output/*/state", (route) =>
        published ? route.fulfill({ json: published }) : route.continue(),
    );
    await login(page);
    await tab(page, "Bible").click();
    await expect(
        page.getByRole("navigation", { name: "Bible settings" }),
    ).toBeVisible();
    expect(
        await page
            .getByRole("navigation", { name: "Bible settings" })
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
                    key.startsWith("newtribes.workspace."),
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
    await page.getByLabel("Group name").fill("Projector check");
    await page.getByLabel("Speaker name").fill("Projector speaker");
    await page
        .getByRole("button", { name: "Add to list", exact: true })
        .click();
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await page
        .getByRole("button", { name: "Without logo", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Send to Live", exact: true })
        .click();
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
    await page.getByLabel("Group name").fill("Reordered excerpts");
    for (const [index, text] of ["First excerpt", "Second excerpt"].entries()) {
        if (index)
            await page
                .getByRole("button", { name: "Add excerpt", exact: true })
                .click();
        await page.getByLabel("Excerpt", { exact: true }).fill(text);
        await page
            .getByRole("button", { name: "Add to list", exact: true })
            .click();
        await expect(page.getByRole("status")).toContainText(
            "Excerpt list saved",
        );
    }
    await page
        .getByRole("button", {
            name: "Send Second excerpt to Live",
            exact: true,
        })
        .click();
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second excerpt",
    );
    await page
        .getByRole("button", { name: "Move Second excerpt up", exact: true })
        .click();
    await expect(
        page.locator(".people-list .person-description strong"),
    ).toHaveText(["Second excerpt", "First excerpt"]);
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second excerpt",
    );
    await page
        .getByRole("navigation", { name: "Main navigation" })
        .getByRole("button", { name: "Songs", exact: true })
        .click();
    await expect(
        page
            .getByRole("navigation", { name: "Main navigation" })
            .getByRole("button", { name: "Songs", exact: true }),
    ).toHaveAttribute("aria-current", "page");
    await expect(
        page.getByRole("navigation", { name: "Song settings" }),
    ).toBeVisible();
    expect(
        await page
            .getByRole("navigation", { name: "Song settings" })
            .evaluate((el) => !!el.closest(".editor-scroll")),
    ).toBe(false);
    await page.getByLabel("Song title").fill("Reordering song");
    await page
        .getByLabel("Lyrics", { exact: true })
        .fill("First lyric slide.\n\nSecond lyric slide.");
    await page
        .getByRole("button", { name: "Save lyrics", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Send lyrics 2 to Live", exact: true })
        .click();
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "Second lyric slide.",
    );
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
    await page.reload();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(500);
    await page.screenshot({
        path: "/tmp/newtribes-workspace-mobile.png",
        fullPage: true,
    });
});
