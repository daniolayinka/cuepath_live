import { test, before, after } from "node:test";
import assert from "node:assert/strict";
import { build } from "vite";
import vue from "@vitejs/plugin-vue";
import { mkdir, readFile } from "node:fs/promises";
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
                enforce: "pre",
                resolveId(id) {
                    if (id === "livekit-client") return "\0test-livekit";
                    if (id === "@inertiajs/vue3") return "\0test-page-head";
                    if (
                        id === "presentation-test" ||
                        id.endsWith("/presentation-test")
                    )
                        return "\0presentation-test";
                },
                load(id) {
                    if (id === "\0test-page-head")
                        return "export const Head=()=>null;";
                    if (id === "\0test-livekit")
                        return `
                        export const RoomEvent={Disconnected:'disconnected',TrackSubscribed:'track',TrackUnsubscribed:'untrack',AudioPlaybackStatusChanged:'audio'};
                        export const Track={Kind:{Audio:'audio',Video:'video'},Source:{Microphone:'microphone',Camera:'camera'}};
                        export class Room { constructor(){(window.simulatedRooms ||= []).push(this);this.handlers={};this.tracks=[];this.canPlaybackAudio=true;this.localParticipant={publishTrack:async track=>{this.tracks.push(track);window.audioPublications=(window.audioPublications||0)+1;return {track};}};} on(name,fn){this.handlers[name]=fn;return this;} async connect(){} async startAudio(){} async disconnect(){this.tracks.forEach(t=>t.stop());} }
                    `;
                    if (id === "\0presentation-test")
                        return `import {createApp,reactive,h,ref} from 'vue';
                    import Presentation from ${JSON.stringify(new URL("../../resources/js/Components/NativePresentation.vue", import.meta.url).pathname)};
                    import Editor from ${JSON.stringify(new URL("../../resources/js/Components/WordSlidesEditor.vue", import.meta.url).pathname)};
                    import MediaLayer from ${JSON.stringify(new URL("../../resources/js/Components/MediaLayer.vue", import.meta.url).pathname)};
                    import Workspace from ${JSON.stringify(new URL("../../resources/js/Components/MediaWorkspace.vue", import.meta.url).pathname)};
                    import Launcher from ${JSON.stringify(new URL("../../resources/js/Components/ProjectorLauncher.vue", import.meta.url).pathname)};
                    import Projector from ${JSON.stringify(new URL("../../resources/js/Pages/Projector.vue", import.meta.url).pathname)};
                    import AudioPanel from ${JSON.stringify(new URL("../../resources/js/Components/StudioAudioPanel.vue", import.meta.url).pathname)};
                    import GraphicStage from ${JSON.stringify(new URL("../../resources/js/Components/GraphicStage.vue", import.meta.url).pathname)};
                    import {useStudioAudio} from ${JSON.stringify(new URL("../../resources/js/lib/use-studio-audio.js", import.meta.url).pathname)};
                    const AudioHarness={setup(){const live=ref(window.state.audioInitial);const audible=ref('');const open=ref(true);const controller=useStudioAudio(live,v=>live.value=v,audible);window.audioController=controller;window.audioLive=live;window.audioListen=audible;return ()=>h(AudioPanel,{audio:live.value.audio,controller,listen:audible.value,transportAvailable:window.state.audioTransportReady!==false,previewAvailable:true,open:open.value,onOpen:v=>open.value=v,onListen:v=>audible.value=v});}};
                    window.state=reactive({metadata:{slides:[]},page:1});
                    window.events=[];
                    createApp({render:()=>window.state.launcher ? h(Launcher,{token:"dialog-test",user:{workspace_id:1,id:1}}) : window.state.projector ? h(Projector,window.state.projector) : window.state.audioHarness ? h(AudioHarness) : window.state.stage ? h(GraphicStage,window.state.stage) : window.state.output ? h(MediaLayer,{background:window.state.background}) : window.state.workspace ? h(Workspace,{key:window.state.workspaceKey||'workspace',kind:'file',active:true,live:window.state.live,memory:window.state.workspaceMemory||{groupId:'test-group',groupDraft:false,groupName:'Briefings',savedGroupName:'Briefings',addingItem:false},onPreview:preview=>window.preview=preview,onReady:ready=>window.canSend=ready}) : window.state.editor ? h(Editor,{class:'editor-scroll',asset:window.state.asset,groupId:'test-group',onSaved:asset=>window.saved=asset,onPreview:preview=>window.preview=preview}) : h(Presentation,{metadata:window.state.metadata,page:1,onOverflow:event=>window.events.push(event)})}).mount('#app');`;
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
    await page.context().route("http://127.0.0.1:8129/**", (route) => {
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
                  : `<style>html,body,#app{width:100%;height:100%;margin:0}.word-editor.editor-scroll{height:100%;box-sizing:border-box;overflow:auto}${css}</style><div id="app"></div><script type="module" src="/app.js"></script>`,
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
                    logo_url: image,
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
                assert.equal(await page.getByAltText("Account logo").count(), 0);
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
    await page.getByRole("button", { name: "Save presentation" }).waitFor();
    await page.waitForFunction(() => document.querySelector(".word-measure"));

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
                    : [{ id: "prior-file", kind: "pdf", status: "ready", source: "link", group_id: "test-group", title: "Existing PDF", metadata: {pages: 1} }],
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
            else if (asset.status !== "ready")
                asset = { ...asset, status: "review", metadata };
            return route.fulfill({ json: asset });
        },
    );
    await page.evaluate(() => {
        window.saved = null;
        window.state.workspace = true;
    });
    await page.getByRole("button", { name: "Create", exact: true }).click();
    await page.locator(".media-create-menu").getByRole("button", { name: "Convert Word to visualised slides", exact: true }).click();
    await page.getByLabel("Group name", { exact: true }).waitFor();
    assert.equal(await page.getByRole("heading", { name: "Create a group" }).isVisible(), true);
    await page.locator(".library").getByRole("button", { name: /Briefings/ }).click();
    await page.getByRole("button", { name: "Add item", exact: true }).click();
    await page
        .getByRole("button", { name: "Convert Word to visualised slides", exact: true })
        .click();
    await page.getByLabel("Word document", { exact: true }).setInputFiles({
        name: "briefing.docx",
        mimeType:
            "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
        buffer: Buffer.from("test-upload-surface"),
    });
    // A shared-library refresh while the editor is choosing a file must preserve the upload form.
    await page.waitForResponse(response => response.url().endsWith("/studio/media"));
    await page.getByRole("button", { name: "Generate slides" }).click();

    await page.waitForFunction(
        () => !document.querySelector(".word-editor .primary")?.disabled,
    );
    await page.getByRole("button", { name: "Save presentation" }).click();
    await page.getByRole("button", { name: "Edit presentation" }).waitFor();
    assert.equal(
        await page.evaluate(() => window.preview?.kind),
        "presentation",
    );
    assert.equal(await page.evaluate(() => window.canSend), true);
    assert.equal(
        await page.locator(".media-pages .native-presentation").count(),
        1,
    );
    await page
        .getByRole("button", { name: "Edit presentation", exact: true })
        .click();
    await page.getByRole("heading", { name: "Review slides" }).waitFor();
    await page.getByText("Edit slide 1", { exact: true }).click();
    await page
        .getByLabel("Slide title", { exact: true })
        .fill("Revised evidence");
    await page.waitForFunction(
        () => !document.querySelector(".word-editor .primary")?.disabled,
    );
    await page.getByRole("button", { name: "Save presentation" }).click();
    await page
        .getByRole("button", { name: "Edit presentation", exact: true })
        .waitFor();
    assert.equal(
        await page.evaluate(() => window.preview.metadata.slides[0].title),
        "Revised evidence",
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
        "PDF to slides",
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
        .locator(".media-create-menu").getByRole("button", { name: "PDF to slides", exact: true })
        .click();
    assert.equal(
        await page
            .getByRole("button", { name: "Choose PDF", exact: true })
            .isVisible(),
        true,
    );
    assert.equal(
        await page.locator(".media-file-input").getAttribute("accept"),
        ".pdf",
    );
    await page.getByRole("button", { name: "Upload PowerPoint", exact: true }).click();
    await page.getByRole("button", { name: "Choose PowerPoint (.pptx)" }).waitFor();
    assert.equal(await page.locator(".media-file-input").getAttribute("accept"), ".pptx");
    await page.getByRole("button", { name: "Add a public PDF or Google Slides link" }).click();
    await page.getByLabel("Public link", { exact: true }).waitFor();
    assert.equal(await page.getByRole("button", { name: "Upload file", exact: true }).count(), 0);
    await page.getByRole("button", { name: "Word into slides", exact: true }).click();
    await page.getByRole("button", { name: "Choose Word document" }).waitFor();
    assert.equal(await page.locator(".media-file-input").getAttribute("accept"), ".docx");
    assert.equal(await page.getByRole("button", { name: "Choose PDF" }).count(), 0);
    assert.equal(groupWrites, 0);
    await create.click();
    await page
        .locator(".media-create-menu").getByRole("button", { name: "Convert Word to visualised slides", exact: true })
        .click();
    assert.equal(
        await page.getByLabel("Word document", { exact: true }).isVisible(),
        true,
    );
    await page.getByRole("button", { name: "Close", exact: true }).click();
    assert.equal(groupWrites, 0);
    await create.click();
    await page
        .locator(".media-create-menu").getByRole("button", { name: "Convert Word to visualised slides", exact: true })
        .click();
    await page
        .getByLabel("Group name", { exact: true })
        .fill("My new documents");
    await page.getByLabel("Word document", { exact: true }).setInputFiles({
        name: "wrong.pdf",
        mimeType: "application/pdf",
        buffer: Buffer.from("wrong type"),
    });
    await page.getByRole("button", { name: "Generate slides" }).click();
    assert.equal(groupWrites, 0);
    await page.getByLabel("Word document", { exact: true }).setInputFiles({
        name: "retry.docx",
        mimeType:
            "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
        buffer: Buffer.from("mock conversion"),
    });
    await page.getByLabel("Group name", { exact: true }).fill("");
    await page.getByRole("button", { name: "Generate slides" }).click();
    await page
        .getByRole("alert")
        .filter({ hasText: "The group was saved." })
        .waitFor();
    assert.equal(groupWrites, 1);
    assert.match(
        await page.getByLabel("Word document", { exact: true }).inputValue(),
        /retry.docx$/,
    );
    await page.getByRole("button", { name: "Generate slides" }).click();
    await page.getByRole("button", { name: "Save presentation" }).waitFor();
    assert.equal(groupWrites, 1);
    assert.equal(conversionWrites, 2);
    assert.equal(groups[0].name, "retry");
    assert.ok(posted.every((body) => body.includes("new-documents")));
});

