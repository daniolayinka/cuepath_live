<script setup>
import { Mic, Link, FileText, ArrowLeft, ArrowRight } from "lucide-vue-next";
import MarketingOutput from "./MarketingOutput.vue";
</script>
<template>
    <section
        class="auth-product-story"
        aria-label="What you can present with CuePath"
    >
        <div class="auth-art-heading">
            <span><i></i> Audience outputs · Live ready</span
            ><small>From cue to screen.</small>
        </div>
        <div class="auth-feature-collage">
            <div class="auth-program">
                <MarketingOutput
                    kind="speaker"
                    image="/marketing/auth-speaker.jpg"
                />
                <div class="auth-ticker-sample">
                    Refreshments are available in the foyer · The next session
                    begins shortly
                </div>
            </div>
            <div class="auth-output-pair">
                <div class="auth-quote-sample">
                    <span>EXCERPT SLIDE</span>
                    <blockquote>
                        “Small steps. Shared purpose. Lasting change.”
                    </blockquote>
                    <i></i>
                </div>
                <div class="auth-song-sample">
                    <span>VERSE 1 <b>SONG</b></span>
                    <p>
                        A new day is rising<br />Hope is alive<br />We lift our
                        voices<br />Together we shine
                    </p>
                    <i></i>
                </div>
            </div>
            <div class="auth-supporting-output">
                <div class="auth-transcript-sample">
                    <strong>LIVE TRANSCRIPTION <Mic :size="15" /></strong
                    ><small>Event microphone</small>
                    <p>
                        “Welcome everyone to the afternoon keynote. Please take
                        your seats.”
                    </p>
                    <span>Review. Then send live.</span>
                </div>
                <div class="auth-media-sample">
                    <strong>VIDEO & IMAGES</strong
                    ><img
                        :src="'/marketing/auth-hall.jpg'"
                        alt=""
                        loading="lazy"
                    /><span
                        ><Link :size="13" /> Upload or add a video link</span
                    >
                </div>
                <div class="auth-document-sample">
                    <strong><FileText :size="15" /> DOCUMENTS</strong
                    ><small>PDF · PPTX · DOCX text</small>
                    <div class="auth-remote-sample">
                        <span>CUEPATH COMPANION</span><small>Live screen</small>
                        <p>Your next moment.</p>
                        <div>
                            <span><ArrowLeft :size="15" /> Previous</span
                            ><span>Next <ArrowRight :size="15" /></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <p class="auth-art-caption">
            Browser-based live-event presentation. Your content, your timing.
        </p>
    </section>
