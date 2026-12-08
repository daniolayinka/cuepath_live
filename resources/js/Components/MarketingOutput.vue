<script setup>
defineProps({
    kind: { type: String, default: "song" },
    layout: { type: String, default: "full" },
    title: String,
    image: String,
});
</script>

<template>
    <div
        class="marketing-output"
        :class="[`marketing-kind-${kind}`, `marketing-layout-${layout}`]"
    >
        <img
            v-if="
                ['speaker', 'media', 'ticker'].includes(kind) ||
                layout !== 'full'
            "
            :src="
                image ||
                (kind === 'speaker'
                    ? '/marketing/speaker.jpg'
                    : '/marketing/auth-hall.jpg')
            "
            alt=""
        />
        <div v-if="kind === 'speaker'" class="marketing-name">
            <strong>Amara Okafor</strong><span>Event host</span>
        </div>
        <div v-else-if="kind === 'ticker'" class="marketing-ticker">
            <span>EVENT UPDATE</span>
            <p>
                Refreshments are available in the foyer · The next session
                begins shortly
            </p>
        </div>
        <div v-else-if="kind === 'media'" class="marketing-media-caption">
            Welcome to the gathering
        </div>
        <div v-else-if="layout === 'quarter'" class="marketing-copy">
            <strong>Small steps. Shared purpose. Lasting change.</strong>
        </div>
        <div v-else class="marketing-copy">
            <template v-if="kind === 'quote'"
                ><blockquote>
                    Small steps.<br />Shared purpose.<br />Lasting change.
                </blockquote>
                <small>Community gathering</small></template
            >
            <template v-else-if="kind === 'document'"
                ><small>COMMUNITY GATHERING · PAGE 3 OF 12</small
                ><strong>A shared purpose.</strong>
                <p>
                    Work together.<br />Support each other.<br />Make a positive
                    impact.
                </p></template
            >
            <template v-else
                ><small>VERSE 1</small
                ><strong>{{ title || "A new day is rising" }}</strong>
                <p>
                    Hope is alive<br />We lift our voices<br />Together we shine
                </p></template
            >
        </div>
    </div>
</template>

<style scoped>
.marketing-output {
    aspect-ratio: 16/9;
    position: relative;
    overflow: hidden;
    background: #101d48;
    color: #fff;
    isolation: isolate;
    container-type: inline-size;
    text-align: center;
}
.marketing-output > img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
.marketing-copy {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 4%;
    gap: 4%;
    background: #101d48;
}
.marketing-copy strong,
.marketing-copy blockquote {
    font:
        700 5.3cqw/1.4 "Plus Jakarta Sans",
        sans-serif;
    margin: 0;
}
.marketing-copy p {
    font:
        500 4.2cqw/1.5 Inter,
        sans-serif;
    margin: 0;
}
.marketing-copy small {
    font:
        600 2.1cqw/1.4 Inter,
        sans-serif;
    letter-spacing: 0.06em;
    color: #c4d552;
}
.marketing-name {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    background: #0f2b6af2;
    text-align: left;
    padding: 3% 5%;
    border-top: 2px solid #9db202;
    display: flex;
    flex-direction: column;
    gap: 3px;
}
.marketing-name strong {
    font:
        700 4.7cqw/1.2 "Plus Jakarta Sans",
        sans-serif;
}
.marketing-name span {
    font-size: 2.8cqw;
}
.marketing-layout-left .marketing-copy {
    right: 50%;
    text-align: left;
    align-items: flex-start;
    padding: 4%;
}
.marketing-layout-right .marketing-copy {
    left: 50%;
    text-align: left;
    align-items: flex-start;
    padding: 4%;
}
.marketing-layout-left .marketing-copy blockquote,
.marketing-layout-right .marketing-copy blockquote {
    font-size: 3.8cqw;
}
.marketing-layout-quarter .marketing-copy {
    top: 75%;
    padding: 1% 3%;
    gap: 2px;
}
.marketing-layout-quarter .marketing-copy strong {
    font-size: 3cqw;
}
.marketing-layout-quarter .marketing-copy p {
    font-size: 2.3cqw;
}
.marketing-layout-quarter .marketing-copy small {
    display: none;
}
.marketing-kind-document .marketing-copy {
    background: #fff;
    color: #0f2b6a;
    text-align: left;
    align-items: flex-start;
    padding: 7%;
}
.marketing-kind-document .marketing-copy small {
    color: #586485;
}
.marketing-kind-document .marketing-copy p {
    font-size: 3.8cqw;
}
.marketing-ticker {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    display: flex;
    align-items: center;
    gap: 3%;
    background: #0f2b6af5;
    padding: 2%;
    white-space: nowrap;
    overflow: hidden;
    border-top: 2px solid #9db202;
    font-size: 2.4cqw;
}
.marketing-ticker > span {
    background: #9db202;
    color: #10204d;
    border-radius: 3px;
    padding: 1% 2%;
    font-size: 2cqw;
    font-weight: 800;
    flex: none;
    z-index: 1;
}
.marketing-ticker p {
    margin: 0;
    animation: marketing-ticker 18s linear infinite;
}
.marketing-media-caption {
    position: absolute;
    bottom: 10%;
    left: 10%;
    right: 10%;
    font-size: 5cqw;
    font-weight: 700;
    text-shadow: 0 2px 8px #000;
}
@keyframes marketing-ticker {
    from {
        transform: translateX(4%);
    }
    to {
        transform: translateX(-45%);
    }
}
@media (prefers-reduced-motion: reduce) {
    .marketing-ticker p {
        animation: none;
    }
}
</style>