test("a failed conversion shows a compact readable reason and next step", async () => {
    const asset = {
        id: "failed-deck",
        status: "failed",
        metadata: { error: "Unresolved list numbering; Headers or footers." },
    };
    await page.route(
        "http://127.0.0.1:8129/studio/word-slides/failed-deck",
        (route) => route.fulfill({ json: asset }),
    );
    await page.evaluate((asset) => {
        window.state.output = false;
        window.state.workspace = false;
        window.state.asset = asset;
        window.state.editor = true;
    }, asset);
    const heading = page.getByRole("heading", {
        name: "Conversion could not finish",
    });
    await heading.waitFor();
    const alert = page.getByRole("alert");
    const headerBox = await heading.boundingBox(),
        alertBox = await alert.boundingBox();
    assert.ok(
        alertBox.y - (headerBox.y + headerBox.height) < 100,
        "failure reason should follow the heading without stretched empty rows",
    );
    assert.match(await alert.innerText(), /Unresolved list numbering/);
    assert.equal(
        await page.getByText(/No slides were saved/).isVisible(),
        true,
    );
});

test("the supplied document arranges automatically with optional editing and exact wording", async (t) => {
    if (!process.env.WORD_SLIDES_REVIEW_DECK)
        return t.skip(
            "Set WORD_SLIDES_REVIEW_DECK for local source acceptance.",
        );
    const metadata = JSON.parse(
        await readFile(process.env.WORD_SLIDES_REVIEW_DECK, "utf8"),
    );
    metadata.assets = {};
    metadata.template = "signal";
    metadata.appearance = "dark";
    const asset = { id: "local-review", status: "review", metadata };
    await page.route(
        "http://127.0.0.1:8129/studio/word-slides/local-review",
        (route) => route.fulfill({ json: asset }),
    );
    await page.evaluate(() => {
        window.state.workspace = false;
        window.state.editor = false;
        window.state.output = false;
    });
    await page.evaluate((asset) => {
        window.state.asset = asset;
        window.state.editor = true;
    }, asset);
    const save = page.getByRole("button", { name: "Save presentation" });
    await save.waitFor();
    await page.waitForFunction(
        () =>
            !document.querySelector(".word-editor .primary")?.disabled ||
            document.querySelector('.word-editor [role="alert"]'),
        {},
        { timeout: 30000 },
    );
    assert.equal(
        await save.isEnabled(),
        true,
        await page.locator(".word-editor").innerText(),
    );
    const slides = await page.evaluate(() => window.preview.metadata.slides);
    const words = (slides) =>
        slides
            .flatMap((slide) => [
                slide.title,
                ...slide.blocks
                    .filter((b) => b.type === "text")
                    .map((b) => b.runs.map((r) => r.text).join("")),
            ])
            .join("")
            .replace(/\s+/gu, "");
    assert.equal(words(slides), words(metadata.slides));
    assert.ok(!slides.some((slide) => slide.title === "at"));
    assert.equal(
        await page.getByLabel("Slide title", { exact: true }).isVisible(),
        false,
    );
    await page.getByText("Edit slide 1", { exact: true }).click();
    assert.equal(
        await page.getByLabel("Slide title", { exact: true }).isVisible(),
        true,
    );
    await page.getByRole("button", { name: "Next", exact: true }).click();
    assert.equal(
        await page
            .getByText(`Slide 2 of ${slides.length}`, { exact: true })
            .isVisible(),
        true,
    );
    console.log(
        `Supplied DOCX: ${metadata.slides.length} source slides, ${slides.length} fitted slides; wording preserved.`,
    );
    if (process.env.WORD_SLIDES_SCREENSHOT_DIR) {
        const manifest = JSON.parse(
            await readFile(
                new URL("../../public/build/manifest.json", import.meta.url),
                "utf8",
            ),
        );
        for (const file of manifest["resources/js/app.js"].css || []) {
            await page.addStyleTag({
                content: await readFile(
                    new URL("../../public/build/" + file, import.meta.url),
                    "utf8",
                ),
            });
        }
        await page.addStyleTag({
            content: await readFile(
                new URL(
                    "../../resources/css/studio-theme.css",
                    import.meta.url,
                ),
                "utf8",
            ),
        });
        await page.locator("#app").evaluate((el) => {
            el.classList.add("studio-app", "dark-mode");
            el.style.display = "block";
        });
        await page.getByText("Edit slide 2", { exact: true }).click();
        await page.addStyleTag({
            content:
                ".word-editor{width:440px;max-width:100%;box-sizing:border-box}",
        });
        await page.locator(".word-editor").evaluate((el) => {
            el.scrollTop = 0;
        });
        await page.screenshot({
            path:
                process.env.WORD_SLIDES_SCREENSHOT_DIR +
                "/simplified-review.png",
        });
    }
});

