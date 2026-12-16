import { test, before, after } from "node:test";
import assert from "node:assert/strict";
import { build } from "vite";
import vue from "@vitejs/plugin-vue";
import { mkdir } from "node:fs/promises";
import { chromium } from "@playwright/test";

let browser, page;
before(async () => {
    const result = await build({
        configFile: false,
        define: { "process.env.NODE_ENV": JSON.stringify("production") },
        plugins: [
            vue(),
            {
                name: "presentation-test-entry",
                resolveId(id) {
                    if (
                        id === "presentation-test" ||
                        id.endsWith("/presentation-test")
                    )
                        return "\0presentation-test";
                },
                load(id) {
                    if (id === "\0presentation-test")
                        return `import {createApp,reactive,h} from 'vue';
                    import Presentation from ${JSON.stringify(new URL("../../resources/js/Components/NativePresentation.vue", import.meta.url).pathname)};
                    import Editor from ${JSON.stringify(new URL("../../resources/js/Components/WordSlidesEditor.vue", import.meta.url).pathname)};
                    import MediaLayer from ${JSON.stringify(new URL("../../resources/js/Components/MediaLayer.vue", import.meta.url).pathname)};
                    import Workspace from ${JSON.stringify(new URL("../../resources/js/Components/MediaWorkspace.vue", import.meta.url).pathname)};
                    window.state=reactive({metadata:{slides:[]},page:1});
                    window.events=[];
                    createApp({render:()=>window.state.output ? h(MediaLayer,{background:window.state.background}) : window.state.workspace ? h(Workspace,{key:window.state.workspaceKey||'workspace',kind:'file',active:true,memory:window.state.workspaceMemory||{groupId:'test-group',groupDraft:false,groupName:'Briefings',savedGroupName:'Briefings',addingItem:false},onPreview:preview=>window.preview=preview,onReady:ready=>window.canSend=ready}) : window.state.editor ? h(Editor,{asset:window.state.asset,groupId:'test-group',onSaved:asset=>window.saved=asset,onPreview:preview=>window.preview=preview}) : h(Presentation,{metadata:window.state.metadata,page:1,onOverflow:event=>window.events.push(event)})}).mount('#app');`;
                },
            },
        ],
        logLevel: "error",
        build: {
            write: false,
            lib: { entry: "presentation-test", formats: ["es"] },
        },
    });
    const outputs = (Array.isArray(result) ? result[0] : result).output;
    const script = outputs.find(
        (output) => output.type === "chunk" && output.isEntry,
    ).code;
    const css = outputs
        .filter((output) => output.fileName.endsWith(".css"))
        .map((output) => output.source)
        .join("\n");
    browser = await chromium.launch({
        ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE
            ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE }
            : { channel: "chrome" }),
        timeout: 15000,
    });
    page = await browser.newPage({ viewport: { width: 1280, height: 720 } });
    page.setDefaultTimeout(5000);
    page.on("pageerror", (error) => console.error(error.message));
    await page.route("http://127.0.0.1:8129/**", (route) => {
        const resource = outputs.find(
            (output) =>
                "/" + output.fileName ===
                new URL(route.request().url()).pathname,
        );
        return route.fulfill({
            contentType: route.request().url().endsWith(".js")
                ? "text/javascript"
                : "text/html",
            body: resource
                ? resource.code || resource.source
                : route.request().url().endsWith(".js")
                  ? script
                  : `<style>html,body,#app{width:100%;height:100%;margin:0}${css}</style><div id="app"></div><script type="module" src="/app.js"></script>`,
        });
    });
    await page.goto("http://127.0.0.1:8129/");
    await page.waitForFunction(() => window.state);
});
after(async () => {
    await browser?.close();
});

async function render(metadata) {
    await page.evaluate((metadata) => {
        window.events = [];
        window.state.metadata = metadata;
    }, metadata);
    await page.waitForFunction(() => window.events.length > 0);
    return page.evaluate(() => window.events.at(-1));
}
const text = (value) => ({ type: "text", runs: [{ text: value }] });
const image =
    "data:image/svg+xml," +
    encodeURIComponent(
        '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="600"><rect width="800" height="600" fill="#8091b0"/></svg>',
    );
