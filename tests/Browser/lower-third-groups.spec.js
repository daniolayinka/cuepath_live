import { test, expect } from "@playwright/test";

test("a lower-third group reuses its design across a saved list of names", async ({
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
    await expect(page.getByLabel("Group name")).toBeVisible();
    if (
        await page
            .getByRole("button", { name: "Clear Live", exact: true })
            .isEnabled()
    ) {
        await page
            .getByRole("button", { name: "Clear Live", exact: true })
            .click();
    }
    await page.getByLabel("Group name").fill("Sundays roster");
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await page
        .getByRole("button", { name: "Without logo", exact: true })
        .click();
    await page.getByLabel("Background hex colour").fill("#123456");
    await page.getByRole("button", { name: "Save group", exact: true }).click();
    await expect(page.getByRole("status")).toContainText(
        "Saved to your library.",
    );
    await page.getByRole("button", { name: "Names", exact: true }).click();
    for (const [index, [name, title]] of [
        ["Brendy Mba", "Senior Elder"],
        ["Carol Ndukwe", "Minister"],
        ["Pastor Bukcle", ""],
    ].entries()) {
        if (index > 0)
            await page
                .getByRole("button", { name: "Add name", exact: true })
                .click();
        await page.getByLabel("Speaker name").fill(name);
        await page.getByLabel("Title or organisation").fill(title);
        await page
            .getByRole("button", { name: "Add to list", exact: true })
            .click();
        await expect(page.getByRole("status")).toContainText(
            "Name list saved.",
        );
        await expect(
            page.getByRole("button", { name: `Preview ${name}`, exact: true }),
        ).toBeVisible();
    }
    await expect(page.locator(".live-monitor .graphic")).toHaveCount(0);
    await page
        .getByRole("button", { name: "Preview Brendy Mba", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .tag-name").last(),
    ).toHaveText("Brendy Mba");
    await page
        .getByRole("button", { name: "Send to Live", exact: true })
        .click();
    await expect(page.locator(".live-monitor .tag-name").last()).toHaveText(
        "Brendy Mba",
    );
    await page
        .getByRole("button", { name: "OBS output link", exact: false })
        .click();
    const outputUrl = await page.getByLabel("OBS output URL").inputValue();
    await page.getByLabel("Close dialog").click();
    const output = await context.newPage();
    await output.goto(outputUrl);
    await page
        .getByRole("button", { name: "Preview Carol Ndukwe", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .tag-name").last(),
    ).toHaveText("Carol Ndukwe");
    await expect(output.locator(".tag-name").last()).toHaveText("Brendy Mba");
    await page
        .getByRole("button", { name: "Edit Carol Ndukwe", exact: true })
        .click();
    await page.getByLabel("Title or organisation").fill("Minister of worship");
    await page.getByRole("button", { name: "Save name", exact: true }).click();
    await expect(page.getByRole("status")).toContainText("Name list saved.");
    await expect(output.locator(".tag-name").last()).toHaveText("Brendy Mba");
    await page
        .getByRole("button", { name: "Send to Live", exact: true })
        .click();
    await expect(output.locator(".tag-name").last()).toHaveText("Carol Ndukwe");
    await expect(output.locator(".tag-subtitle").last()).toHaveText(
        "Minister of worship",
    );
    await page
        .getByRole("button", { name: "Remove Brendy Mba", exact: true })
        .click();
    await expect(
        page.getByRole("button", { name: "Preview Brendy Mba", exact: true }),
    ).toHaveCount(0);
    await expect(
        page.locator(".monitor:not(.live-monitor) .tag-name").last(),
    ).toHaveText("Carol Ndukwe");
    await page
        .getByRole("button", { name: "Preview Pastor Bukcle", exact: true })
        .click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .tag-name").last(),
    ).toHaveText("Pastor Bukcle");
    await expect(
        page.locator(".monitor:not(.live-monitor) .tag-subtitle").last(),
    ).toHaveCount(0);
    await expect(output.locator(".tag-name").last()).toHaveText("Carol Ndukwe");
    await expect(output.locator(".graphic").last()).toHaveCSS("opacity", "1");
    await page.screenshot({
        path: "test-results/lower-third-group.png",
        fullPage: true,
    });
    await page.reload();
    await page
        .locator(".library-item")
        .filter({ hasText: "Sundays roster" })
        .first()
        .click();
    await expect(
        page.getByRole("button", { name: "Preview Carol Ndukwe", exact: true }),
    ).toBeVisible();
    await expect(
        page.getByRole("button", {
            name: "Preview Pastor Bukcle",
            exact: true,
        }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Design", exact: true }).click();
    await expect(page.getByLabel("Background hex colour")).toHaveValue(
        "#123456",
    );
    await page.getByRole("button", { name: "Names", exact: true }).click();
    await page
        .getByRole("button", { name: "Remove Carol Ndukwe", exact: true })
        .click();
    await expect(
        page.getByRole("button", { name: "Preview Carol Ndukwe", exact: true }),
    ).toHaveCount(0);
    await page
        .getByRole("button", { name: "Remove Pastor Bukcle", exact: true })
        .click();
    await expect(
        page.getByRole("button", { name: "Send to Live", exact: true }),
    ).toBeDisabled();
    await expect(
        page.locator(".monitor:not(.live-monitor) .graphic"),
    ).toHaveCount(0);
    await expect(output.locator(".tag-name").last()).toHaveText("Carol Ndukwe");
    await page.setViewportSize({ width: 390, height: 844 });
    await expect
        .poll(() =>
            page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        )
        .toBeTruthy();
    await page.screenshot({
        path: "test-results/lower-third-group-mobile.png",
        fullPage: true,
    });
    expect(errors).toEqual([]);
});
