import { test, expect } from "@playwright/test";
import fs from "node:fs";

// Presentation proof uses mocked Inertia responses; backend publication is covered by AuthPresentationTest.
test("authentication image editor uploads, resets and submits a draft on desktop and mobile", async ({
    page,
}) => {
    test.skip(
        !process.env.AUTH_IMAGE_BROWSER_PROOF,
        "Requires the isolated static build server.",
    );
    const manifest = JSON.parse(
        fs.readFileSync("public/build/manifest.json", "utf8"),
    );
    const asset = manifest["resources/js/app.js"];
    const slots = {
        scripture: "Scripture",
        lyrics: "Lyrics",
        live_graphics: "Live Graphics",
        transcription: "Transcription",
        capture_card: "Capture card / webcam",
        remote_link: "Remote link",
        audio_input: "Audio input",
    };
    const images = Object.fromEntries(
        Object.keys(slots).map((key) => [key, { asset_id: null, alt: "" }]),
    );
    const props = {
        navigation: [
            {
                section: "content.pages",
                url: "/admin/content/pages",
                label: "Pages & SEO",
            },
        ],
        staffRole: "administrator",
        urls: { logout: "/logout", studio: "/" },
        kind: "page",
        mode: "edit",
        entry: {
            id: 501,
            version: 1,
            status: "published",
            unpublished_changes: false,
        },
        draft: {
            title: "Authentication screens",
            slug: "auth-presentation",
            indexable: false,
            follow_links: false,
            auth_images: images,
        },
        revisions: { data: [] },
        listUrl: "/admin/content/pages",
        saveUrl: "/admin/content/501",
        uploadUrl: "/admin/content/media",
        publicationUrl: "/admin/content/501/publication",
        previewUrl: "/admin/content/501/preview",
        canPublish: true,
        authImageSlots: slots,
        authImagePreviews: {},
        errors: {},
        uploadedAsset: null,
    };
    const snapshot = (data = props) => ({
        component: "AdminContent",
        props: data,
        url: "/admin/content/501/edit",
        version: null,
    });
    const html = `<!doctype html><html><head><meta name="csrf-token" content="fixture">${(asset.css || []).map((file) => `<link rel="stylesheet" href="/build/${file}">`).join("")}</head><body><script data-page="app" type="application/json">${JSON.stringify(snapshot())}</script><div id="app"></div><script type="module" src="/build/${asset.file}"></script></body></html>`;
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.route("**/admin/content/501/edit", (route) =>
        route.fulfill({ contentType: "text/html", body: html }),
    );
    await page.route("**/admin/content/media", (route) => {
        const lyrics = route
            .request()
            .postDataBuffer()
            .includes(Buffer.from("lyrics"));
        return route.fulfill({
            status: 201,
            json: {
                id: lyrics
                    ? "22222222-2222-4222-8222-222222222222"
                    : "11111111-1111-4111-8111-111111111111",
                slot: "auth",
                auth_key: lyrics ? "lyrics" : "scripture",
                url: "/brand/cuepath-icon-32.png",
            },
        });
    });
    let saved;
    await page.route("**/admin/content/501", (route) => {
        saved = route.request().postDataJSON();
        return route.fulfill({
            headers: {
                "X-Inertia": "true",
                "Content-Type": "application/json",
            },
            body: JSON.stringify(
                snapshot({
                    ...props,
                    draft: saved,
                    entry: { ...props.entry, version: 2 },
                }),
            ),
        });
    });
    await page.goto("/admin/content/501/edit");
    await expect(
        page.getByRole("heading", { name: "Authentication scenario images" }),
    ).toBeVisible();
    await expect(page.getByLabel("Replace image", { exact: true })).toHaveCount(
        7,
    );
    await page
        .getByLabel("Replace image", { exact: true })
        .first()
        .setInputFiles("public/brand/cuepath-icon-32.png");
    await expect(
        page.getByRole("button", { name: "Reset to default", exact: true }),
    ).toBeVisible();
    await page
        .getByLabel("Alternative text", { exact: true })
        .first()
        .fill("Updated Scripture capture");
    const replacements = page.getByLabel("Replace image", { exact: true });
    await replacements.nth(1).setInputFiles("public/brand/cuepath-icon-32.png");
    await expect(
        page.getByRole("button", { name: "Reset to default", exact: true }),
    ).toHaveCount(2);
    await expect(
        page.getByLabel("Alternative text", { exact: true }).first(),
    ).toHaveValue("Updated Scripture capture");
    await page
        .getByLabel("Alternative text", { exact: true })
        .nth(1)
        .fill("Updated lyrics");
    await page.screenshot({
        path: test.info().outputPath("auth-images-desktop.png"),
        fullPage: true,
    });
    await page
        .getByRole("button", { name: "Reset to default", exact: true })
        .first()
        .click();
    await expect(
        page.getByRole("button", { name: "Reset to default", exact: true }),
    ).toHaveCount(1);
    await page
        .locator("#content-editor")
        .getByRole("button", { name: "Save draft", exact: true })
        .click();
    await expect
        .poll(() => saved?.auth_images?.scripture)
        .toEqual({ asset_id: null, alt: "" });
    expect(saved.auth_images.lyrics).toEqual({
        asset_id: "22222222-2222-4222-8222-222222222222",
        alt: "Updated lyrics",
    });
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(
        page.getByRole("heading", { name: "Authentication scenario images" }),
    ).toBeVisible();
    expect(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
    ).toBe(true);
    await page.screenshot({
        path: test.info().outputPath("auth-images-mobile.png"),
        fullPage: true,
    });
    expect(errors).toEqual([]);
});