test("both templates render every layout in light and dark without clipping representative content", async () => {
    for (const template of ["editorial", "signal"])
        for (const appearance of ["light", "dark"]) {
            for (const layout of [
                "cover",
                "cover-image",
                "cover-image-background",
                "image-background",
                "content",
                "image",
                "content-list",
                "lists",
            ]) {
                const list = {
                    type: "text",
                    list: { label: "3.", level: 0 },
                    runs: [{ text: "Keep the original numbering." }],
                };
                const blocks = layout.includes("list")
                    ? [text("Preserve wording and order."), list]
                    : [text("Preserve wording and order.")];
                if (
                    [
                        "image",
                        "cover-image",
                        "cover-image-background",
                        "image-background",
                    ].includes(layout)
                )
                    blocks.push({ type: "image", ref: "picture" });
                const result = await render({
                    template,
                    appearance,
                    title: "Community briefing",
                    account_name: "Example account",
                    assets: { picture: { url: image } },
                    slides: [
                        {
                            id: "sample",
                            title: "A clear next step",
                            layout:
                                layout === "cover-image-background"
                                    ? "cover-image"
                                    : layout,
                            cover_style:
                                layout === "cover-image-background"
                                    ? "background"
                                    : "split",
                            blocks,
                        },
                    ],
                });
                assert.equal(
                    result.overflow,
                    false,
                    `${template}/${appearance}/${layout}`,
                );
                if (process.env.WORD_SLIDES_SCREENSHOT_DIR) {
                    await mkdir(process.env.WORD_SLIDES_SCREENSHOT_DIR, {
                        recursive: true,
                    });
                    await page.screenshot({
                        path:
                            process.env.WORD_SLIDES_SCREENSHOT_DIR +
                            `/${template}-${appearance}-${layout}.png`,
                    });
                }
                assert.equal(
                    await page.locator("h2").textContent(),
                    "A clear next step",
                );
                if (layout.includes("list"))
                    assert.equal(
                        await page.locator(".list-label").innerText(),
                        "3.",
                    );
            }
        }
});
test("overflow is reported instead of reducing font size", async () => {
    const result = await render({
        slides: [
            {
                id: "long",
                layout: "content",
                title: "Long slide",
                blocks: [text("A long paragraph. ".repeat(300))],
            },
        ],
    });
    assert.equal(result.overflow, true);
    assert.equal(
        await page
            .locator(".paragraph p")
            .evaluate((el) => getComputedStyle(el).fontSize),
        "48px",
    );
});
test("source text is rendered as text rather than executable HTML", async () => {
    await render({
        slides: [
            {
                id: "text",
                layout: "content",
                blocks: [text('<img src=x onerror="alert(1)"> Ẹ káàbọ̀')],
            },
        ],
    });
    assert.equal(await page.locator(".paragraph img").count(), 0);
    assert.match(await page.locator(".paragraph").innerText(), /Ẹ káàbọ̀/);
});

test("review checks actual slide fit, preserves overflowing words and only saves after review", async () => {
    const original = "This wording must remain unchanged. ".repeat(100);
    const asset = {
        id: "test-deck",
        kind: "presentation",
        source: "native",
        status: "review",
        metadata: {
            title: "Review example",
            template: "signal",
            appearance: "dark",
            primary: "#123456",
            accent: "#abcdef",
            assets: {},
            slides: [
                {
                    id: "review-slide",
                    title: "Evidence",
                    layout: "content",
                    cover_style: "split",
                    blocks: [text(original)],
                },
            ],
        },
    };
    await page.route(
        "http://127.0.0.1:8129/studio/word-slides/test-deck",
        async (route) => {
            if (route.request().method() === "PUT") {
                const body = route.request().postDataJSON();
                await route.fulfill({
                    json: {
                        ...asset,
                        status: "ready",
                        metadata: { ...asset.metadata, ...body },
                    },
                });
            } else await route.fulfill({ json: asset });
        },
    );
    await page.evaluate((asset) => {
        window.state.asset = asset;
        window.state.editor = true;
    }, asset);
    await page
        .getByRole("button", { name: "Check slide fit and split overflow" })
        .waitFor();
    assert.equal(
        await page
            .getByRole("button", { name: "Save presentation" })
            .isDisabled(),
        true,
    );
    await page
        .getByRole("button", { name: "Check slide fit and split overflow" })
        .click();
    await page.waitForFunction(
        () => !document.querySelector(".word-measure"),
        {},
        { timeout: 15000 },
    );
    assert.equal(
        await page
            .getByRole("button", { name: "Save presentation" })
            .isEnabled(),
        true,
    );
    await page.getByRole("button", { name: "Save presentation" }).click();
    await page.waitForFunction(() => window.saved);
    const result = await page.evaluate(() => window.saved.metadata.slides);
    assert.ok(result.length > 1);
    assert.equal(
        result
            .flatMap((slide) => slide.blocks)
            .flatMap((block) => block.runs || [])
            .map((run) => run.text)
            .join(""),
        original,
    );
});