test("group deletion confirms the item count and refreshes partial failures without moving items to Ungrouped", async () => {
    let groups = [
        { id: "delete-group", kind: "file", name: "Temporary files" },
    ];
    let assets = ["one", "two"].map((id) => ({
        id,
        group_id: "delete-group",
        title: id,
        kind: "presentation",
        source: "native",
        status: "failed",
        metadata: { pages: 0 },
    }));
    const requests = [];
    await page.route("http://127.0.0.1:8129/studio/media", (route) =>
        route.fulfill({
            json: {
                assets,
                groups,
                cloud_ready: true,
                max_upload_bytes: 10485760,
            },
        }),
    );
    await page.route(
        "http://127.0.0.1:8129/studio/media/groups/delete-group",
        (route) => {
            requests.push(route.request().postDataJSON());
            if (requests.length === 1) {
                assets = [{ ...assets[1], status: "deleting" }];
                return route.fulfill({
                    status: 503,
                    json: {
                        message:
                            "Deletion did not finish. The group and remaining items were kept.",
                    },
                });
            }
            groups = [];
            assets = [];
            return route.fulfill({ json: { ok: true, deleted_items: 1 } });
        },
    );
    await page.evaluate(() => {
        window.state.editor = false;
        window.state.workspace = false;
        window.state.output = false;
    });
    await page.evaluate(() => {
        window.state.workspaceKey = "delete-group";
        window.state.workspaceMemory = {
            groupId: "delete-group",
            groupDraft: false,
            groupName: "Temporary files",
            savedGroupName: "Temporary files",
            addingItem: false,
        };
        window.state.workspace = true;
    });
    await page.getByRole("button", { name: "Edit group", exact: true }).click();
    page.once("dialog", async (dialog) => {
        assert.match(dialog.message(), /all 2 items/);
        await dialog.accept();
    });
    await page
        .getByRole("button", { name: "Delete group", exact: true })
        .click();
    await page
        .getByRole("alert")
        .filter({ hasText: "Deletion did not finish" })
        .waitFor();
    assert.equal(
        await page.getByRole("button", { name: /Ungrouped files/ }).count(),
        0,
    );
    assert.equal(
        await page.getByRole("button", { name: "one", exact: true }).count(),
        0,
    );
    assert.equal(
        await page.getByRole("button", { name: "two", exact: true }).count(),
        1,
    );
    page.once("dialog", async (dialog) => {
        assert.match(dialog.message(), /all 1 items/);
        await dialog.accept();
    });
    await page
        .getByRole("button", { name: "Delete group", exact: true })
        .click();
    await page
        .getByRole("heading", { name: "Create a group", exact: true })
        .waitFor();
    assert.equal(
        await page.getByRole("button", { name: /Ungrouped files/ }).count(),
        0,
    );
    assert.deepEqual(requests, [
        { delete_items: true, expected_count: 2 },
        { delete_items: true, expected_count: 1 },
    ]);
});