</template>
<style scoped>
.auth-product-story {
    background: #0f2b6a;
    color: #fff;
    padding: 40px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 42px;
    min-width: 0;
    overflow: hidden;
    font-family: Inter, Arial, sans-serif;
}
.auth-art-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    font-size: 10px;
    letter-spacing: 0.055em;
    font-weight: 600;
    color: #d6dcf1;
}
.auth-art-heading > span {
    padding: 8px 12px;
    border: 1px solid #8791c75c;
    border-radius: 30px;
    background: #26386a;
    display: flex;
    gap: 9px;
    align-items: center;
}
.auth-art-heading i {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #c8dc3f;
    flex: none;
}
.auth-art-heading small {
    font-size: 10px;
    color: #b9c6ec;
    letter-spacing: 0;
}
.auth-feature-collage {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.auth-program {
    border: 1px solid #8791c77a;
    border-radius: 14px;
    overflow: hidden;
}
.auth-program :deep(.marketing-name) {
    left: 2.5%;
    right: auto;
    bottom: 3%;
    border-top: 0;
    border-left: 4px solid #b7cc14;
    padding: 2% 3%;
    border-radius: 7px;
    max-width: 90%;
    background: #0f2b6aed;
}
.auth-program :deep(.marketing-name strong) {
    font-size: 3.6cqw;
}
.auth-program :deep(.marketing-name span) {
    font-size: 2.3cqw;
}
.auth-ticker-sample {
    white-space: nowrap;
    overflow: hidden;
    padding: 9px 15px;
    background: #24366a;
    color: #dbe1f7;
    font-size: 10px;
    letter-spacing: 0.02em;
    border-top: 1px solid #8791c760;
}
.auth-output-pair {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}
.auth-quote-sample,
.auth-song-sample {
    border-radius: 12px;
    border: 1px solid #8791c75c;
    padding: 20px;
    display: flex;
    flex-direction: column;
    min-height: 175px;
}
.auth-quote-sample {
    background: #fff;
    color: #10204d;
}
.auth-output-pair span {
    font-size: 10px;
    letter-spacing: 0.04em;
    color: #566d9e;
}
.auth-quote-sample blockquote {
    font:
        600 clamp(17px, 1.6vw, 26px)/1.4 "Plus Jakarta Sans",
        sans-serif;
    margin: 24px 0;
}
.auth-output-pair i {
    width: 28px;
    height: 4px;
    background: #b4ca15;
    border-radius: 2px;
    margin-top: auto;
}
.auth-song-sample {
    background: #22366a;
}
.auth-song-sample > span {
    color: #c4d0f4;
    display: flex;
    justify-content: space-between;
}
.auth-song-sample b {
    color: #c5d744;
    font-weight: 600;
}
.auth-song-sample p {
    font-size: clamp(14px, 1.3vw, 21px);
    line-height: 1.65;
    margin: 20px 0;
}
.auth-supporting-output {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}
.auth-supporting-output > div {
    background: #f7f8ff;
    color: #132651;
    border: 1px solid #8791c780;
    border-radius: 12px;
    padding: 14px;
    min-width: 0;
    position: relative;
}
.auth-supporting-output strong {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 5px;
    font-size: 10px;
    letter-spacing: 0.03em;
    white-space: nowrap;
}
.auth-supporting-output small {
    display: block;
    color: #63708b;
    font-size: 9px;
    margin: 13px 0;
}
.auth-transcript-sample p {
    padding: 9px;
    background: #fff;
    border-left: 3px solid #9db202;
    border-radius: 5px;
    font-size: 11px;
    line-height: 1.6;
    margin: 10px 0;
}
.auth-transcript-sample > span {
    font-size: 9px;
    color: #64708b;
}
.auth-media-sample > img {
    width: 100%;
    aspect-ratio: 16/10;
    object-fit: cover;
    display: block;
    border-radius: 6px;
    margin: 16px 0;
}
.auth-media-sample > span {
    display: flex;
    align-items: center;
    gap: 5px;
    font-size: 9px;
    color: #5c6884;
    line-height: 1.5;
}
.auth-remote-sample {
    background: #10234f;
    color: #fff;
    padding: 14px 9px 9px;
    border: 3px solid #4c5b8b;
    border-radius: 16px;
    margin-top: 15px;
    box-shadow: 0 5px 14px #0f2b6a20;
}
.auth-remote-sample > span {
    font-size: 8px;
    letter-spacing: 0.03em;
}
.auth-remote-sample > small {
    font-size: 8px;
    margin: 10px 0 7px;
    color: #b4c1e5;
}
.auth-remote-sample > p {
    font-size: 12px;
    min-height: 42px;
    display: grid;
    place-items: center;
    border: 1px solid #6675a555;
    border-radius: 4px;
    margin: 0 0 10px;
    padding: 5px;
    text-align: center;
}
.auth-remote-sample > div {
    display: flex;
    gap: 5px;
}
.auth-remote-sample > div > span {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 2px;
    padding: 7px 4px;
    background: #293e72;
    border-radius: 4px;
    font-size: 8px;
    flex: 1;
}
.auth-remote-sample > div > span:last-child {
    background: #9db202;
    color: #10204d;
    font-weight: 700;
}
.auth-art-caption {
    font-size: 12px;
    line-height: 1.6;
    color: #cad4f2;
    margin: 0;
    letter-spacing: 0.01em;
}
@media (max-width: 1150px) {
    .auth-product-story {
        padding: 28px;
        gap: 28px;
    }
    .auth-art-heading small {
        display: none;
    }
    .auth-output-pair {
        gap: 10px;
    }
    .auth-quote-sample,
    .auth-song-sample {
        padding: 15px;
    }
    .auth-supporting-output {
        gap: 8px;
    }
    .auth-supporting-output > div {
        padding: 10px;
    }
    .auth-supporting-output strong {
        font-size: 8px;
    }
}
@media (max-width: 850px) {
    .auth-product-story {
        display: none;
    }
}
</style>
