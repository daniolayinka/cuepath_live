import { test, expect } from "@playwright/test";

test("blank-line lyrics produce selectable slides with a title and artist only on the first slide", async ({
    page,
    context,
}) => {
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    page.on("dialog", (dialog) => dialog.accept());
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
        .getByRole("button", { name: "Songs", exact: true })
        .click();
    await page.getByLabel("Song title").fill("A new morning");
    await page.getByLabel("Author or artist").fill("Studio Choir");
    const lyrics =
        "We gather in the morning\nWith grateful hearts\n\nA song of hope rises\nWe sing together\n \n\nLet joy fill this place";
    await page.getByLabel("Lyrics", { exact: true }).fill(lyrics);
    await page
        .getByRole("button", { name: "Save lyrics", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText("Lyrics saved.");
    await expect(page.locator(".song-slide")).toHaveCount(4);
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("A new morning");
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-reference").last(),
    ).toHaveText("Studio Choir");
    await page
        .getByRole("button", { name: "Send to Live", exact: true })
        .click();
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "A new morning",
    );
    await page
        .getByRole("button", { name: "OBS output link", exact: false })
        .click();
    const url = await page.getByLabel("OBS output URL").inputValue();
    await page.getByLabel("Close dialog").click();
    const output = await context.newPage();
    await output.goto(url);
    await expect(output.locator(".card-reference").last()).toHaveText(
        "Studio Choir",
    );
    await page
        .getByRole("button", { name: "Preview lyrics 1", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("We gather in the morning\nWith grateful hearts");
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-reference").last(),
    ).toHaveCount(0);
    await expect(output.locator(".card-body").last()).toHaveText(
        "A new morning",
    );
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
        ["Fullscreen", "full"],
        ["Left half", "left"],
        ["Right half", "right"],
        ["Lower quarter", "quarter"],
    ]) {
        await formats.getByRole("button", { name: label, exact: true }).click();
        await expect(
            formats.getByRole("button", { name: label, exact: true }),
        ).toHaveAttribute("aria-pressed", "true");
        await expect(
            page.locator(".monitor:not(.live-monitor) .graphic").last(),
        ).toHaveClass(new RegExp(`layout-${layout}`));
        await page
            .getByRole("button", { name: "Send to Live", exact: true })
            .click();
        await expect(output.locator(`.layout-${layout}`)).toHaveCount(1);
    }
    await page.screenshot({
        path: "/tmp/newtribes-song-formats.png",
        fullPage: true,
    });

    await page
        .getByRole("button", { name: "Lower quarter", exact: true })
        .click();
    await page.getByRole("button", { name: "Save song", exact: true }).click();
    await expect(page.getByRole("status")).toContainText(
        "Saved to your library.",
    );
    await page.getByRole("button", { name: "Slides", exact: true }).click();
    await page
        .getByRole("button", { name: "Preview lyrics 2", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Send to Live", exact: true })
        .click();
    await expect(output.locator(".card-body").last()).toHaveText(
        "A song of hope rises\nWe sing together",
    );
    await expect(output.locator(".layout-quarter")).toHaveCount(1);
    await expect(output.locator(".card-reference").last()).toHaveCount(0);
    await page
        .getByRole("button", { name: "Preview lyrics 3", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("Let joy fill this place");
    await page
        .getByRole("button", { name: "Edit lyrics", exact: true })
        .click();
    await expect(page.getByLabel("Lyrics", { exact: true })).toHaveValue(
        lyrics,
    );
    await page
        .getByLabel("Lyrics", { exact: true })
        .fill(lyrics + "\n\nA final song of thanks");
    await page
        .getByRole("button", { name: "Save lyrics", exact: true })
        .click();
    await expect(page.locator(".song-slide")).toHaveCount(5);
    await expect(output.locator(".card-body").last()).toHaveText(
        "A song of hope rises\nWe sing together",
    );
    await page
        .getByRole("button", { name: "Preview lyrics 4", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("A final song of thanks");
    await page.screenshot({
        path: "test-results/song-slides.png",
        fullPage: true,
    });
    await page.reload();
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Songs", exact: true })
        .click();
    await page
        .locator(".library-item")
        .filter({ hasText: "A new morning" })
        .first()
        .click();
    await expect(page.locator(".song-slide")).toHaveCount(5);
    await expect(page.locator(".song-slide.selected")).toContainText(
        "A final song of thanks",
    );
    await page
        .getByRole("button", { name: "Preview title slide", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-reference").last(),
    ).toHaveText("Studio Choir");
    await page
        .getByRole("button", { name: "Preview lyrics 4", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Edit lyrics", exact: true })
        .click();
    await page.getByLabel("Lyrics", { exact: true }).fill("");
    await page
        .getByRole("button", { name: "Save lyrics", exact: true })
        .click();
    await expect(page.locator(".song-slide")).toHaveCount(1);
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("A new morning");
    await expect(output.locator(".card-body").last()).toHaveText(
        "A song of hope rises\nWe sing together",
    );
    await page.setViewportSize({ width: 390, height: 844 });
    await expect
        .poll(() =>
            page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        )
        .toBeTruthy();
    await page.screenshot({
        path: "test-results/song-slides-mobile.png",
        fullPage: true,
    });
    expect(errors).toEqual([]);
});