test("Files exposes Word creation, then saves the reviewed native deck for shared Preview", async () => {
    let asset = null;
    const metadata = {
        title: "Briefing",
        template: "editorial",
        appearance: "light",
        primary: "#123456",
        accent: "#abcdef",
        assets: {},
        pages: 1,
        slides: [
            {
                id: "sample",
                title: "Evidence",
                layout: "content",
                cover_style: "split",
                blocks: [text("Original wording.")],
            },
        ],
    };
    await page.route("http://127.0.0.1:8129/studio/media", (route) =>
        route.fulfill({
            json: {
                assets: asset
                    ? [
                          {
                              ...asset,
                              metadata: {
                                  ...Object.fromEntries(
                                      Object.entries(asset.metadata).filter(
                                          ([key]) =>
                                              !["slides", "assets"].includes(
                                                  key,
                                              ),
                                      ),
                                  ),
                                  native_summary: true,
                              },
                          },
                      ]
                    : [],
                groups: [{ id: "test-group", name: "Briefings", kind: "file" }],
                cloud_ready: true,
                max_upload_bytes: 10485760,
            },
        }),
    );
    await page.route("http://127.0.0.1:8129/studio/media/prepare", (route) =>
        route.fulfill({ json: { background: null } }),
    );
    await page.route(
        "http://127.0.0.1:8129/studio/word-slides/branding",
        (route) =>
            route.fulfill({
                json: { primary: "#123456", accent: "#abcdef", logo_url: null },
            }),
    );
    await page.route("http://127.0.0.1:8129/studio/word-slides", (route) => {
        asset = {
            id: "created-deck",
            kind: "presentation",
            source: "native",
            group_id: "test-group",
            title: "Briefing",
            status: "processing",
            metadata: {},
        };
        return route.fulfill({ status: 202, json: asset });
    });
    await page.route(
        "http://127.0.0.1:8129/studio/word-slides/created-deck",
        (route) => {
            if (route.request().method() === "PUT")
                asset = {
                    ...asset,
                    status: "ready",
                    metadata: {
                        ...metadata,
                        ...route.request().postDataJSON(),
                    },
                };
            else asset = { ...asset, status: "review", metadata };
            return route.fulfill({ json: asset });
        },
    );
    await page.evaluate(() => {
        window.saved = null;
        window.state.workspace = true;
    });
    await page.getByRole("button", { name: "Create", exact: true }).click();
    await page
        .getByRole("button", { name: "Create slides from DOCX", exact: true })
        .click();
    await page.getByLabel("Word document", { exact: true }).setInputFiles({
        name: "briefing.docx",
        mimeType:
            "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
        buffer: Buffer.from("test-upload-surface"),
    });
    await page.getByRole("button", { name: "Convert and review" }).click();
    await page
        .getByRole("button", { name: "Check slide fit and split overflow" })
        .click();
    await page.waitForFunction(() => !document.querySelector(".word-measure"));
    await page.getByRole("button", { name: "Save presentation" }).click();
    await page.getByRole("button", { name: "Review presentation" }).waitFor();
    assert.equal(
        await page.evaluate(() => window.preview?.kind),
        "presentation",
    );
    assert.equal(await page.evaluate(() => window.canSend), true);
    assert.equal(
        await page.locator(".media-pages .native-presentation").count(),
        1,
    );
});

test("the shared output layer renders native slide changes without requesting capture", async () => {
    await page.evaluate(() => {
        window.captureCalls = 0;
        if (navigator.mediaDevices)
            navigator.mediaDevices.getUserMedia = () => {
                window.captureCalls++;
                throw Error("Output cannot capture");
            };
        window.state.background = {
            id: "output-deck",
            kind: "presentation",
            source: "native",
            page: 1,
            metadata: {
                title: "Output",
                slides: [
                    {
                        id: "a",
                        title: "First slide",
                        layout: "content",
                        blocks: [],
                    },
                    {
                        id: "b",
                        title: "Second slide",
                        layout: "content",
                        blocks: [],
                    },
                ],
            },
        };
        window.state.output = true;
    });
    await page.getByRole("heading", { name: "First slide" }).waitFor();
    await page.evaluate(() => (window.state.background.page = 2));
    await page.getByRole("heading", { name: "Second slide" }).waitFor();
    assert.equal(await page.getByRole("button").count(), 0);
    assert.equal(await page.evaluate(() => window.captureCalls), 0);
});

