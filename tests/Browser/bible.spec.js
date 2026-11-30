import { test, expect } from "@playwright/test";

test("Bible selection is read-only, ranges preview separately, and only Send changes Live", async ({
    page,
}) => {
    await page.setViewportSize({ width: 1456, height: 806 });
    page.on("dialog", (dialog) => dialog.accept());
    const browserErrors = [];
    page.on("pageerror", (error) => browserErrors.push(error.message));
    await page.route("https://pkg.api.bible/**", (route) =>
        route.fulfill({ body: "", contentType: "text/javascript" }),
    );
    const source = Array.from({ length: 8 }, (_, index) => ({
        number: index + 1,
        text: `Fixture verse ${index + 1}. Read-only source words. ${"More fixture words. ".repeat(4)}`.trim(),
    }));
    let sent = null,
        published = null;
    await page.route("**/studio/bible/**", async (route) => {
        const url = new URL(route.request().url());
        let data;
        if (url.pathname.endsWith("/translations"))
            data = ["NIV", "NKJV", "NLT"].map((code) => ({
                code,
                name: `Fixture ${code}`,
            }));
        else if (url.pathname.endsWith("/books"))
            data = [
                {
                    id: "JHN",
                    name: "John",
                    chapters: Array.from({ length: 50 }, (_, index) => ({
                        id: `JHN.${index + 1}`,
                        number: index + 1,
                    })),
                },
                {
                    id: "1PE",
                    name: "1 Peter",
                    chapters: [{ id: "1PE.1", number: 1 }],
                },
                {
                    id: "2PE",
                    name: "2 Peter",
                    chapters: [{ id: "2PE.1", number: 1 }],
                },
            ];
        else if (url.pathname.endsWith("/chapter"))
            data = {
                reference: "John 3",
                verses: source,
                copyright: "© Test fixture only.",
                fums_token: "fixture-view-token",
            };
        else {
            const body = route.request().postDataJSON();
            const numbers = [...body.verses].sort((a, b) => a - b);
            const selected = source.filter((verse) =>
                numbers.includes(verse.number),
            );
            const pages =
                body.config.layout === "quarter"
                    ? selected.map((verse) => [verse])
                    : [selected];
            const slides = pages.map((verses) => ({
                kind: "bible",
                ...body.config,
                body: verses.map((v) => `${v.number} ${v.text}`).join("\n"),
                reference: `John 3:${verses.map((v) => v.number).join(", ")} · ${body.translation}`,
                copyright: "© Test fixture only.",
                fums_token: "fixture-view-token",
            }));
            if (url.pathname.endsWith("/preview")) data = { slides };
            else {
                sent = body;
                published = {
                    snapshot: slides[body.slide_index || 0],
                    revision: 1000000,
                    fade_ms: 300,
                    reduced_motion: false,
                };
                data = published;
            }
        }
        await route.fulfill({ json: data });
    });
    await page.route("**/output/*/state", async (route) => {
        if (published) await route.fulfill({ json: published });
        else await route.continue();
    });
    await page.goto("/login");
    await page.getByLabel("Email address").fill("operator@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Browser-test-password!");
    await page
        .getByRole("button", { name: "Open studio", exact: true })
        .click();
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Bible", exact: true })
        .click();
    await page.getByLabel("Bible translation").selectOption("NIV");
    const bookPicker = page.getByRole("combobox", {
        name: "Bible book",
        exact: true,
    });
    await expect(page.getByLabel("Find Bible book")).toHaveCount(0);
    await bookPicker.fill("peter");
    await expect(
        page.getByRole("listbox", { name: "Bible books" }).getByRole("option"),
    ).toHaveCount(2);
    await expect(
        page.getByRole("option", { name: "1 Peter", exact: true }),
    ).toBeVisible();
    expect(
        await page
            .getByRole("listbox", { name: "Bible books" })
            .evaluate((el) => el.getBoundingClientRect().height),
    ).toBe(220);
    await bookPicker.press("ArrowDown");
    await bookPicker.press("Enter");
    await expect(bookPicker).toHaveValue("2 Peter");
    await expect(
        page.getByRole("listbox", { name: "Bible books" }),
    ).toHaveCount(0);
    await bookPicker.fill("no matching book");
    await expect(page.getByText("No matching results.")).toBeVisible();
    await bookPicker.press("Escape");
    await expect(bookPicker).toHaveValue("2 Peter");
    await bookPicker.fill("John");
    await expect(bookPicker).toHaveValue("John");
    await page.getByRole("option", { name: "John", exact: true }).click();
    const chapterPicker = page.getByRole("combobox", {
        name: "Bible chapter",
        exact: true,
    });
    await chapterPicker.click();
    const chapterList = page.getByRole("listbox", { name: "Bible chapters" });
    await expect(chapterList).toBeVisible();
    // The lower part of the list must receive pointer events beyond the fieldset edge.
    expect(
        await chapterList.evaluate((el) => {
            const bounds = el.getBoundingClientRect();
            return el.contains(
                document.elementFromPoint(
                    bounds.x + bounds.width / 2,
                    bounds.bottom - 12,
                ),
            );
        }),
    ).toBe(true);
    await page.screenshot({
        path: "/tmp/newtribes-dropdown-unclipped.png",
    });
    await page.setViewportSize({ width: 1456, height: 600 });
    await chapterPicker.click();
    await expect(chapterList).toBeVisible();
    const inputBounds = await chapterPicker.boundingBox();
    const menuBounds = await chapterList.boundingBox();
    expect(menuBounds.y).toBeGreaterThanOrEqual(0);
    expect(menuBounds.y + menuBounds.height).toBeLessThanOrEqual(inputBounds.y);
    await chapterPicker.press("Escape");
    await page.setViewportSize({ width: 1456, height: 806 });
    await chapterPicker.fill("3");
    await page
        .getByRole("listbox", { name: "Bible chapters" })
        .getByRole("option", { name: "3", exact: true })
        .click();
    const send = page.getByRole("button", {
        name: "Send to Live",
        exact: true,
    });
    await expect(send).toBeDisabled();
    const priorLive = await page
        .locator(".live-monitor .graphic")
        .last()
        .textContent()
        .catch(() => null);
    await page.getByRole("button", { name: "Verse 1", exact: true }).click();
    await page
        .getByRole("button", { name: "Verse 3", exact: true })
        .click({ modifiers: ["Shift"] });
    await expect(
        page.getByRole("button", { name: "Verse 2", exact: true }),
    ).toHaveAttribute("aria-pressed", "true");
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toContainText("3 Fixture verse 3.");
    await expect(send).toBeEnabled();
    expect(sent).toBeNull();
    expect(
        await page
            .locator(".live-monitor .graphic")
            .last()
            .textContent()
            .catch(() => null),
    ).toBe(priorLive);
    await page
        .getByRole("button", { name: "Verse 5", exact: true })
        .click({ modifiers: ["ControlOrMeta"] });
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toContainText("5 Fixture verse 5.");
    await send.click();
    await expect(page.locator(".live-monitor .card-body").last()).toContainText(
        "5 Fixture verse 5.",
    );
    expect(sent.verses).toEqual([1, 2, 3, 5]);
    expect(sent).not.toHaveProperty("body");
    expect(sent.config).not.toHaveProperty("body");
    await page.getByRole("button", { name: "Design", exact: true }).click();
    const formats = page.getByRole("group", {
        name: "Screen format",
        exact: true,
    });
    await expect(formats.getByRole("button")).toHaveText([
        "Fullscreen",
        "Left half",
        "Right half",
        "Lower quarter",
    ]);
    for (const [label, layout] of [
        ["Left half", "left"],
        ["Right half", "right"],
        ["Fullscreen", "full"],
    ]) {
        await formats.getByRole("button", { name: label, exact: true }).click();
        await expect(
            page.locator(".monitor:not(.live-monitor) .graphic").last(),
        ).toHaveClass(new RegExp(`layout-${layout}`));
        await expect(
            page.locator(".live-monitor .card-body").last(),
        ).toContainText("5 Fixture verse 5.");
    }
    await page.screenshot({
        path: "/tmp/newtribes-bible-formats.png",
        fullPage: true,
    });

    await page
        .getByRole("group", { name: "Screen format", exact: true })
        .getByRole("button", { name: "Lower quarter", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .graphic").last(),
    ).toHaveClass(/layout-quarter/);
    await page.getByRole("button", { name: "Verses", exact: true }).click();
    await page
        .getByRole("button", { name: "2 · John 3:2 · NIV", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toContainText("2 Fixture verse 2.");
    await expect(page.locator(".live-monitor .card-body").last()).toContainText(
        "5 Fixture verse 5.",
    );
    await page.screenshot({
        path: "/tmp/newtribes-bible-browser.png",
        fullPage: true,
    });
    await page.getByLabel("Bible translation").selectOption("NLT");
    await expect(
        page.getByRole("button", { name: "Verse 1", exact: true }),
    ).toBeDisabled();
    await expect(send).toBeDisabled();
    await bookPicker.fill("John");
    await expect(bookPicker).toHaveValue("John");
    await page.getByRole("option", { name: "John", exact: true }).click();
    await page
        .getByRole("combobox", { name: "Bible chapter", exact: true })
        .fill("3");
    await page
        .getByRole("listbox", { name: "Bible chapters" })
        .getByRole("option", { name: "3", exact: true })
        .click();
    await page.getByRole("button", { name: "Verse 8", exact: true }).click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-reference").last(),
    ).toContainText("NLT");
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Songs", exact: true })
        .click();
    await expect(page.locator(".bible-library")).toBeHidden();
    expect(browserErrors).toEqual([]);
});
