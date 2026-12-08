<script setup>
import { computed } from "vue";
import {
    LockKeyhole,
    Plus,
    Search,
    Send,
    Upload,
    Play,
    Mic,
    FileText,
    Music2,
    Image,
    Video,
} from "lucide-vue-next";
import GraphicStage from "./GraphicStage.vue";
import DisplayControls from "./DisplayControls.vue";
const props = defineProps({ kind: String, live: Object });
const sections = {
    lower_third: {
        title: "Lower thirds",
        group: "Speaker introductions",
        heading: "Names",
        rows: ["Speaker name", "Another speaker"],
        subtitle: "Names, titles & introductions",
    },
    excerpt: {
        title: "Excerpts",
        group: "Event excerpts",
        heading: "Excerpts",
        rows: ["Your quote or key moment", "Another excerpt"],
        subtitle: "Scripture, quotes & key moments",
    },
    ticker: {
        title: "Ticker",
        group: "Event announcements",
        heading: "Messages",
        rows: ["Welcome to our event", "The next session starts shortly"],
        subtitle: "Scrolling announcements",
    },
    transcribe: {
        title: "Transcribe",
        group: "Event transcript",
        heading: "Live transcription",
        rows: ["Captured paragraphs appear here"],
        subtitle: "Capture, review & present speech",
    },
    video: {
        title: "Video & images",
        group: "Event media",
        heading: "Videos & images",
        rows: ["Opening video.mp4", "Welcome image.png"],
        subtitle: "Account-controlled media playback",
    },
    file: {
        title: "Files",
        group: "Event documents",
        heading: "Documents",
        rows: ["Presentation.pptx", "Speaker notes.docx", "Handout.pdf"],
        subtitle: "PDF, PowerPoint & landscape Word pages",
    },
    bible: {
        title: "Bible",
        group: "Browse Scripture",
        heading: "Verses",
        rows: ["Select a translation, book and chapter"],
        subtitle: "Read-only Scripture presentation",
    },
};
const section = computed(() => sections[props.kind] || sections.excerpt);
const media = computed(() => ["video", "file"].includes(props.kind));
const settings = computed(() => ({
    font_size: 64,
    bold: true,
    italic: false,
    text_align: props.kind === "lower_third" ? "left" : "center",
    layout: props.kind === "lower_third" ? "lower" : "full",
    template: "plain",
    background: "#0f2b6a",
    foreground: "#FFFFFF",
    accent: "#9db202",
    transparent: false,
    name: "Speaker name",
    subtitle: "Title or organisation",
    body:
        props.kind === "bible"
            ? "Your selected Scripture appears here"
            : props.kind === "ticker"
              ? "Your scrolling announcement appears here"
              : props.kind === "transcribe"
                ? "Captured paragraphs appear here"
                : media.value
                  ? "Preview your next file here"
                  : "Your quote or key moment appears here",
    reference: "",
    logo_url: null,
}));
const snapshot = computed(() => ({
    kind: props.kind === "lower_third" ? "lower_third" : "excerpt",
    ...settings.value,
    layout: props.kind === "ticker" ? "quarter" : settings.value.layout,
}));
</script>
<template>
    <section
        class="workspace feature-preview"
        :aria-label="`${section.title} · inactive feature preview`"
    >
        <aside class="library panel">
            <header class="preview-library-heading">
                <p class="eyebrow">YOUR LIBRARY</p>
                <div>
                    <h2>{{ section.title }}</h2>
                    <span class="feature-preview-badge">{{
                        kind === "bible" ? "Coming later" : "Paid"
                    }}</span>
                </div>
            </header>
            <fieldset disabled class="preview-library-fields">
                <legend class="sr-only">
                    Inactive {{ section.title }} library
                </legend>
                <label class="library-search"
                    ><Search :size="14" /><input
                        :placeholder="
                            kind === 'bible'
                                ? 'Search Scripture…'
                                : 'Search saved items…'
                        "
                        aria-label="Search preview library"
                /></label>
                <nav
                    class="song-library-filters"
                    aria-label="Inactive library tabs"
                >
                    <button class="active">
                        {{
                            kind === "bible" ? "Browse" : "All groups"
                        }}</button><button>Bookmarked</button
                    ><button>
                        {{ kind === "bible" ? "Recent" : "Editor" }}
                    </button>
                </nav>
                <button class="new-item">
                    <Plus :size="16" />{{
                        kind === "bible" ? "Browse Scripture" : "Create group"
                    }}
                </button>
                <div v-if="kind === 'bible'" class="preview-scripture-fields">
                    <label
                        v-for="title in [
                            'Translation',
                            'Book',
                            'Chapter',
                            'Verse',
                        ]"
                        :key="title"
                        >{{ title
                        }}<select :aria-label="title">
                            <option>Choose {{ title.toLowerCase() }}</option>
                        </select></label
                    >
                </div>
                <div v-else class="preview-library-row">
                    <component
                        :is="
                            kind === 'transcribe'
                                ? Mic
                                : kind === 'video'
                                  ? Video
                                  : kind === 'file'
                                    ? FileText
                                    : Music2
                        "
                        :size="20"
                    />
                    <div>
                        <strong>{{ section.group }}</strong><small
                            >Example group · preview only</small
                        >
                    </div>
                </div>
            </fieldset>
            <div class="preview-access-note">
                <LockKeyhole :size="17" />
                <p>
                    {{
                        kind === "bible"
                            ? "Bible access is being prepared and is unavailable on all plans."
                            : "Preview only. Upgrade to use these controls; Songs stays free."
                    }}
                </p>
                <a v-if="kind !== 'bible'" href="/billing" class="primary"
                    >View plans</a
                >
            </div>
        </aside>
        <section class="editor panel">
            <header class="preview-editor-heading">
                <div>
                    <h1>{{ section.group }}</h1>
                    <p>{{ section.title }} · example layout</p>
                </div>
                <span class="feature-preview-badge">Inactive</span>
            </header>
            <DisplayControls
                v-if="!media && kind !== 'transcribe'"
                :model-value="settings"
                :formats="kind !== 'lower_third'"
                disabled
            />
            <fieldset v-else-if="media" disabled class="preview-media-heading">
                <label>Group name<input :value="section.group" /></label>
                <div class="editor-tabs">
                    <button class="active">
                        {{
                            kind === "file" ? "Pages" : "Items"
                        }}</button><button>Playback</button>
                </div>
            </fieldset>
            <fieldset disabled class="editor-scroll preview-editor-fields">
                <legend class="sr-only">
                    Inactive {{ section.title }} controls
                </legend>
                <template v-if="kind === 'transcribe'"
                    ><div class="preview-capture">
                        <Mic :size="27" />
                        <h2>Capture audio</h2>
                        <p>
                            Choose your microphone, review the text and send a
                            paragraph to Live.
                        </p>
                        <label
                            >Language<select>
                                <option>English</option>
                            </select></label
                        ><label
                            >Audio input<select>
                                <option>Choose a microphone</option>
                            </select></label
                        ><label
                            >Vocabulary hints<input
                                placeholder="Names, places and uncommon words" /></label
                        ><button class="primary">
                            <Mic :size="16" />Start listening
                        </button>
                    </div>
                    <h3>Captured paragraphs</h3>
                    <p class="preview-help">
                        Reviewed text will appear below, ready to send to your
                        screen.
                    </p></template
                >
                <div class="field-row">
                    <h3>
                        {{ section.heading }}
                        <small>{{
                            kind === "bible" ? "" : section.rows.length
                        }}</small>
                    </h3>
                    <button class="text-button">
                        <Plus :size="14" />{{
                            media
                                ? "Upload file"
                                : kind === "bible"
                                  ? "Select verse"
                                  : kind === "transcribe"
                                    ? "New capture"
                                    : "Add item"
                        }}
                    </button>
                </div>
                <p class="preview-help">
                    {{
                        kind === "bible"
                            ? "Browse and select Scripture to preview."
                            : media
                              ? "Select an item to preview, then send it to Live."
                              : "Select content to preview, then send it to Live."
                    }}
                </p>
                <div
                    v-for="(row, index) in section.rows"
                    :key="row"
                    class="preview-content-row"
                >
                    <span class="preview-row-number"
                        ><component
                            v-if="media"
                            :is="
                                kind === 'file'
                                    ? FileText
                                    : index === 0
                                      ? Video
                                      : Image
                            "
                            :size="17"
                        /><template v-else>{{ index + 1 }}</template></span
                    >
                    <div>
                        <strong>{{ row }}</strong><small
                            v-if="kind === 'lower_third'"
                            >Title or organisation</small
                        ><small v-else-if="media"
                            >Example file · preview only</small
                        >
                    </div>
                    <button
                        class="icon-button"
                        :aria-label="`Send example ${index + 1} to Live`"
                    >
                        <Send :size="17" />
                    </button>
                </div>
                <template v-if="kind === 'ticker'"
                    ><h3>Scroll settings</h3>
                    <label
                        >Direction<select>
                            <option>Right to left</option>
                        </select></label
                    ><label>Speed<input type="range" value="50" /></label
                    ><label class="checkbox-label"
                        ><input type="checkbox" checked />Loop messages</label
                    ></template
                >
                <template v-if="media"
                    ><label
                        >Fit to screen<select>
                            <option>Fit · preserve full image</option>
                            <option>Fill · crop to screen</option>
                        </select></label
                    ><label v-if="kind === 'file'"
                        >Presentation text size<select>
                            <option>52 px · landscape DOCX pages</option>
                        </select></label
                    >
                    <div class="preview-playback">
                        <button class="secondary">
                            <Play :size="15" />{{
                                kind === "file"
                                    ? "Previous page"
                                    : "Play preview"
                            }}</button
                        ><button class="secondary">
                            {{ kind === "file" ? "Next page" : "Pause" }}
                        </button>
                    </div></template
                >
            </fieldset>
        </section>
        <section class="monitor-column">
            <div class="monitor panel">
                <div class="monitor-heading">
                    <h3><span class="preview-dot"></span>Preview</h3>
                    <div class="monitor-header-actions">
                        <span class="feature-preview-badge">Example</span
                        ><button class="primary" disabled>
                            Send to Live <Send :size="14" />
                        </button>
                    </div>
                </div>
                <GraphicStage
                    :snapshot="snapshot"
                    revision="preview"
                    :fade="0"
                    reduced
                    fit
                    checker
                />
                <div class="monitor-caption">
                    <span>{{ section.subtitle }}</span><span>1920 × 1080</span>
                </div>
            </div>
            <div class="monitor live-monitor panel">
                <div class="monitor-heading">
                    <h3><span class="live-dot"></span>Live</h3>
                    <span class="preview-help">Your current output</span
                    ><button class="secondary" disabled>Clear Live</button>
                </div>
                <GraphicStage
                    :snapshot="live?.snapshot"
                    :background="live?.background"
                    :ticker="live?.ticker"
                    :revision="live?.revision"
                    :fade="live?.fade_ms || 0"
                    reduced
                    fit
                    checker
                />
            </div>
            <p class="preview-output-note">
                Browsing this example does not change your live output.
            </p>
        </section>
    </section>
