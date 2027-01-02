<script setup>
import { ref, watch, computed, onBeforeUnmount } from "vue";
import MediaLayer from "./MediaLayer.vue";
import { mediaKey } from "../lib/media";
const props = defineProps({
    background: Object,
    prepared: Object,
    quiet: Boolean,
    clockOffset: Number,
    cacheImages: Boolean,
    output: Boolean,
    localTransport: Boolean,
});
const emit = defineEmits(["metadata", "playback", "progress"]);
const players = new Map();
let timeout;
const failure = ref("");
const slow = ref(false);
const layers = ref([]),
    active = ref("");
const desired = computed(() => mediaKey(props.background));
function cachedImages() {
    return props.cacheImages
        ? layers.value
              .filter(
                  (layer) => layer.ready && layer.background.kind === "image",
              )
              .slice(-3)
        : [];
}
function retryImageOnTake(layer) {
    const take = props.background?.playback_id;
    if (!take || layer.key !== desired.value || layer.background.kind !== "image" ||
        !layer.error || layer.imageAttempt === take) return;
    const player = players.get(layer.key);
    if (!player) return;
    layer.imageAttempt = take;
    layer.error = "";
    failure.value = "";
    player.retry();
}
function reconcile() {
    if (!props.background) {
        active.value = "";
        failure.value = "";
    }
    const incoming = [
        props.background,
        ...(mediaKey(props.prepared) !== desired.value ? [props.prepared] : []),
    ].filter(Boolean);
    const cached = cachedImages().map((layer) => layer.key);
    const keep = new Set([active.value, ...cached, ...incoming.map(mediaKey)]);
    layers.value = layers.value.filter((layer) => keep.has(layer.key));
    for (const background of incoming) {
        const key = mediaKey(background);
        let layer = layers.value.find((layer) => layer.key === key);
        if (!layer) {
            layer = { key, background, ready: false, error: "", imageAttempt: background.playback_id };
            layers.value.push(layer);
        }
        layer.background = background;
        if (key === desired.value) {
            if (layer.ready) active.value = key;
            failure.value = layer.error;
            retryImageOnTake(layer);
        }
    }
    layers.value = layers.value.filter(
        (layer) =>
            layer.key === active.value ||
            cached.includes(layer.key) ||
            incoming.some((bg) => mediaKey(bg) === layer.key),
    );
}
function loaded(layer) {
    if (!layers.value.includes(layer)) return;
    layer.ready = true;
    layer.error = "";
    if (props.cacheImages && layer.background.kind === "image") {
        layers.value = [
            ...layers.value.filter((item) => item.key !== layer.key),
            layer,
        ];
    }
    if (layer.key === desired.value) {
        active.value = layer.key;
        failure.value = "";
        reconcile();
    }
}
watch([() => props.background, () => props.prepared], reconcile, {
    immediate: true,
    deep: true,
});
function failed(layer, message) {
    if (!layers.value.includes(layer)) return;
    layer.error = message;
    if (layer.key === desired.value) {
        failure.value = message;
        retryImageOnTake(layer);
    }
}
function retry() {
    const layer = layers.value.find((layer) => layer.key === desired.value);
    if (layer) layer.error = "";
    failure.value = "";
    players.get(desired.value)?.retry();
}
watch(
    [desired, active],
    () => {
        clearTimeout(timeout);
        slow.value = false;
        if (desired.value && active.value !== desired.value)
            timeout = setTimeout(() => {
                slow.value = true;
            }, 15000);
    },
    { immediate: true },
);
onBeforeUnmount(() => clearTimeout(timeout));
</script>
<template>
    <div class="media-backdrop">
        <div
            v-for="layer in layers"
            :key="layer.key"
            class="media-buffer"
            :class="{ prepared: layer.key !== active }"
            :aria-hidden="layer.key !== active"
        >
            <MediaLayer
                :ref="
                    (el) =>
                        el
                            ? players.set(layer.key, el)
                            : players.delete(layer.key)
                "
                @error="failed(layer, $event)"
                :background="
                    layer.key === desired
                        ? layer.background
                        : { ...layer.background, playing: false, muted: true }
                "
                :quiet="quiet || layer.key !== active"
                :local-transport="localTransport"
                :output="output"
                :clock-offset="clockOffset"
                @ready="loaded(layer)"
                @playback="layer.key === desired && emit('playback', $event)"
                @progress="
                    layer.key === desired &&
                    emit('progress', {
                        ...$event,
                        id: layer.background.id,
                        session: layer.background.playback_id,
                        anchor: layer.background.anchor_at,
                    })
                "
                @metadata="emit('metadata', $event)"
            />
        </div>
        <div
            v-if="!output && background && (active !== desired || failure)"
            class="media-preparing"
            role="status"
        >
            {{ failure || (slow ? "Waiting for media data…" : "Preparing media…") }}
            <button v-if="failure" @click="retry">Retry media</button>
        </div>
    </div>
</template>
<style scoped>
.media-backdrop {
    position: absolute;
    inset: 0;
}
.media-buffer {
    position: absolute;
    inset: 0;
}
.media-buffer.prepared {
    visibility: hidden;
    pointer-events: none;
}
.media-preparing {
    position: absolute;
    bottom: 15px;
    left: 15px;
    padding: 10px 14px;
    background: #172239e8;
    color: white;
    font-size: 18px;
    border-radius: 5px;
}
.media-preparing button {
    color: white;
    text-decoration: underline;
    margin-left: 12px;
}
</style>