test("slide colours update independently of Studio's light and dark interface themes", async () => {
    await page.addStyleTag({
        content: await readFile(
            new URL("../../resources/css/studio-theme.css", import.meta.url),
            "utf8",
        ),
    });
    await page.evaluate(() => {
        window.state.editor = false;
        window.state.workspace = false;
        window.state.output = false;
        document.querySelector("#app").classList.add("studio-app");
        document.querySelector("#app").style.display = "block";
    });
    for (const darkUi of [true, false]) {
        await page
            .locator("#app")
            .evaluate(
                (el, dark) => el.classList.toggle("dark-mode", dark),
                darkUi,
            );
        for (const appearance of ["light", "dark"]) {
            let previous = null;
            for (const primary of ["#656a19", "#0f2b6a"]) {
                await render({
                    primary,
                    accent: "#9bb202",
                    appearance,
                    slides: [
                        {
                            id: "colours",
                            title: "A readable heading",
                            layout: "content",
                            blocks: [text("Body text stays readable.")],
                        },
                    ],
                });
                const colours = await page
                    .locator(".native-presentation")
                    .evaluate((el) => ({
                        heading: getComputedStyle(el.querySelector("h2")).color,
                        body: getComputedStyle(el.querySelector("p")).color,
                        paper: getComputedStyle(el).backgroundColor,
                    }));
                assert.equal(
                    colours.heading,
                    colours.body,
                    `Slide ${appearance} should use its own text colours under ${darkUi ? "dark" : "light"} Studio`,
                );
                if (previous) assert.notDeepEqual(colours, previous);
                previous = colours;
            }
        }
    }
});

test("editing saved presentation colours updates its Preview draft without saving or publishing", async () => {
    const asset = {
        id: "colour-editor",
        status: "ready",
        metadata: {
            title: "Colour review",
            template: "signal",
            appearance: "light",
            primary: "#656a19",
            accent: "#0f2b6a",
            assets: {},
            slides: [
                {
                    id: "colour-slide",
                    title: "Readable title",
                    layout: "content",
                    blocks: [text("Preserved words.")],
                },
            ],
        },
    };
    let writes = 0;
    await page.route(
        "http://127.0.0.1:8129/studio/word-slides/colour-editor",
        (route) => {
            if (route.request().method() !== "GET") writes++;
            return route.fulfill({ json: asset });
        },
    );
    await page.evaluate((asset) => {
        window.state.asset = asset;
        window.state.editor = true;
    }, asset);
    await page.getByText("Design", { exact: true }).click();
    await page.waitForFunction(
        () => !document.querySelector(".word-editor .primary")?.disabled,
    );
    await page.getByLabel("Primary", { exact: true }).fill("#7d1717");
    await page.getByLabel("Accent", { exact: true }).fill("#007744");
    await page.getByLabel("Appearance").selectOption("dark");
    await page.waitForFunction(
        () =>
            window.preview?.metadata.primary === "#7d1717" &&
            window.preview?.metadata.accent === "#007744" &&
            window.preview?.metadata.appearance === "dark" &&
            !document.querySelector(".word-editor .primary")?.disabled,
    );
    assert.equal(writes, 0);
    assert.equal(asset.metadata.primary, "#656a19");
    assert.equal(
        await page.evaluate(
            () => window.preview.metadata.slides[0].blocks[0].runs[0].text,
        ),
        "Preserved words.",
    );
});

