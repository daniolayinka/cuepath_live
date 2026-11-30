import { test, expect } from "@playwright/test";
import { bibleSlides } from "../../resources/js/lib/bibleSlides.js";

test("Bible Preview paginates source text without changing Unicode, numbering or attribution", () => {
    const passage = {
        reference: "John 3",
        copyright: "© Fixture",
        fums_token: "fixture-token",
        verses: [
            { number: 1, text: "é".repeat(170) },
            { number: 2, text: "🙂".repeat(170) },
            { number: 4, text: "Short text" },
        ],
    };
    const config = { layout: "left", font_size: 86, logo_id: 7 };
    const slides = bibleSlides(passage, [4, 2, 1], config, "NIV", [
        { id: 7, url: "/fixture.png" },
    ]);
    expect(slides.map((slide) => slide.reference)).toEqual([
        "John 3:1–2 · NIV",
        "John 3:4 · NIV",
    ]);
    expect(slides[0].body).toBe(
        `1 ${passage.verses[0].text}\n2 ${passage.verses[1].text}`,
    );
    expect(slides[1]).toMatchObject({
        body: "4 Short text",
        copyright: "© Fixture",
        fums_token: "fixture-token",
        logo_url: "/fixture.png",
    });
    expect(
        bibleSlides(
            passage,
            [1, 2, 4],
            { ...config, layout: "quarter" },
            "NIV",
        ).map((slide) => slide.reference),
    ).toEqual(["John 3:1 · NIV", "John 3:2, 4 · NIV"]);
});

test("Bible retains the current passage on a slow request, times out with Retry, and previews locally", async ({
    page,
    context,
}) => {
    await page.clock.install();
    let chapterRequests = 0,
        previewRequests = 0,
        attempts = 0,
        releaseOld;
    const oldRequest = new Promise((resolve) => {
        releaseOld = resolve;
    });
    const source = (chapter) => ({
        reference: `John ${chapter}`,
        copyright: "© Fixture only.",
        fums_token: "fixture-token",
        verses: [
            { number: 1, text: `Chapter ${chapter} first source verse.` },
            { number: 2, text: `Chapter ${chapter} second source verse.` },
        ],
    });
    await page.route("https://pkg.api.bible/**", (route) =>
        route.fulfill({ body: "", contentType: "text/javascript" }),
    );
    await page.route("**/studio/bible/**", async (route) => {
        const url = new URL(route.request().url());
        let data;
        if (url.pathname.endsWith("/translations"))
            data = [{ code: "NIV", name: "Fixture NIV" }];
        else if (url.pathname.endsWith("/books"))
            data = [
                {
                    id: "JHN",
                    name: "John",
                    chapters: [3, 4].map((number) => ({
                        id: `JHN.${number}`,
                        number,
                    })),
                },
            ];
        else if (url.pathname.endsWith("/chapter")) {
            chapterRequests++;
            if (url.searchParams.get("chapter") === "JHN.4") {
                attempts++;
                if (attempts === 1) {
                    await oldRequest;
                    // A late result from the timed-out request must never replace the successful retry.
                    await route
                        .fulfill({
                            json: {
                                ...source(4),
                                reference: "Outdated response",
                            },
                        })
                        .catch(() => {});
                    return;
                }
                data = source(4);
            } else data = source(3);
        } else {
            previewRequests++;
            await route.fulfill({
                status: 503,
                json: {
                    message: "Preview must not request source text again.",
                },
            });
            return;
        }
        await route.fulfill({ json: data });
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
    await page
        .getByRole("combobox", { name: "Bible book", exact: true })
        .fill("John");
    await page.getByRole("option", { name: "John", exact: true }).click();
    async function chooseChapter(number) {
        await page
            .getByRole("combobox", { name: "Bible chapter", exact: true })
            .fill(String(number));
        await page
            .getByRole("listbox", { name: "Bible chapters" })
            .getByRole("option", { name: String(number), exact: true })
            .click();
    }
    await chooseChapter(3);
    await expect(
        page.getByRole("button", { name: "Verse 1", exact: true }),
    ).toBeEnabled();
    await context.setOffline(true);
    await page.getByRole("button", { name: "Verse 1", exact: true }).click();
    const preview = page
        .locator(".monitor:not(.live-monitor) .card-body")
        .last();
    await expect(preview).toHaveText("1 Chapter 3 first source verse.");
    await page
        .getByRole("button", { name: "Verse 2", exact: true })
        .click({ modifiers: ["Shift"] });
    await expect(preview).toContainText("2 Chapter 3 second source verse.");
    expect(chapterRequests).toBe(1);
    expect(previewRequests).toBe(0);
    await context.setOffline(false);
    await chooseChapter(4);
    await expect(page.locator(".bible-loading")).toBeVisible();
    await expect(
        page.getByRole("heading", { name: "John 3", exact: true }),
    ).toBeVisible();
    await expect(preview).toContainText("Chapter 3 first source verse.");
    await expect(
        page.getByRole("button", { name: "Verse 1", exact: true }),
    ).toBeDisabled();
    await expect(
        page.getByRole("button", { name: "Send to Live", exact: true }),
    ).toBeDisabled();
    await page.clock.fastForward(20001);
    await expect(page.getByRole("alert")).toContainText("too long to load");
    await expect(page.locator(".bible-loading")).toHaveCount(0);
    await expect(preview).toContainText("Chapter 3 first source verse.");
    await page.getByRole("button", { name: "Retry", exact: true }).click();
    await expect(
        page.getByRole("heading", { name: "John 4", exact: true }),
    ).toBeVisible();
    releaseOld();
    await expect(
        page.getByRole("button", { name: "Verse 1", exact: true }),
    ).toBeEnabled();
    await page.getByRole("button", { name: "Verse 1", exact: true }).click();
    await expect(preview).toHaveText("1 Chapter 4 first source verse.");
    expect(chapterRequests).toBe(3);
    expect(previewRequests).toBe(0);
    const stored = await page.evaluate(() =>
        Object.keys(localStorage)
            .filter((key) => key.startsWith("newtribes.workspace"))
            .map((key) => localStorage.getItem(key))
            .join(""),
    );
    expect(stored).not.toContain("first source verse");
});
