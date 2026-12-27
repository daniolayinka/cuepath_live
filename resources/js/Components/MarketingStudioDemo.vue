<script setup>
import { ref } from "vue";
import CuePathGlyph from "./CuePathGlyph.vue";
import { ArrowRight } from "lucide-vue-next";
import MarketingOutput from "./MarketingOutput.vue";
const cues = [
    { label: "A new day is rising", kind: "song", glyph: "song" },
    { label: "Amara Okafor — Host", kind: "speaker", glyph: "lower_third" },
    { label: "Keynote excerpt", kind: "quote", glyph: "excerpt" },
    { label: "Gathering notes.docx", kind: "document", glyph: "file" },
];
const selected = ref(0),
    live = ref(1),
    sent = ref(false);
</script>
<template>
    <div class="studio-demo" aria-label="Interactive CuePath demonstration">
        <div class="demo-library">
            <span class="demo-label">Library</span
            ><button
                v-for="(cue, index) in cues"
                :key="cue.kind"
                :aria-pressed="selected === index"
                @click="
                    selected = index;
                    sent = false;
                "
            >
                <CuePathGlyph :name="cue.glyph" :variant="selected === index ? 'solid' : 'outline'" :size="16" /><span>{{
                    cue.label
                }}</span></button
            ><small>Interactive demo · No account needed</small>
        </div>
        <div class="demo-prepare">
            <span class="demo-label">Prepare & preview</span>
            <div class="demo-note">
                <small>Selected cue</small>
                <h3>{{ cues[selected].label }}</h3>
                <p>
                    Your next cue is ready.<br />The live screen stays unchanged
                    until you send it.
                </p>
            </div>
            <div class="demo-settings">
                <span>Screen format<strong>Fullscreen</strong></span
                ><span>Workspace<strong>Main hall</strong></span>
            </div>
            <button
                class="demo-send"
                @click="
                    live = selected;
                    sent = true;
                "
            >
                Send to demo Live <ArrowRight :size="16" /></button
            ><span class="sr-only" role="status">{{
                sent ? "Demo live screen updated: " + cues[live].label : ""
            }}</span>
        </div>
        <div class="demo-monitors">
            <div>
                <span class="demo-label">Preview · next</span
                ><MarketingOutput :kind="cues[selected].kind" />
            </div>
            <div>
                <span class="demo-label live-label"
                    >Live on screen <span>1920 × 1080</span></span
                ><MarketingOutput :kind="cues[live].kind" />
            </div>
        </div>
    </div>
</template>
<style scoped>
.studio-demo {
    display: grid;
    grid-template-columns: 28% 32% 40%;
    padding: 10px;
    background: #0a173d;
    border: 1px solid #8791c74d;
    border-radius: 16px;
    box-shadow: 0 25px 60px #0002;
    text-align: left;
    color: #132651;
    overflow: hidden;
}
.demo-library,
.demo-prepare,
.demo-monitors {
    padding: 18px;
    background: #fff;
    min-width: 0;
}
.demo-library {
    border-radius: 7px 0 0 7px;
    border-right: 1px solid #dce0ed;
    display: flex;
    flex-direction: column;
    gap: 9px;
}
.demo-label {
    text-transform: uppercase;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.08em;
    display: block;
    margin-bottom: 12px;
    color: #40527d;
}
.demo-library button {
    display: flex;
    align-items: center;
    gap: 9px;
    border: 0;
    border-left: 3px solid transparent;
    background: transparent;
    padding: 12px 8px;
    min-height: 43px;
    border-radius: 5px;
    color: #53617d;
    text-align: left;
    font:
        600 12px/1.4 Inter,
        sans-serif;
}
.demo-library button[aria-pressed="true"] {
    border-left-color: #9db202;
    background: #f0f1f9;
    color: #0f2b6a;
}
.demo-library button span {
    overflow-wrap: anywhere;
}
.demo-library button svg {
    flex: none;
}
.demo-library small {
    margin-top: auto;
    padding-top: 35px;
    font-size: 10px;
    line-height: 1.5;
    color: #64708b;
}
.demo-prepare {
    background: #f2f3f9;
    display: flex;
    flex-direction: column;
    border-right: 1px solid #dce0ed;
}
.demo-note {
    padding: 17px;
    background: #fff;
    border-radius: 7px;
}
.demo-note small {
    font-size: 10px;
    color: #53617d;
}
.demo-note h3 {
    font:
        700 16px/1.4 "Plus Jakarta Sans",
        sans-serif;
    margin: 10px 0;
}
.demo-note p {
    font-size: 12px;
    line-height: 1.7;
    color: #53617d;
}
.demo-settings {
    display: flex;
    gap: 10px;
    padding-top: 14px;
}
.demo-settings span {
    padding: 12px;
    background: #fff;
    flex: 1;
    border-radius: 6px;
    font-size: 10px;
    color: #64708b;
}
.demo-settings strong {
    display: block;
    font-size: 11px;
    margin-top: 4px;
    color: #132651;
}
.demo-send {
    margin-top: auto;
    background: #9db202;
    color: #10204d;
    min-height: 45px;
    border: 0;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 10px;
    cursor: pointer;
}
.demo-monitors {
    border-radius: 0 7px 7px 0;
    background: #e9ecf5;
    display: grid;
    gap: 15px;
}
.demo-monitors .marketing-output {
    border-radius: 5px;
}
.live-label {
    color: #4d5c08;
    display: flex;
    justify-content: space-between;
}
.live-label span {
    font-size: 9px;
    color: #64708b;
}
.studio-demo button:focus-visible {
    outline: 3px solid #8791c7;
    outline-offset: 2px;
}
.studio-demo button:hover {
    filter: brightness(0.96);
}
@media (max-width: 650px) {
    .studio-demo {
        grid-template-columns: 1fr;
        padding: 7px;
    }
    .demo-library {
        display: grid;
        grid-template-columns: 1fr 1fr;
        padding: 12px;
        border-radius: 5px 5px 0 0;
        border-right: 0;
    }
    .demo-library > .demo-label {
        grid-column: 1/-1;
        margin: 0;
    }
    .demo-library button {
        font-size: 11px;
        padding: 8px;
    }
    .demo-library small {
        display: none;
    }
    .demo-prepare {
        padding: 12px;
        border-right: 0;
    }
    .demo-prepare > .demo-label,
    .demo-note,
    .demo-settings {
        display: none;
    }
    .demo-send {
        width: 100%;
    }
    .demo-monitors {
        padding: 12px;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
        border-radius: 0 0 5px 5px;
    }
    .demo-monitors .demo-label {
        font-size: 8px;
    }
    .live-label span {
        display: none;
    }
}
</style>