</template>
<style scoped>
.feature-preview .preview-library-heading {
    padding: 20px 18px 15px;
}
.preview-library-heading > div,
.preview-editor-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.preview-library-heading h2 {
    font-size: 18px;
    margin: 0;
}
.feature-preview .preview-library-fields {
    display: flex;
    flex-direction: column;
    gap: 16px;
    padding: 0 14px;
    min-height: 0;
    overflow: auto;
    flex: 1;
    border: 0;
}
.preview-library-fields .library-search {
    margin: 0;
    flex-direction: row;
    align-items: center;
    gap: 8px;
}
.preview-library-fields .song-library-filters {
    padding: 0;
}
.preview-library-fields .new-item {
    flex: none;
    justify-content: center;
    gap: 8px;
    margin: 0 0 4px;
}
.feature-preview-badge {
    font-size: 10px;
    padding: 5px 9px;
    border-radius: 20px;
    background: var(--ui-tint, #e6eafb);
    color: var(--ui-muted, #53628a);
    white-space: nowrap;
}
.preview-library-row {
    display: flex;
    gap: 13px;
    align-items: center;
    padding: 16px 12px;
    background: var(--ui-tint, #e6eafb);
    border-radius: 8px;
    border: 1px solid var(--ui-border, #8791c7);
}
.preview-library-row strong {
    display: block;
    font-size: 12px;
}
.preview-library-row small,
.preview-content-row small {
    display: block;
    font-size: 10px;
    margin-top: 6px;
    color: var(--ui-muted, #53628a);
}
.preview-access-note {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    flex-wrap: wrap;
    border-top: 1px solid var(--ui-border, #8791c7);
    padding: 16px;
    font-size: 11px;
    color: var(--ui-muted, #53628a);
    background: var(--ui-tint, #e6eafb);
}
.preview-access-note svg {
    flex: none;
    margin-top: 2px;
    color: var(--ui-action, #0f2b6a);
}
.preview-access-note p {
    flex: 1;
    line-height: 1.6;
    margin: 0;
    min-width: 100px;
}
.preview-access-note a {
    font-size: 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 9px 12px;
    border-radius: 6px;
    text-decoration: none;
    margin-left: 27px;
}
.preview-editor-heading {
    padding: 18px 16px;
    border-bottom: 1px solid var(--ui-border, #8791c7);
}
.preview-editor-heading h1 {
    font-size: 19px;
    line-height: 1.4;
    margin: 0;
}
.preview-editor-heading p {
    margin: 5px 0 0;
    font-size: 12px;
    color: var(--ui-muted, #53628a);
}
.feature-preview .preview-editor-fields {
    padding: 18px 16px;
    border: 0;
    min-width: 0;
    overflow: auto;
}
.preview-content-row {
    display: flex;
    gap: 12px;
    align-items: center;
    padding: 16px 12px;
    border: 1px solid var(--ui-border, #8791c7);
    border-radius: 8px;
    background: var(--ui-surface, #fff);
    margin: 10px 0;
}
.preview-content-row > div {
    flex: 1;
    min-width: 0;
}
.preview-content-row strong {
    font-size: 12px;
    line-height: 1.6;
    display: block;
}
.preview-row-number {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 28px;
    height: 32px;
    border-radius: 6px;
    background: var(--ui-tint, #e6eafb);
    font-size: 12px;
    color: var(--ui-action, #0f2b6a);
}
.preview-help {
    font-size: 11px;
    line-height: 1.7;
    color: var(--ui-muted, #53628a);
    margin: 6px 0 15px;
}
.feature-preview .field-row small {
    font-size: 10px;
    margin-left: 8px;
    color: var(--ui-muted, #53628a);
}
.preview-capture {
    padding: 18px;
    border: 1px solid var(--ui-border, #8791c7);
    border-radius: 9px;
    background: var(--ui-tint, #e6eafb);
    margin-bottom: 24px;
}
.preview-capture h2 {
    font-size: 17px;
    margin-top: 13px;
}
.preview-capture p {
    font-size: 12px;
    line-height: 1.6;
    color: var(--ui-muted, #53628a);
}
.feature-preview label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    font-size: 11px;
    font-weight: 600;
    margin: 15px 0;
}
.feature-preview input:not([type="checkbox"]):not([type="range"]),
.feature-preview select {
    width: 100%;
    min-height: 36px;
    padding: 9px;
    border: 1px solid var(--ui-border, #8791c7);
    border-radius: 6px;
    background: var(--ui-surface, #fff);
    color: var(--ui-ink, #17264f);
}
.feature-preview .checkbox-label {
    flex-direction: row;
    align-items: center;
    gap: 8px;
}
.feature-preview .preview-media-heading {
    padding: 0 16px 15px;
    border: 0;
    border-bottom: 1px solid var(--ui-border, #8791c7);
}
.preview-playback {
    display: flex;
    gap: 10px;
    margin-top: 20px;
}
.feature-preview .monitor-caption {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 10px;
    padding: 14px;
    color: var(--ui-muted, #53628a);
}
.feature-preview .monitor-heading h3 {
    display: flex;
    gap: 7px;
    align-items: center;
}
.preview-dot,
.live-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #9db202;
}
.live-dot {
    background: #e46566;
}
.feature-preview button:disabled {
    cursor: not-allowed;
    opacity: 0.6;
}
.feature-preview .monitor-column {
    min-width: 0;
}
.preview-output-note {
    font-size: 10px;
    color: var(--ui-muted, #53628a);
    margin: 0;
    text-align: center;
}
.feature-preview :deep(.display-controls) {
    margin: 0;
}
.preview-scripture-fields label {
    margin: 0 0 16px;
}
</style>
