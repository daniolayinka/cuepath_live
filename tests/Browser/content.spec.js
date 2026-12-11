import { test, expect } from "@playwright/test";
import fs from "node:fs";

test("publish FAQs, edit page SEO and manage blog drafts without leaking changes", async ({
    page,
    context,
}) => {
    test.setTimeout(180000);
    test.skip(
        !process.env.ADMIN_BROWSER_EMAIL || !process.env.ADMIN_BROWSER_MAIL_LOG,
        "Requires an isolated staff fixture and test mail log.",
    );
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.goto("/admin");
    await page
        .getByLabel("Email address")
        .fill(process.env.ADMIN_BROWSER_EMAIL);
    await page.getByLabel("Password", { exact: true }).fill("password");
    await page.getByRole("button", { name: "Sign in", exact: true }).click();
    await expect(
        page.getByRole("heading", { name: "Verify your staff session" }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Send a new code" }).click();
    await expect(page.getByRole("status")).toContainText(
        "A verification code has been sent",
        { timeout: 15000 },
    );
    const mail = fs.readFileSync(process.env.ADMIN_BROWSER_MAIL_LOG, "utf8");
    const code = [...mail.matchAll(/^\s*(\d{6})\s*$/gm)].at(-1)?.[1];
    expect(code).toBeTruthy();
    await page.getByLabel("Six-digit verification code").fill(code);
    await page.getByRole("button", { name: "Open admin" }).click();
    await page.getByRole("link", { name: "FAQs", exact: true }).click();
    await page.getByRole("link", { name: "Create FAQ", exact: true }).click();
    await page
        .getByLabel("Question", { exact: true })
        .fill("Can we test the managed FAQ?");
    await page
        .getByLabel("Answer", { exact: true })
        .fill("Yes. This answer is managed in the admin.");
    await page.getByLabel("Display order").fill("1");
    await page
        .getByRole("button", { name: "Create draft", exact: true })
        .first()
        .click();
    await expect(page.getByRole("status")).toContainText("Draft created");
    const publicPage = await context.newPage();
    await publicPage.goto("/");
    await expect(
        publicPage.getByText("Can we test the managed FAQ?", { exact: true }),
    ).toHaveCount(0);
    await page
        .getByRole("button", { name: "Publish saved draft", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText("Published.");
    await publicPage.reload();
    const question = publicPage.getByText("Can we test the managed FAQ?", {
        exact: true,
    });
    await expect(question).toBeVisible();
    await question.focus();
    await publicPage.keyboard.press("Enter");
    await expect(
        publicPage.getByText("Yes. This answer is managed in the admin.", {
            exact: true,
        }),
    ).toBeVisible();
    await page.getByRole("link", { name: "Blog", exact: true }).click();
    await page
        .getByRole("link", { name: "Create article", exact: true })
        .click();
    await page
        .getByLabel("Title", { exact: true })
        .fill("Preparing your next event");
    await page
        .getByLabel("Excerpt", { exact: true })
        .fill("A guide to preparing cues.");
    await page
        .getByRole("textbox", { name: "Paragraph text 1", exact: true })
        .fill("Use Preview before sending a cue live.");
    await page.getByRole("button", { name: "+ Heading", exact: true }).click();
    await page
        .getByRole("textbox", { name: "Heading text 2", exact: true })
        .fill("Prepare first");
    await page
        .getByRole("button", { name: "+ Embed code / iframe", exact: true })
        .click();
    await page
        .getByLabel("Embed code 3", { exact: true })
        .fill(
            '<iframe src="https://www.youtube-nocookie.com/embed/demo" onload="bad()"></iframe>',
        );
    await page.getByLabel("Embed title", { exact: true }).fill("Event video");
    await context.route("https://www.youtube-nocookie.com/**", (route) =>
        route.fulfill({
            body: "<html><body>Test embedded video</body></html>",
            contentType: "text/html",
        }),
    );
    await page
        .getByLabel("Upload cover image")
        .setInputFiles("tests/Fixtures/sample-logo.png");
    await expect(page.getByRole("status")).toContainText(
        "Editorial image uploaded",
    );
    await page.getByLabel("Cover alternative text").fill("CuePath event guide");
    await page
        .getByLabel("Search title", { exact: true })
        .fill("Event preparation · CuePath");
    await page
        .getByLabel("Meta description", { exact: true })
        .fill("Prepare, preview and publish your event cues.");
    await page
        .getByRole("button", { name: "Create draft", exact: true })
        .first()
        .click();
    await expect(page.getByRole("status")).toContainText("Draft created");
    await expect(
        page.getByRole("link", { name: "Preview saved draft" }),
    ).toBeVisible();
    await page
        .getByRole("button", { name: "Publish saved draft", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText("Published.");
    await publicPage.goto("/blog/preparing-your-next-event");
    await expect(
        publicPage.getByRole("heading", { name: "Prepare first", exact: true }),
    ).toBeVisible();
    await expect(publicPage).toHaveTitle("Event preparation · CuePath");
    await expect(
        publicPage.locator('iframe[title="Event video"]'),
    ).toHaveAttribute(
        "sandbox",
        "allow-scripts allow-same-origin allow-forms allow-presentation",
    );
    await expect(
        publicPage.locator('iframe[title="Event video"]'),
    ).not.toHaveAttribute("onload", /./);
    await expect(
        publicPage.locator('head meta[name="description"]'),
    ).toHaveCount(1);
    const raw = await context.request.get("/blog/preparing-your-next-event");
    expect(await raw.text()).toContain(
        '<meta data-inertia="description" name="description" content="Prepare, preview and publish your event cues.">',
    );
    await page
        .getByRole("textbox", { name: "Paragraph text 1", exact: true })
        .fill("This is the next version.");
    await page
        .getByRole("textbox", { name: "Heading text 2", exact: true })
        .fill("Revised draft");
    await page
        .getByRole("button", { name: "Save draft", exact: true })
        .first()
        .click();
    await expect(page.getByRole("status")).toContainText("Draft saved");
    await publicPage.reload();
    await expect(
        publicPage.getByRole("heading", { name: "Prepare first", exact: true }),
    ).toBeVisible();
    await page.screenshot({
        path: test.info().outputPath("blog-editor.png"),
        fullPage: true,
    });
    await page
        .getByRole("button", { name: "Publish saved draft", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText("Published.");
    await publicPage.reload();
    await expect(
        publicPage.getByRole("heading", { name: "Revised draft", exact: true }),
    ).toBeVisible();
    await page.getByRole("link", { name: "Pages & SEO", exact: true }).click();
    const homeRow = page
        .getByRole("row")
        .filter({ has: page.getByText("home", { exact: true }) });
    await homeRow.getByRole("link", { name: "Edit →", exact: true }).click();
    await page
        .getByLabel("Search title", { exact: true })
        .fill("Managed home SEO · CuePath");
    await page
        .getByRole("button", { name: "Save draft", exact: true })
        .first()
        .click();
    await expect(page.getByRole("status")).toContainText("Draft saved");
    await page
        .getByRole("button", { name: "Publish saved draft", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText("Published.");
    await publicPage.goto("/");
    await expect(publicPage).toHaveTitle("Managed home SEO · CuePath");
    await page.getByRole("link", { name: "Blog", exact: true }).click();
    await page
        .getByRole("link", { name: "Preparing your next event", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Unpublish & archive", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText(
        "Unpublished and archived",
    );
    expect(
        (await context.request.get("/blog/preparing-your-next-event")).status(),
    ).toBe(404);
    expect(
        await (await context.request.get("/sitemap.xml")).text(),
    ).not.toContain("preparing-your-next-event");
    await page.getByRole("link", { name: "FAQs", exact: true }).click();
    await page
        .getByRole("link", {
            name: "Can we test the managed FAQ?",
            exact: true,
        })
        .click();
    await page
        .getByRole("button", { name: "Unpublish & archive", exact: true })
        .click();
    await expect(page.getByRole("status")).toContainText(
        "Unpublished and archived",
    );
    await publicPage.reload();
    await expect(
        publicPage.getByText("Can we test the managed FAQ?", { exact: true }),
    ).toHaveCount(0);
    await page.getByRole("link", { name: "Blog", exact: true }).click();
    await expect(
        page.getByRole("link", { name: "Create article", exact: true }),
    ).toBeVisible();
    await expect(page.locator(".content-status").first()).toHaveCSS(
        "position",
        "static",
    );
    await page.setViewportSize({ width: 390, height: 844 });
    await page.screenshot({
        path: test.info().outputPath("content-mobile.png"),
        fullPage: true,
    });
    expect(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth,
        ),
    ).toBe(true);
    await page.evaluate(() => localStorage.setItem("cuepath-theme", "dark"));
    await page.reload();
    await expect(page.locator(".admin-shell")).toHaveClass(/dark-mode/);
    await page.screenshot({
        path: test.info().outputPath("content-mobile-dark.png"),
        fullPage: true,
    });
    expect(errors).toEqual([]);
    await publicPage.close();
});