test("document thumbnails distinguish Preview selection from the slide on Live", async () => {
    const metadata = {
        pages: 3,
        title: "Slides",
        assets: {},
        slides: [1, 2, 3].map((n) => ({
            id: "page-" + n,
            title: "Slide " + n,
            layout: "content",
            blocks: [text("Slide content.")],
        })),
    };
    const asset = {
        id: "highlight-deck",
        group_id: "highlight-group",
        title: "Slides",
        kind: "presentation",
        source: "native",
        status: "ready",
        metadata,
    };
    const live = {
        background: {
            id: asset.id,
            kind: "presentation",
            source: "native",
            page: 2,
            metadata,
        },
    };
    await page.route("http://127.0.0.1:8129/studio/media", (route) =>
        route.fulfill({
            json: {
                assets: [asset],
                groups: [
                    { id: "highlight-group", name: "Slides", kind: "file" },
                ],
                cloud_ready: true,
                max_upload_bytes: 10485760,
            },
        }),
    );
    await page.route("http://127.0.0.1:8129/studio/media/prepare", (route) =>
        route.fulfill({ json: {} }),
    );
    await page.evaluate(() => {
        window.state.workspace = false;
        window.state.editor = false;
        window.state.output = false;
    });
    await page.evaluate((live) => {
        window.state.live = live;
        window.state.workspaceKey = "highlights";
        window.state.workspaceMemory = {
            groupId: "highlight-group",
            groupName: "Slides",
            savedGroupName: "Slides",
            selectedId: "highlight-deck",
        };
        window.state.workspace = true;
    }, live);
    const first = page.getByRole("button", {
        name: "Preview page 1",
        exact: true,
    });
    const second = page.getByRole("button", {
        name: "Preview page 2",
        exact: true,
    });
    const third = page.getByRole("button", {
        name: "Preview page 3",
        exact: true,
    });
    await first.waitFor();
    await expectPreview(first);
    assert.equal(await second.locator(".media-page-live").innerText(), "Live");
    await third.click();
    await expectPreview(third);
    assert.equal(await first.getAttribute("aria-current"), null);
    assert.equal(await second.locator(".media-page-live").innerText(), "Live");
    assert.equal(
        await page.evaluate(() => window.state.live.background.page),
        2,
    );
    const presenter = page.getByRole("group", {name:"Presenter control"});
    await page.keyboard.press("PageUp");
    await expectPreview(third);
    await presenter.getByRole("button", {name:"Preview", exact:true}).click();
    await page.keyboard.press("PageUp");
    await expectPreview(second);
    await page.getByRole("spinbutton", {name:"Go to page"}).focus();
    await page.keyboard.press("ArrowRight");
    await expectPreview(second);
    const commands = [];
    await page.route("**/studio/media/live", route => {
        commands.push(route.request().postDataJSON());
        return route.fulfill({json: live});
    });
    await presenter.getByRole("button", {name:"Live", exact:true}).click();
    await Promise.all([page.waitForResponse(response => response.url().endsWith("/studio/media/live")), page.keyboard.press("PageDown")]);
    assert.deepEqual(commands.map(command => command.page), [3]);
    await expectPreview(second);
    await page.unroute("**/studio/media/live");
    const box = await third.locator(".native-presentation").boundingBox();
    assert.ok(
        Math.abs(box.width / box.height - 16 / 9) < 0.05,
        "Native thumbnails keep the slide aspect ratio",
    );
});
async function expectPreview(button) {
    assert.equal(await button.getAttribute("aria-current"), "page");
    assert.equal(
        await button.locator(".media-page-state").innerText(),
        "Preview",
    );
}

