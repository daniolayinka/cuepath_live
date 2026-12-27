import { copyProgrammeLink } from "./copy-programme-link.js";
import { test, expect } from "@playwright/test";

test("publishing keeps controls still, holds the previous graphic during a fade, and does not animate identical content", async ({
    page,
    context,
}) => {
    page.on("dialog", (dialog) => dialog.accept());
    await page.goto("/login");
    await page.getByLabel("Email address").fill("operator@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Browser-test-password!");
    await page
        .getByRole("button", { name: "Sign in", exact: true })
        .click();
    await page.getByRole("button", { name: "Studio settings", exact: true }).click();
    await page
        .getByRole("button", { name: "Transitions", exact: true })
        .click();
    await page.getByLabel("Fade duration", { exact: false }).focus();
    await page.keyboard.press("Home");
    for (let index = 0; index < 18; index++)
        await page.keyboard.press("ArrowRight");
    await page
        .getByRole("button", { name: "Save transition settings", exact: false })
        .click();
    await expect(page.getByRole("group", { name: "Studio settings" }).getByRole("status")).toContainText("Saved.");
    await page.getByLabel("Close Studio settings").click();
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Excerpts", exact: true })
        .click();
    await page.getByLabel("Group name").fill("Transition checks");
    for (const [index, body] of [
        "The first message",
        "The next message",
    ].entries()) {
        if (index > 0)
            await page
                .getByRole("button", { name: "Add excerpt", exact: true })
                .click();
        await page.getByLabel("Excerpt", { exact: true }).fill(body);
        await page
            .getByRole("button", { name: "Add to list", exact: true })
            .click();
        await expect(page.getByRole("status")).toContainText(
            "Excerpt list saved.",
        );
    }
    await page
        .getByRole("button", { name: "Preview The first message", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(page.locator(".live-monitor .graphic")).toHaveCount(1);
    await expect(page.locator(".live-monitor .graphic").last()).toHaveCSS(
        "opacity",
        "1",
    );
    await page.getByRole("button", { name: "Outputs", exact: true }).click();
    const url = await copyProgrammeLink(page);
    await page.getByLabel("Close Outputs").click();
    const output = await context.newPage();
    await output.goto(url);
    await expect(output.locator(".graphic").last()).toHaveCSS("opacity", "1");
    await page
        .getByRole("button", { name: "Preview The next message", exact: true })
        .click();
    await page.evaluate(() => {
        window.controlPositions = [];
        const stopAt = performance.now() + 1600;
        const sample = () => {
            window.controlPositions.push(
                document.querySelector(".workspace").getBoundingClientRect().y,
            );
            if (performance.now() < stopAt) requestAnimationFrame(sample);
        };
        sample();
    });
    await output.evaluate(() => {
        window.opacityFrames = [];
        const stopAt = performance.now() + 1600;
        const sample = () => {
            const opacities = [
                ...document.querySelectorAll(".canvas > .graphic"),
            ].map((node) => Number(getComputedStyle(node).opacity));
            window.opacityFrames.push(
                1 -
                    opacities.reduce(
                        (remaining, opacity) => remaining * (1 - opacity),
                        1,
                    ),
            );
            if (performance.now() < stopAt) requestAnimationFrame(sample);
        };
        sample();
    });
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(output.locator(".graphic")).toHaveCount(1);
    await expect(output.locator(".card-body").last()).toHaveText(
        "The next message",
    );
    await expect(output.locator(".graphic")).toHaveCount(1);
    await expect(output.locator(".graphic").last()).toHaveCSS("opacity", "1");
    const opacityFrames = await output.evaluate(() => window.opacityFrames);
    expect(opacityFrames.length).toBeGreaterThan(5);
    expect(Math.min(...opacityFrames)).toBeGreaterThanOrEqual(0.99);
    const positions = await page.evaluate(() => window.controlPositions);
    expect(Math.max(...positions) - Math.min(...positions)).toBeLessThan(1);
    await output.evaluate(() => {
        window.publishedGraphic = document.querySelector(".graphic");
        window.graphicMutations = 0;
        window.graphicObserver = new MutationObserver((records) => {
            window.graphicMutations += records.filter(
                (record) => record.type === "childList",
            ).length;
        });
        window.graphicObserver.observe(document.querySelector(".canvas"), {
            childList: true,
        });
    });
    await page
        .getByRole("button", { name: "Send Live", exact: true })
        .click();
    await expect(
        page.locator(".notification-region .banner.success"),
    ).toHaveCount(0);
    await output.waitForTimeout(1200);
    expect(
        await output.evaluate(
            () =>
                document.querySelector(".graphic") === window.publishedGraphic,
        ),
    ).toBe(true);
    expect(await output.evaluate(() => window.graphicMutations)).toBe(0);
    await expect(output.locator(".graphic").last()).toHaveCSS("opacity", "1");
    const layout = await page.evaluate(() => ({
        navigationBottom: document
            .querySelector(".topbar")
            .getBoundingClientRect().bottom,
        controlsTop: document
            .querySelector(".workspace")
            .getBoundingClientRect().top,
        controlsBottom: document
            .querySelector(".workspace")
            .getBoundingClientRect().bottom,
        footerTop: document
            .querySelector(".workspace-footer")
            .getBoundingClientRect().top,
    }));
    expect(layout.controlsTop - layout.navigationBottom).toBeLessThanOrEqual(
        24,
    );
    expect(layout.footerTop).toBeGreaterThanOrEqual(layout.controlsBottom);
    await expect(
        page.locator('.notification-region [role="status"]'),
    ).toHaveCount(0, { timeout: 6000 });
    expect(
        await page
            .locator(".workspace")
            .evaluate((element) => element.getBoundingClientRect().top),
    ).toBe(layout.controlsTop);
    await page.getByRole("button", { name: "Clear Live", exact: true }).click();
    await expect(output.locator(".graphic")).toHaveCount(0);
    await expect(output.locator("body")).toHaveCSS(
        "background-color",
        "rgba(0, 0, 0, 0)",
    );
});
