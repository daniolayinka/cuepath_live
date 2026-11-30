import { test, expect } from "@playwright/test";

test("excerpt groups save a list with shared design and publish only the selected text", async ({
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
        .getByRole("button", { name: "Excerpts", exact: true })
        .click();
    await page.getByLabel("Group name").fill("Sunday Excerpts test");
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await expect(
        page
            .getByRole("group", { name: "Screen format", exact: true })
            .getByRole("button"),
    ).toHaveText(["Fullscreen", "Left half", "Right half", "Lower quarter"]);

    await page.getByRole("button", { name: "Left half", exact: true }).click();
    await page.getByLabel("Background hex colour").fill("#234567");
    await page.getByRole("button", { name: "Save group", exact: true }).click();
    await expect(page.getByRole("status")).toContainText(
        "Saved to your library.",
    );
    await page
        .getByRole("navigation", { name: "Group settings" })
        .getByRole("button", { name: "Excerpts", exact: true })
        .click();
    const excerpts = [
        ["The Lord our God", "Brendy Mba"],
        ["Serve with gladness", "Psalm 100:2"],
        ["A heart of gratitude", ""],
    ];
    for (const [index, [body, reference]] of excerpts.entries()) {
        if (index > 0)
            await page
                .getByRole("button", { name: "Add excerpt", exact: true })
                .click();
        await page.getByLabel("Excerpt", { exact: true }).fill(body);
        await page.getByLabel("Reference or attribution").fill(reference);
        await page
            .getByRole("button", { name: "Add to list", exact: true })
            .click();
        await expect(page.getByRole("status")).toContainText(
            "Excerpt list saved.",
        );
        await expect(
            page.getByRole("button", { name: `Preview ${body}`, exact: true }),
        ).toBeVisible();
    }
    await page
        .getByRole("button", { name: "Preview The Lord our God", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Send to Live", exact: true })
        .click();
    await expect(page.locator(".live-monitor .card-body").last()).toHaveText(
        "The Lord our God",
    );
    await page
        .getByRole("button", { name: "OBS output link", exact: false })
        .click();
    const url = await page.getByLabel("OBS output URL").inputValue();
    await page.getByLabel("Close dialog").click();
    const output = await context.newPage();
    await output.goto(url);
    await expect(output.locator(".card-body").last()).toHaveText(
        "The Lord our God",
    );
    await page
        .getByRole("button", {
            name: "Preview Serve with gladness",
            exact: true,
        })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("Serve with gladness");
    await page
        .getByRole("button", { name: "Edit Serve with gladness", exact: true })
        .click();
    await page
        .getByLabel("Excerpt", { exact: true })
        .fill("Serve the Lord with gladness");
    await page.getByLabel("Reference or attribution").fill("Psalm 100:2 · KJV");
    await page
        .getByRole("button", { name: "Save excerpt", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText("Excerpt list saved.");
    await expect(output.locator(".card-body").last()).toHaveText(
        "The Lord our God",
    );
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await page.getByRole("button", { name: "Right half", exact: true }).click();
    await page.getByRole("button", { name: "Save group", exact: true }).click();
    await expect(page.getByRole("status")).toContainText(
        "Saved to your library.",
    );
    await expect(output.locator(".layout-left")).toHaveCount(1);
    await page
        .getByRole("button", { name: "Send to Live", exact: true })
        .click();
    await expect(output.locator(".layout-right")).toHaveCount(1);
    await expect(output.locator(".card-reference").last()).toHaveText(
        "Psalm 100:2 · KJV",
    );
    await page
        .getByRole("navigation", { name: "Group settings" })
        .getByRole("button", { name: "Excerpts", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Remove The Lord our God", exact: true })
        .click();
    await expect(
        page.getByRole("button", {
            name: "Preview The Lord our God",
            exact: true,
        }),
    ).toHaveCount(0);
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body").last(),
    ).toHaveText("Serve the Lord with gladness");
    await page
        .getByRole("button", {
            name: "Preview A heart of gratitude",
            exact: true,
        })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-reference").last(),
    ).toHaveCount(0);
    await expect(output.locator(".card-body").last()).toHaveText(
        "Serve the Lord with gladness",
    );
    await page.screenshot({
        path: "test-results/excerpt-group.png",
        fullPage: true,
    });
    await page.reload();
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Excerpts", exact: true })
        .click();
    await page
        .locator(".library-item")
        .filter({ hasText: "Sunday Excerpts test" })
        .first()
        .click();
    await expect(
        page.getByRole("button", {
            name: "Preview A heart of gratitude",
            exact: true,
        }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await expect(page.getByLabel("Background hex colour")).toHaveValue(
        "#234567",
    );
    await page
        .getByRole("navigation", { name: "Group settings" })
        .getByRole("button", { name: "Excerpts", exact: true })
        .click();
    await page
        .getByRole("button", {
            name: "Remove Serve the Lord with gladness",
            exact: true,
        })
        .click();
    await expect(
        page.getByRole("button", {
            name: "Preview Serve the Lord with gladness",
            exact: true,
        }),
    ).toHaveCount(0);
    await page
        .getByRole("button", {
            name: "Remove A heart of gratitude",
            exact: true,
        })
        .click();
    await expect(
        page.getByRole("button", { name: "Send to Live", exact: true }),
    ).toBeDisabled();
    await expect(
        page.locator(".monitor:not(.live-monitor) .graphic"),
    ).toHaveCount(0);
    await expect(output.locator(".card-body").last()).toHaveText(
        "Serve the Lord with gladness",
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
        path: "test-results/excerpt-group-mobile.png",
        fullPage: true,
    });
    expect(errors).toEqual([]);
});