test("Main monitoring and publication are independent and stopping send preserves recognition tracks", async () => {
    let starts = 0,
        stops = 0;
    let live = {
        revision: 1,
        audio: {
            main_sent: false,
            main_active: false,
            main_gain: 1,
            main_muted: false,
            programme_gain: 1,
            programme_muted: false,
        },
    };
    const generation = "00000000-0000-4000-a000-000000000001";
    await page.route("http://127.0.0.1:8129/studio/audio", (route) => {
        live = {
            ...live,
            revision: live.revision + 1,
            audio: { ...live.audio, ...route.request().postDataJSON() },
        };
        return route.fulfill({ json: live });
    });
    await page.route("http://127.0.0.1:8129/studio/audio/main", (route) => {
        if (route.request().method() === "POST") {
            starts++;
            live = {
                ...live,
                revision: live.revision + 1,
                audio: {
                    ...live.audio,
                    main_generation: generation,
                    main_expires_at: Date.now() + 60000,
                },
            };
            return route.fulfill({
                json: {
                    generation,
                    live,
                    credentials: {
                        url: "ws://simulated-transport",
                        token: "simulated",
                    },
                },
            });
        }
        stops++;
        live = {
            ...live,
            revision: live.revision + 1,
            audio: { ...live.audio, main_active: false },
        };
        return route.fulfill({ json: live });
    });
    await page.route(
        "http://127.0.0.1:8129/studio/audio/main/confirm",
        (route) => {
            live = {
                ...live,
                revision: live.revision + 1,
                audio: { ...live.audio, main_active: true },
            };
            return route.fulfill({ json: live });
        },
    );
    await page.evaluate((live) => {
        window.state.editor = false;
        window.state.workspace = false;
        window.state.output = false;
        const context = new AudioContext();
        const destination = context.createMediaStreamDestination();
        const oscillator = context.createOscillator();
        const silent = context.createGain();
        silent.gain.value = 0;
        oscillator.connect(silent);
        silent.connect(destination);
        oscillator.start();
        window.simulatedCaptureContext = context;
        Object.defineProperty(navigator.mediaDevices, "enumerateDevices", {
            configurable: true,
            value: async () => [
                {
                    kind: "audioinput",
                    deviceId: "card",
                    label: "Test sound card",
                },
            ],
        });
        Object.defineProperty(navigator.mediaDevices, "getUserMedia", {
            configurable: true,
            value: async (constraints) => {
                window.captureConstraints = constraints;
                return destination.stream.clone();
            },
        });
        window.audioPublications = 0;
        window.state.audioInitial = live;
        window.state.audioHarness = true;
    }, live);
    await page
        .getByLabel("Direct Audio input", { exact: true })
        .selectOption("card");
    await page
        .getByRole("button", { name: "Connect Direct Audio", exact: true })
        .click();
    await page.waitForFunction(
        () => window.audioController.state.mainStatus === "ready",
    );
    assert.equal(starts, 0);
    assert.equal(await page.evaluate(() => window.audioPublications), 0);
    await page
        .getByRole("button", { name: "Close audio setup", exact: true })
        .click();
    await page.getByRole("button", { name: "Direct Audio", exact: true }).click();
    await page.waitForFunction(
        () => window.audioController.state.listeningTo === "main",
    );
    await page.evaluate(
        () =>
            (window.borrowedRecognition = window.audioController.borrowMain()),
    );
    await page
        .getByRole("button", { name: "Stream Audio", exact: true, pressed: false })
        .click();
    await page.waitForFunction(
        () =>
            window.audioLive.value.audio.main_active ||
            window.audioController.error.value,
    );
    assert.equal(
        await page.evaluate(() => window.audioLive.value.audio.main_active),
        true,
        await page.evaluate(() => window.audioController.error.value),
    );
    assert.equal(starts, 1);
    assert.equal(await page.evaluate(() => window.audioPublications), 1);
    await page
        .getByRole("button", { name: "Stream Audio", exact: true, pressed: true })
        .click();
    await page.waitForFunction(() => !window.audioLive.value.audio.main_active);
    assert.equal(stops, 1);
    assert.equal(
        await page.evaluate(
            () =>
                window.borrowedRecognition.stream.getAudioTracks()[0]
                    .readyState,
        ),
        "live",
    );
    assert.equal(
        await page.evaluate(() => window.audioController.state.mainStatus),
        "ready",
    );
    assert.equal(
        await page.evaluate(() => window.audioController.state.listeningTo),
        "main",
    );
    await page.getByRole("button", { name: "Off", exact: true }).click();
    await page.waitForFunction(
        () => window.audioController.state.listeningTo === "off",
    );
    assert.equal(
        await page.evaluate(() => window.audioController.state.mainStatus),
        "ready",
    );
    await page.evaluate(async () => {
        window.borrowedRecognition.release();
        await window.audioController.disconnect();
        window.audioLive.value = {
            ...window.audioLive.value,
            audio: { ...window.audioLive.value.audio, main_sent: true, programme_muted: false },
        };
    });
    await page.waitForTimeout(50);
    await page.evaluate(() => window.audioController.connect("card"));
    // Reconnecting the selected device restores an existing programme send.
    await page.waitForFunction(
        () => window.audioController.state.mainPublishing,
    );
    assert.equal(starts, 2);
    await page.evaluate(() => {
        window.state.audioHarness = false;
        window.simulatedCaptureContext.close();
    });
});

test("silent output keeps video muted and never requests Main audio delivery", async () => {
    let receivers = 0;
    await page.route(
        "http://127.0.0.1:8129/output/silent-test/state*",
        (route) => route.fulfill({ json: { unchanged: true, revision: 1 } }),
    );
    await page.route(
        "http://127.0.0.1:8129/output/silent-test/audio",
        (route) => {
            receivers++;
            return route.fulfill({ status: 410, json: {} });
        },
    );
    await page.evaluate(() => {
        window.state.audioHarness = false;
        window.state.workspace = false;
        window.state.editor = false;
        window.state.output = false;
        window.state.projector = {
            token: "silent-test",
            settings: {},
            initial: {
                revision: 1,
                audio: { main_active: true, main_sent: true },
                background: {
                    id: "clip",
                    playback_id: "clip-1",
                    kind: "video",
                    source: "url",
                    url: "http://127.0.0.1:8129/simulated.webm",
                    playing: true,
                    muted: false,
                    volume: 1,
                },
            },
        };
    });
    await page.locator(".graphic-stage video").waitFor({ state: "attached" });
    assert.equal(
        await page.locator(".graphic-stage video").evaluate((el) => el.muted),
        true,
    );
    assert.equal(await page.locator(".main-audio-receiver").count(), 0);
    assert.equal(receivers, 0);
    await page.evaluate(() => (window.state.projector = null));
});