test("Files Create is keyboard accessible and conversion retries reuse the newly saved group", async () => {
    let groups = [],
        groupWrites = 0,
        conversionWrites = 0,
        asset = null;
    const posted = [];
    await page.route("http://127.0.0.1:8129/studio/media", (route) =>
        route.fulfill({
            json: {
                assets: asset ? [asset] : [],
                groups,
                cloud_ready: true,
                max_upload_bytes: 10485760,
            },
        }),
    );
    await page.route("http://127.0.0.1:8129/studio/media/groups", (route) => {
        groupWrites++;
        const group = {
            id: "new-documents",
            kind: "file",
            name: route.request().postDataJSON().name,
        };
        groups.push(group);
        return route.fulfill({ status: 201, json: group });
    });
    await page.route("http://127.0.0.1:8129/studio/word-slides", (route) => {
        posted.push(route.request().postData());
        conversionWrites++;
        if (conversionWrites === 1)
            return route.fulfill({
                status: 503,
                json: { message: "Conversion could not start. Try again." },
            });
        asset = {
            id: "retry-deck",
            kind: "presentation",
            source: "native",
            group_id: "new-documents",
            status: "processing",
            metadata: {},
        };
        return route.fulfill({ status: 202, json: asset });
    });
    await page.route(
        "http://127.0.0.1:8129/studio/word-slides/retry-deck",
        (route) =>
            route.fulfill({
                json: {
                    ...asset,
                    status: "review",
                    metadata: {
                        title: "Retry",
                        template: "editorial",
                        appearance: "light",
                        assets: {},
                        slides: [
                            {
                                id: "retry-slide",
                                title: "Saved content",
                                layout: "content",
                                cover_style: "split",
                                blocks: [text("Keep this text.")],
                            },
                        ],
                    },
                },
            }),
    );
    await page.evaluate(() => {
        window.state.output = false;
        window.state.editor = false;
        window.state.workspaceMemory = {
            groupDraft: true,
            groupName: "",
            savedGroupName: "",
            addingItem: true,
        };
        window.state.workspaceKey = "empty-files";
        window.state.workspace = true;
    });
    const create = page.getByRole("button", { name: "Create", exact: true });
    await create.focus();
    await page.keyboard.press("Enter");
    assert.equal(await create.getAttribute("aria-expanded"), "true");
    await page.keyboard.press("Tab");
    assert.equal(
        await page.evaluate(() => document.activeElement.textContent.trim()),
        "Create slides from DOCX",
    );
    await page.keyboard.press("Escape");
    assert.equal(await create.getAttribute("aria-expanded"), "false");
    assert.equal(
        await create.evaluate((el) => el === document.activeElement),
        true,
    );
    await create.click();
    await page.locator(".library h2").click();
    assert.equal(await create.getAttribute("aria-expanded"), "false");
    await create.click();
    await page
        .getByRole("button", { name: "Upload files", exact: true })
        .click();
    assert.equal(
        await page
            .getByRole("button", { name: "Upload file", exact: true })
            .isVisible(),
        true,
    );
    assert.equal(
        await page.locator(".media-file-input").getAttribute("accept"),
        ".pdf,.pptx,.docx",
    );
    assert.equal(groupWrites, 0);
    await create.click();
    await page
        .getByRole("button", { name: "Create slides from DOCX", exact: true })
        .click();
    assert.equal(
        await page.getByLabel("Word document", { exact: true }).isVisible(),
        true,
    );
    await page.getByRole("button", { name: "Close", exact: true }).click();
    assert.equal(groupWrites, 0);
    await create.click();
    await page
        .getByRole("button", { name: "Create slides from DOCX", exact: true })
        .click();
    await page
        .getByLabel("Group name", { exact: true })
        .fill("My new documents");
    await page.getByLabel("Word document", { exact: true }).setInputFiles({
        name: "wrong.pdf",
        mimeType: "application/pdf",
        buffer: Buffer.from("wrong type"),
    });
    await page.getByRole("button", { name: "Convert and review" }).click();
    assert.equal(groupWrites, 0);
    await page.getByLabel("Word document", { exact: true }).setInputFiles({
        name: "retry.docx",
        mimeType:
            "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
        buffer: Buffer.from("mock conversion"),
    });
    await page.getByLabel("Group name", { exact: true }).fill("   ");
    await page.getByRole("button", { name: "Convert and review" }).click();
    assert.equal(groupWrites, 0);
    assert.equal(conversionWrites, 0);
    await page
        .getByLabel("Group name", { exact: true })
        .fill("My new documents");
    await page.getByRole("button", { name: "Convert and review" }).click();
    await page
        .getByRole("alert")
        .filter({ hasText: "The group was saved." })
        .waitFor();
    assert.equal(groupWrites, 1);
    assert.match(
        await page.getByLabel("Word document", { exact: true }).inputValue(),
        /retry.docx$/,
    );
    await page.getByRole("button", { name: "Convert and review" }).click();
    await page
        .getByRole("button", { name: "Check slide fit and split overflow" })
        .waitFor();
    assert.equal(groupWrites, 1);
    assert.equal(conversionWrites, 2);
    assert.ok(posted.every((body) => body.includes("new-documents")));
});
