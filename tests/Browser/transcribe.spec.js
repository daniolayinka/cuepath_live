import { test, expect } from "@playwright/test";

async function mockSpeech(page, available = "available") {
    await page.addInitScript(
        ({ available }) => {
            window.speechTest = { starts: 0, stopped: 0, inputs: [] };
            class LocalRecognition {
                processLocally = false;
                static async available() {
                    return available;
                }
                static async install() {
                    return true;
                }
                constructor() {
                    window.speechTest.latest = this;
                }
                start(track) {
                    if (!this.processLocally)
                        throw new Error("Online recognition is forbidden");
                    window.speechTest.starts++;
                    window.speechTest.inputs.push(track.label);
                    queueMicrotask(() => this.onstart?.());
                }
                stop() {
                    window.speechTest.stopped++;
                    queueMicrotask(() => this.onend?.());
                }
                abort() {
                    queueMicrotask(() => this.onend?.());
                }
            }
            LocalRecognition.prototype.processLocally = false;
            window.SpeechRecognition = LocalRecognition;
            const getUserMedia = async () => {
                const context = new AudioContext();
                const destination = context.createMediaStreamDestination();
                window.speechTest.context = context;
                window.speechTest.track =
                    destination.stream.getAudioTracks()[0];
                return destination.stream;
            };
            Object.defineProperty(navigator.mediaDevices, "getUserMedia", {
                value: getUserMedia,
            });
            Object.defineProperty(navigator.mediaDevices, "enumerateDevices", {
                value: async () => [
                    {
                        kind: "audioinput",
                        deviceId: "fake-mixer",
                        label: "Test mixer",
                    },
                ],
            });
        },
        { available },
    );
}
async function emit(page, body = "The Lord is my shepherd.", final = true) {
    await page.evaluate(
        ({ body, final }) => {
            const result = [{ transcript: body }];
            result.isFinal = final;
            const recognition = window.speechTest.latest;
            const results = recognition.results || [];
            const previous = results.at(-1);
            if (
                !previous ||
                (previous.isFinal && previous[0].transcript !== body)
            )
                results.push(result);
            else if (!previous.isFinal) results[results.length - 1] = result;
            recognition.results = results;
            recognition.onresult({ results });
        },
        { body, final },
    );
}
async function signIn(page) {
    await page.goto("/login");
    if (await page.getByLabel("Your name", { exact: true }).isVisible()) {
        await page
            .getByLabel("Your name", { exact: true })
            .fill("Test operator");
        await page.getByLabel("Confirm password").fill("Test-password-123");
    }
    await page.getByLabel("Email address").fill("operator@example.test");
    await page
        .getByLabel("Password", { exact: true })
        .fill("Test-password-123");
    await page
        .getByRole("button", { name: /Create studio|Open studio/ })
        .click();
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Transcribe", exact: true })
        .click();
    await expect(
        page.getByRole("button", { name: "Capture", exact: true }),
    ).toBeVisible();
}
test.describe.configure({ mode: "serial" });
test("capture survives all sections, saves final results once, resumes and releases input", async ({
    page,
}) => {
    await mockSpeech(page);
    await signIn(page);
    await page.getByLabel("New group name").fill("Sunday service");
    await page
        .getByRole("button", { name: "Create group", exact: true })
        .click();
    await expect(
        page.getByRole("heading", { name: "Sunday service", exact: true }),
    ).toBeVisible();
    await expect(page.locator(".transcribe-module .toast")).toHaveCount(0);
    await expect(page.locator('.content-footer [role="status"]')).toHaveText(
        "Group created.",
    );
    await page
        .getByRole("button", { name: "Start listening", exact: true })
        .click();
    await expect(
        page.getByRole("status").filter({ hasText: "Listening" }),
    ).toBeVisible();
    await emit(page);
    await emit(page);
    await emit(page, "This continues the same thought.");
    await expect(page.locator(".paragraph-preview").first()).toContainText(
        "The Lord is my shepherd. This continues the same thought.",
    );
    await expect(page.locator(".transcript-entry")).toHaveCount(1);
    await emit(page, "Unconfirmed words that will change", false);
    await expect(page.locator(".interim")).toContainText(
        "Unconfirmed words that will change",
    );
    await expect(page.locator(".paragraph-preview").first()).toHaveText(
        "The Lord is my shepherd. This continues the same thought.",
    );
    await expect(page.locator(".interim")).toContainText("not saved");
    await emit(page, "Revised provisional words", false);
    await expect(page.locator(".interim")).toContainText(
        "Revised provisional words",
    );
    await expect(page.locator(".paragraph-preview").first()).toHaveText(
        "The Lord is my shepherd. This continues the same thought.",
    );
    await page.evaluate(() => {
        const recognition = window.speechTest.latest;
        recognition.results.pop();
        recognition.onresult({ results: recognition.results });
    });
    await page
        .getByRole("button", { name: "New paragraph", exact: true })
        .click();
    await expect(page.locator(".transcript-entry.pending")).toHaveCount(0);
    await page
        .getByRole("navigation", { name: "Main navigation" })
        .getByRole("button", { name: "Transcribe", exact: true })
        .isVisible();
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Songs", exact: true })
        .click();
    await expect(
        page.getByRole("button", { name: "Pause", exact: true }),
    ).toBeHidden();
    await expect(page.locator("#transcribe-capture-controls")).toHaveCount(0);
    const railTranscribe = page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Transcribe", exact: true });
    await expect(railTranscribe).toHaveAttribute(
        "data-capture-state",
        "listening",
    );
    await expect(railTranscribe.locator(".capture-badge")).toBeVisible();
    await expect(page.locator(".top-navigation .capture-badge")).toBeVisible();
    await page.screenshot({
        path: "/tmp/stream-assets-transcribe-review/background-session.png",
        fullPage: true,
    });
    expect(await page.evaluate(() => speechTest.starts)).toBe(1);
    await emit(page, "Captured while Songs is open.");
    await page
        .getByRole("navigation", { name: "Content sections" })
        .getByRole("button", { name: "Transcribe", exact: true })
        .click();
    await page.getByRole("button", { name: "Library", exact: true }).click();
    await page
        .getByRole("button", { name: "Audio setup", exact: true })
        .first()
        .click();
    await expect(
        page.getByRole("button", { name: "Pause", exact: true }),
    ).toBeVisible();
    const tabs = page.getByRole("navigation", { name: "Transcribe settings" });
    const beforeScroll = await tabs.boundingBox();
    await page
        .locator(".transcribe-editor-scroll")
        .evaluate((el) => (el.scrollTop = el.scrollHeight));
    expect((await tabs.boundingBox()).y).toBeCloseTo(beforeScroll.y);
    expect(await page.evaluate(() => speechTest.starts)).toBe(1);
    await page.getByRole("button", { name: "Pause", exact: true }).click();
    await expect(
        page.getByRole("button", { name: "Resume", exact: true }),
    ).toBeVisible();
    await expect(
        page.locator(".section-rail .capture-badge.paused"),
    ).toBeVisible();
    expect(await page.evaluate(() => speechTest.track.readyState)).toBe(
        "ended",
    );
    await page.getByRole("button", { name: "Resume", exact: true }).click();
    await expect(
        page.getByRole("button", { name: "Pause", exact: true }),
    ).toBeVisible();
    await emit(page, "These words came after the pause.");
    await page.getByRole("button", { name: "Stop", exact: true }).click();
    await page.getByRole("button", { name: "Capture", exact: true }).click();
    await expect(page.locator(".transcript-entry")).toHaveCount(3);
    expect(await page.evaluate(() => speechTest.track.readyState)).toBe(
        "ended",
    );
    await page
        .getByRole("button", { name: "Edit paragraph", exact: true })
        .first()
        .click();
    await page
        .getByLabel("Paragraph text")
        .fill("Reviewed transcript with a corrected name.");
    await page
        .getByRole("button", { name: "Save paragraph", exact: true })
        .click();
    await expect(
        page
            .locator(".paragraph-preview")
            .filter({ hasText: "Reviewed transcript with a corrected name." }),
    ).toBeVisible();
    await page.reload();
    await expect(page.locator(".transcript-entry")).toHaveCount(3);
    await expect(
        page
            .locator(".paragraph-preview")
            .filter({ hasText: "Reviewed transcript with a corrected name." }),
    ).toBeVisible();
    await expect(
        page.getByRole("button", { name: "OBS output link", exact: true }),
    ).toHaveText("");
    await expect(
        page.getByRole("button", { name: "Open projector", exact: true }),
    ).toHaveText("");
    await page.getByRole("button", { name: "Appearance", exact: true }).click();
    const formats = page.getByLabel("Screen format", { exact: true });
    await expect(formats.locator("option")).toHaveCount(4);
    for (const [name, layout] of [
        ["Fullscreen", "full"],
        ["Left half", "left"],
        ["Right half", "right"],
        ["Lower quarter", "quarter"],
    ]) {
        await formats.selectOption(layout);
        await expect(
            page.locator(".monitor:not(.live-monitor) .graphic"),
        ).toHaveClass(new RegExp("layout-" + layout));
    }
    const design = page.locator(".content-panel .appearance-options");
    await expect(design.getByText("Appearance", { exact: true })).toBeVisible();
    const originalColour = await design
        .getByLabel("Background hex colour", { exact: true })
        .inputValue();
    await design
        .getByLabel("Background hex colour", { exact: true })
        .fill("#123456");
    await expect(
        design.getByLabel("Background colour", { exact: true }),
    ).toHaveValue("#123456");
    await design
        .getByRole("button", { name: "Use defaults", exact: true })
        .click();
    await expect(
        design.getByLabel("Background hex colour", { exact: true }),
    ).toHaveValue(originalColour);
    await expect(
        page
            .locator(".content-footer")
            .getByRole("button", { name: "Save appearance", exact: true }),
    ).toBeVisible();
    await page.screenshot({
        path: "/tmp/stream-assets-transcribe-review/design-standard.png",
        fullPage: true,
    });
    const type = page.getByRole("group", {
        name: "Text formatting",
        exact: true,
    });
    await type.getByRole("button", { name: "Italic", exact: true }).click();
    await type.getByRole("button", { name: "Align left", exact: true }).click();
    await type.getByRole("button", { name: "Bold", exact: true }).click();
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body"),
    ).toHaveCSS("font-style", "italic");
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body"),
    ).toHaveCSS("text-align", "left");
    await expect(
        page.locator(".monitor:not(.live-monitor) .card-body"),
    ).toHaveCSS("font-weight", "400");
    await page
        .getByRole("button", { name: "Save appearance", exact: true })
        .click();
    await page.getByRole("button", { name: "Capture", exact: true }).click();
    await page
        .getByRole("button", { name: "Send paragraph to Live", exact: true })
        .first()
        .click();
    await expect(page.locator(".live-monitor .card-body")).toHaveText(
        "Reviewed transcript with a corrected name.",
    );
    await expect(page.locator(".live-monitor .graphic")).toHaveClass(
        /layout-quarter/,
    );
    await page.screenshot({
        path: "/tmp/stream-assets-transcribe-review/desktop.png",
        fullPage: true,
    });
});
test("failed saves recover after reload without duplicate entries", async ({
    page,
}) => {
    await mockSpeech(page);
    await signIn(page);
    await page.route("**/studio/transcribe/groups/*/entries", (route) =>
        route.abort("failed"),
    );
    await page
        .getByRole("button", { name: "Start capture", exact: true })
        .click();
    await expect(
        page.getByRole("button", { name: "Pause", exact: true }),
    ).toBeVisible();
    await emit(page, "Keep these words through a connection failure.");
    await page
        .getByRole("button", { name: "New paragraph", exact: true })
        .click();
    await expect(page.getByText(/Text is waiting to save/)).toBeVisible();
    await page.getByRole("button", { name: "Stop", exact: true }).click();
    await page.unroute("**/studio/transcribe/groups/*/entries");
    page.once("dialog", (dialog) => dialog.accept());
    await page.reload();
    await expect(
        page.getByText("Keep these words through a connection failure.", {
            exact: true,
        }),
    ).toBeVisible();
    await expect(page.locator(".transcript-entry.pending")).toHaveCount(0);
    await expect(page.locator(".transcript-entry")).toHaveCount(4);
});
test("missing local model prevents capture and offers explicit setup", async ({
    page,
}) => {
    await mockSpeech(page, "downloadable");
    await signIn(page);
    await expect(
        page.getByRole("button", { name: "Start capture", exact: true }),
    ).toBeDisabled();
    await page
        .getByRole("button", { name: "Audio setup", exact: true })
        .first()
        .click();
    await expect(
        page.getByRole("button", {
            name: "Download language pack",
            exact: true,
        }),
    ).toBeVisible();
    expect(await page.evaluate(() => speechTest.starts)).toBe(0);
    await page.screenshot({
        path: "/tmp/stream-assets-transcribe-review/audio-setup.png",
        fullPage: true,
    });
});
test("unsupported local recognition keeps saved paragraphs usable", async ({
    page,
}) => {
    await mockSpeech(page);
    await page.addInitScript(() => {
        delete window.SpeechRecognition.prototype.processLocally;
    });
    await signIn(page);
    await expect(page.locator(".browser-support")).toContainText(
        "Use Chrome to listen",
    );
    await expect(
        page.getByRole("button", { name: "Start capture", exact: true }),
    ).toBeDisabled();
    await expect(
        page
            .getByRole("button", { name: "Edit paragraph", exact: true })
            .first(),
    ).toBeEnabled();
    await page
        .getByRole("button", { name: "Send paragraph to Live", exact: true })
        .first()
        .click();
    await expect(page.locator(".live-monitor .card-body")).toHaveText(
        "Reviewed transcript with a corrected name.",
    );
    expect(await page.evaluate(() => speechTest.starts)).toBe(0);
});
test("existing fragments can be merged without replacing the published copy", async ({
    page,
}) => {
    await mockSpeech(page);
    await signIn(page);
    const rows = page.locator(".transcript-entry");
    await expect(rows).toHaveCount(4);
    const liveBefore = await page
        .locator(".live-monitor .card-body")
        .textContent();
    await page
        .getByRole("button", {
            name: "Merge with previous paragraph",
            exact: true,
        })
        .last()
        .click();
    await expect(rows).toHaveCount(3);
    await expect(rows.last()).toContainText(
        "These words came after the pause. Keep these words through a connection failure.",
    );
    await expect(page.locator(".live-monitor .card-body")).toHaveText(
        liveBefore,
    );
});
test("mobile workspace has no horizontal overflow", async ({ page }) => {
    await mockSpeech(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page);
    expect(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth,
        ),
    ).toBe(true);
    await expect(
        page.getByRole("button", { name: "Start capture", exact: true }),
    ).toBeVisible();
    await page.screenshot({
        path: "/tmp/stream-assets-transcribe-review/mobile.png",
        fullPage: true,
    });
});