test("projector fullscreen confirmation focuses the action and supports Escape, Enter and click", async () => {
    await page.evaluate(() => window.state.launcher = true);
    const outputs = page.getByRole("button", { name: /Outputs/ });
    await outputs.click();
    await page.locator("summary").filter({ hasText: /^Projector ·/ }).click();
    const [projector] = await Promise.all([
        page.waitForEvent("popup"),
        page.getByRole("button", { name: "Open projector" }).click(),
    ]);
    try {
        await projector.waitForFunction(() => window.state);
        await projector.evaluate(() => {
            window.state.projector = { token: "dialog-test", settings: {}, initial: { revision: 1 } };
        });
        const dialog = page.getByRole("dialog");
        for (const action of ["Escape", "Enter", "click"]) {
            if (!await page.locator(".studio-popover:popover-open").count()) await outputs.click();
            await page.getByRole("button", { name: "Enter fullscreen", exact: true }).click();
            await dialog.waitFor();
            assert.equal(await projector.getByRole("dialog").count(), 0);
            const button = dialog.getByRole("button", { name: "Enter fullscreen" });
            assert.ok(await button.evaluate(el => el === document.activeElement));
            if (action === "click") await button.click();
            else await page.keyboard.press(action);
            if (action !== "Escape") {
                // Chrome can require user activation in the projector itself.
                await page.waitForFunction(() => !document.querySelector(".fullscreen-dialog[open]") ||
                    document.querySelector(".fullscreen-dialog [role=alert]"));
                if (await dialog.getByRole("alert").count()) {
                    assert.match(await dialog.innerText(), /browser requires confirmation/);
                    await dialog.getByRole("button", { name: "Focus projector" }).click();
                    assert.ok(await projector.locator(".projector-controls button").evaluate(el => el === document.activeElement));
                } else {
                    assert.ok(await projector.evaluate(() => !!document.fullscreenElement));
                    await projector.evaluate(() => document.exitFullscreen());
                    await projector.locator(".projector-controls").waitFor();
                }
            } else await dialog.waitFor({ state: "hidden" });
        }
    } finally {
        await projector.close();
        await page.evaluate(() => window.state.launcher = false);
    }
});

test("YouTube projector starts muted and stays silent through readiness and playback callbacks", async () => {
    await page.route("https://www.youtube-nocookie.com/embed/**", (route) =>
        route.fulfill({
            contentType: "text/html",
            body: "<html><body>Simulated YouTube iframe</body></html>",
        }),
    );
    await page.route(
        "http://127.0.0.1:8129/output/youtube-silent/state*",
        (route) => route.fulfill({ json: { unchanged: true, revision: 1 } }),
    );
    await page.evaluate(() => {
        window.state.projector = null;
        window.state.stage = null;
        window.youtubeMuted = false;
        window.youtubeVolume = 100;
        window.youtubeUnmutes = 0;
        window.YT = {
            Player: function (frame, options) {
                const player = {
                    mute() {
                        window.youtubeMuted = true;
                    },
                    unMute() {
                        window.youtubeMuted = false;
                        window.youtubeUnmutes++;
                    },
                    setVolume(value) {
                        window.youtubeVolume = value;
                    },
                    getCurrentTime() {
                        return 0;
                    },
                    getDuration() {
                        throw Error("Metadata not ready");
                    },
                    playVideo() {},
                    pauseVideo() {},
                    destroy() {},
                };
                window.youtubePlayer = player;
                window.youtubeEvents = options.events;
                queueMicrotask(() =>
                    options.events.onReady({ target: player }),
                );
                return player;
            },
        };
        window.state.projector = {
            token: "youtube-silent",
            settings: {},
            initial: {
                revision: 1,
                background: {
                    id: "youtube",
                    playback_id: "youtube-1",
                    kind: "video",
                    source: "youtube",
                    metadata: { video_id: "simulated" },
                    playing: true,
                    muted: false,
                    volume: 1,
                },
            },
        };
    });
    await page.waitForFunction(() => window.youtubeEvents);
    const src = await page
        .locator(".projector-page iframe")
        .getAttribute("src");
    assert.equal(new URL(src).searchParams.get("mute"), "1");
    assert.deepEqual(
        await page.evaluate(() => ({
            muted: window.youtubeMuted,
            volume: window.youtubeVolume,
            unmutes: window.youtubeUnmutes,
        })),
        { muted: true, volume: 0, unmutes: 0 },
    );
    await page.evaluate(() => {
        window.youtubeMuted = false;
        window.youtubeVolume = 100;
        window.youtubeEvents.onStateChange({
            target: window.youtubePlayer,
            data: 1,
        });
    });
    assert.deepEqual(
        await page.evaluate(() => ({
            muted: window.youtubeMuted,
            volume: window.youtubeVolume,
            unmutes: window.youtubeUnmutes,
        })),
        { muted: true, volume: 0, unmutes: 0 },
    );
    await page.evaluate(() => {
        window.state.projector = null;
    });
    await page.waitForTimeout(20);
    await page.evaluate(() => {
        window.state.stage = {
            quiet: false,
            background: {
                id: "youtube-obs",
                playback_id: "youtube-obs-1",
                kind: "video",
                source: "youtube",
                metadata: { video_id: "simulated" },
                playing: true,
                muted: false,
                volume: 0.6,
            },
        };
    });
    await page.waitForFunction(() => window.youtubeUnmutes > 0);
    assert.deepEqual(
        await page.evaluate(() => ({
            muted: window.youtubeMuted,
            volume: window.youtubeVolume,
        })),
        { muted: false, volume: 60 },
    );
    await page.evaluate(() => {
        window.state.stage = null;
    });
    await page.waitForTimeout(20);
    await page.evaluate(() => {
        delete window.YT;
    });
    await page.unroute("https://www.youtube-nocookie.com/embed/**");
});

test("live feed audio follows output mute while Studio monitoring stays independent", async () => {
    await page.route(
        "http://127.0.0.1:8129/output/feed-test/picture",
        (route) =>
            route.fulfill({
                json: {
                    url: "ws://simulated",
                    token: "simulated",
                    identity: "feed-owner",
                },
            }),
    );
    await page.evaluate(() => {
        window.state.audioHarness = false;
        window.state.projector = null;
        window.state.output = false;
        window.state.editor = false;
        window.state.workspace = false;
        window.simulatedRooms = [];
        window.state.stage = {
            output: true,
            quiet: true,
            outputToken: "feed-test",
            audio: { main_active: false },
            background: {
                id: "feed",
                playback_id: "feed-1",
                kind: "live_input",
                status: "live",
                muted: false,
                volume: 1,
            },
        };
    });
    await page.waitForFunction(
        () =>
            window.simulatedRooms.length > 0 &&
            window.simulatedRooms.at(-1).handlers.track,
    );
    await page.evaluate(() => {
        const context = new AudioContext();
        const destination = context.createMediaStreamDestination();
        window.feedContext = context;
        const canvas = document.createElement("canvas");
        canvas.width = 160;
        canvas.height = 90;
        canvas.getContext("2d").fillRect(0, 0, 160, 90);
        const video = canvas.captureStream(1);
        window.feedVideo = video;
        const room = window.simulatedRooms.at(-1);
        const participant = { identity: "feed-owner" };
        const [audioTrack] = destination.stream.getAudioTracks();
        const [videoTrack] = video.getVideoTracks();
        room.handlers.track({
            kind: "audio",
            mediaStreamTrack: audioTrack,
            attach(element) { element.srcObject = new MediaStream([audioTrack]); },
            detach(element) { element.srcObject = null; },
            setVolume(volume) { window.feedVolume = volume; },
        }, null, participant);
        room.handlers.track({
            kind: "video",
            mediaStreamTrack: videoTrack,
            attach(element) {
                const stream = element.srcObject || new MediaStream();
                stream.getVideoTracks().forEach(old => stream.removeTrack(old));
                stream.addTrack(videoTrack);
                element.srcObject = stream;
                return element;
            },
            detach(element) {
                const stream = element.srcObject;
                if (stream) {
                    stream.removeTrack(videoTrack);
                    element.srcObject = stream.getTracks().length ? stream : null;
                }
                return element;
            },
        }, null, participant);
    });
    const player = page.locator(".live-picture-receiver video");
    assert.equal(await player.evaluate(el => el.srcObject.getVideoTracks()[0] === window.feedVideo.getVideoTracks()[0]), true);
    assert.equal(await player.evaluate(el => el.srcObject.getAudioTracks().length), 0);
    assert.equal(await player.evaluate(el => el.muted), true);
    const audio = page.locator(".live-picture-receiver audio");
    assert.equal(await audio.evaluate(el => el.srcObject.getAudioTracks().length), 1);
    assert.equal(await page.evaluate(() => window.feedVolume), 0);
    await page.evaluate(() => (window.state.stage.quiet = false));
    await page.waitForFunction(() => window.feedVolume === 1);
    await page.evaluate(() => (window.state.stage.background.muted = true));
    await page.waitForFunction(() => window.feedVolume === 0);
    await page.evaluate(() => {
        window.state.stage.output = false;
        window.state.stage.localMonitor = true;
    });
    await page.waitForFunction(() => document.querySelector(".live-picture-receiver audio")?.muted === false);
    await page.evaluate(() => (window.state.stage.background.source_audio_muted = true));
    await page.waitForFunction(() => document.querySelector(".live-picture-receiver audio")?.muted === true);
    await page.evaluate(() => {
        window.state.stage = null;
        window.feedVideo.getTracks().forEach((t) => t.stop());
        window.feedContext.close();
    });
});

test("central logo follows a visible ticker and lower thirds keep their authored logo", async () => {
    await page.evaluate(() => {
        window.state.projector = null;
        window.state.stage = {
            snapshot: {kind:"lower_third", template:"logo", logo_url:"/tag.png", name:"Speaker"},
            logoOverlay: { enabled:true, url:"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='100' height='50'/%3E", corner:"bottom-left", avoid_ticker:true },
            ticker: {config:{position:"bottom", speed:50, loop:true}, messages:[{body:"Notice"}]}
        };
    });
    const overlay = page.locator(".studio-overlay-logo");
    await page.locator(".graphic-stage").evaluate(el => Object.assign(el.style, {width:"960px", height:"540px"}));
    await overlay.waitFor();
    assert.equal(await overlay.evaluate(el => el.style.top), "60px");
    assert.equal(await page.locator(".tag-logo img").count(), 1);
    await page.evaluate(()=>window.state.stage.ticker = null);
    assert.equal(await overlay.evaluate(el => el.style.bottom), "60px");
    await page.evaluate(()=>window.state.stage.logoOverlay.enabled = false);
    assert.equal(await overlay.count(), 0);
    assert.equal(await page.locator(".tag-logo img").count(), 1);
    await page.evaluate(()=>{window.state.stage.snapshot.kind = "song";});
    await page.locator(".graphic.kind-lower_third").waitFor({state:"detached"});
    assert.equal(await page.locator(".graphic.kind-song img").count(),0);
    await page.evaluate(()=>window.state.stage = null);
});
