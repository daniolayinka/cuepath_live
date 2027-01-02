<script setup>
import OpenInCompanion from "./OpenInCompanion.vue";
import ProductionControls from "./ProductionControls.vue";
import { nextTick, ref, computed, markRaw, onMounted, onBeforeUnmount, watch } from "vue";
import PhoneCameraInvite from "./PhoneCameraInvite.vue";
import CaptureDeviceSelect from "./CaptureDeviceSelect.vue";
import { api } from "../lib/api";
import { createLiveInputCapture, pairedCameraAudio } from "../lib/live-input-capture";
import { createVdoLiveInput } from "../lib/vdo-live-input";
import remoteGlyph from "../assets/live-inputs/remote-camera.svg?raw";
import receiverGlyph from "../assets/live-inputs/receiver-link.svg?raw";
import localGlyph from "../assets/live-inputs/local-camera.svg?raw";

import { Ellipsis } from "lucide-vue-next";
import StudioPopover from "./StudioPopover.vue";
import audioOn from "../assets/live-inputs/audio-on.svg?raw";
import audioMuted from "../assets/live-inputs/audio-muted.svg?raw";
import previewGlyph from "../assets/live-inputs/preview.svg?raw";
import refreshGlyph from "../assets/live-inputs/refresh.svg?raw";

const sourceTypes = [
    { value: "camera", label: "Local camera", glyph: localGlyph },
    { value: "phone", label: "Remote camera", glyph: remoteGlyph },
    { value: "vdo", label: "VDO.Ninja link", glyph: receiverGlyph },
];
const props = defineProps({
    live: Object,
    active: Boolean,
    programmeBuffer: Object,
});
const emit = defineEmits(["preview", "ready", "live"]);
const deliveryReady = ref(false);
const bufferEnabled = ref(false);
const decoded = ref(new Set());
let requestedGeneration = "",
    requestingBuffer = false;
const publishers = new Map(),
    remoteInputs = new Map();
const canSend = computed(
    () => deliveryReady.value && statuses.value[selectedId.value] === "ready",
);

function updateStatus(id, value) {
    const was = statuses.value[id];
    statuses.value[id] = value;
    if (
        ["interrupted", "error", "disconnected"].includes(value) &&
        was !== value
    ) {
        decoded.value.delete(id);
        const publisher = publishers.get(id);
        publishers.delete(id);
        publisher?.room.disconnect();
        if (
            props.live?.background?.kind === "live_input" &&
            props.live.background.id === id &&
            lease
        )
            api("/studio/live-inputs/interrupted", "POST", {
                client_id: client,
                generation: lease.generation,
                input_id: id,
                playback_id: props.live.background.playback_id,
            })
                .then((live) => emit("live", live))
                .catch((e) => (error.value = e.message));
    }
}
async function publishPicture(
    id = selectedId.value,
    fit = "contain",
    recoveryId = null,
) {
    if (statuses.value[id] !== "ready" || !deliveryReady.value)
        throw Error(
            "Connect the selected source and wait for decoded video before sending it Live.",
        );
    const descriptor = descriptors.get(id),
        stream = descriptor?.stream;
    if (
        !lease ||
        !stream
            ?.getVideoTracks()
            .some((t) => t.readyState === "live" && !t.muted)
    )
        throw Error(
            "This picture is not available. Reconnect and Preview it again.",
        );
    busy.value = true;
    taking = id;
    error.value = "";
    try {
        let publisher = publishers.get(id);
        if (!publisher) {
            const credentials = await api(
                "/studio/live-inputs/publish",
                "POST",
                {
                    client_id: client,
                    generation: lease.generation,
                    input_id: id,
                    audio_enabled: stream.getAudioTracks().some(track => track.readyState === "live"),
                },
            );
            const { Room, RoomEvent, Track } = await import("livekit-client");
            const room = new Room({ dynacast: true });
            publisher = { room };
            publishers.set(id, publisher);
            room.on(RoomEvent.Disconnected, () => {
                if (publishers.get(id) === publisher) {
                    publishers.delete(id);
                    if (!taking || taking === id)
                        updateStatus(id, "interrupted");
                }
            });
            await room.connect(credentials.url, credentials.token, {
                autoSubscribe: false,
            });
            const publication = await room.localParticipant.publishTrack(
                stream.getVideoTracks()[0].clone(),
                {
                    source: Track.Source.Camera,
                    name: "Live picture",
                    simulcast: true,
                    videoEncoding: { maxBitrate: 2500000, maxFramerate: 30 },
                },
            );
            let audioTrack = null;
            let audioSourceId = null;
            let audioUpdate = Promise.resolve();
            const publishAudio = (track) => {
                audioUpdate = audioUpdate
                    .catch(() => {})
                    .then(async () => {
                        if (
                            track.kind !== "audio" ||
                            track.readyState !== "live" ||
                            audioSourceId === track.id ||
                            publishers.get(id) !== publisher
                        )
                            return;
                        if (audioTrack) {
                            await room.localParticipant.unpublishTrack(
                                audioTrack,
                                true,
                            );
                            audioTrack.stop();
                            audioTrack = null;
                            audioSourceId = null;
                        }
                        const clone = track.clone();
                        try {
                            await room.localParticipant.publishTrack(clone, {
                                source: Track.Source.Microphone,
                                name: "Feed audio",
                                dtx: false,
                            });
                            audioTrack = clone;
                            audioSourceId = track.id;
                        } catch (e) {
                            clone.stop();
                            throw Error(
                                `Feed audio delivery failed: ${e.message}`,
                            );
                        }
                    });
                return audioUpdate;
            };
            for (const track of stream.getAudioTracks())
                await publishAudio(track);
            const added = (event) =>
                publishAudio(event.track).catch(
                    (e) => (error.value = e.message),
                );
            stream.addEventListener("addtrack", added);
            room.on(RoomEvent.Disconnected, () =>
                stream.removeEventListener("addtrack", added),
            );
            let progressing = false;
            for (let i = 0; i < 30; i++) {
                const report = await publication.track.getRTCStatsReport();
                report?.forEach((stat) => {
                    if (stat.type === "outbound-rtp" && stat.bytesSent > 0)
                        progressing = true;
                });
                if (progressing) break;
                await new Promise((r) => setTimeout(r, 100));
            }
            if (!progressing)
                throw Error(
                    "Picture delivery has not begun transmitting. Current Live stays unchanged.",
                );
        }
        const live = await api(
            recoveryId
                ? "/studio/live-inputs/recover"
                : "/studio/live-inputs/live",
            "POST",
            {
                ...(recoveryId ? { playback_id: recoveryId } : {}),
                client_id: client,
                generation: lease.generation,
                input_id: id,
                fit,
                source_audio_muted: sourceMuted(id),
                audio_enabled:
                    stream
                        .getAudioTracks()
                        .some((track) => track.readyState === "live"),
            },
        );
        emit("live", live);
        return live;
    } catch (e) {
        error.value = e.message;
        const p = publishers.get(id);
        publishers.delete(id);
        await p?.room.disconnect();
        throw e;
    } finally {
        taking = null;
        busy.value = false;
    }
}
const inputs = ref([]),
    selectedId = ref(""),
    search = ref(""),
    error = ref(""),
    busy = ref(false),
    loaded = ref(false),
    adding = ref(false),
    type = ref("camera"),
    name = ref(""),
    url = ref(""),
    deviceSelections = ref({}),
    cameraAudioAvailable = ref({}),
    devices = ref([]);
const statuses = ref({}),
    prepared = ref([]),
    limit = ref(2);
let lease, timer, taking;
let unmounted = false;
watch(canSend, (value) => emit("ready", value), { immediate: true });
watch(
    () => props.live?.background?.id,
    (id) => {
        for (const [source, publisher] of publishers) {
            if (source !== id) {
                publishers.delete(source);
                publisher.room.disconnect();
            }
        }
    },
);
const client = crypto.randomUUID(),
    descriptors = new Map();
const selected = computed(() =>
    inputs.value.find((i) => i.id === selectedId.value),
);
const shownInputs = computed(() =>
    inputs.value.filter((input) =>
        input.name.toLowerCase().includes(search.value.trim().toLowerCase()),
    ),
);
const selectedCard = ref(null);
function sourceOption(input) {
    return sourceTypes.find(option => option.value === (input.is_phone_camera ? "phone" : input.type));
}
function liveInterrupted(input) {
    return isLive(input.id) && props.live.background.status === "interrupted";
}
function interrupted(input) {
    return ["interrupted","error"].includes(statuses.value[input.id]) ||
        liveInterrupted(input);
}
function sourceStatus(input) {
    if (isLive(input.id)) {
        if (liveInterrupted(input)) return "Live · Signal lost";
        return interrupted(input) ? "Live · Local Preview interrupted" : "Live";
    }
    return {
        waiting: "Waiting for camera",
        connecting: "Connecting",
        connected: "Connecting",
        ready: "Ready in Preview",
        interrupted: "Signal lost",
        error: "Connection failed",
    }[statuses.value[input.id]] || "Not connected";
}
function beginInput() {
    selectedId.value = "";
    draftDevice.value = "";
    adding.value = true;
    type.value = "camera";
    name.value = "";
    url.value = "";
    error.value = "";
    emit("preview", null);
}
const draftDevice = ref("");
function selectDevice(id, device) {
    deviceSelections.value[id] = device;
    try {
        const key = `cuepath.capture-device.${id}`;
        if (device) localStorage.setItem(key, device);
        else localStorage.removeItem(key);
    } catch {
        /* Device selection still works for this session. */
    }
}
const editing = computed(() => adding.value && !!selected.value);
const connectionLocked = computed(
    () =>
        editing.value &&
        (prepared.value.includes(selectedId.value) || isLive(selectedId.value)),
);
async function editInput(input) {
    await run(async () => {
        const config =
            input.type === "vdo" && !input.is_phone_camera
                ? await api(
                      `/studio/live-inputs/sources/${input.id}/configuration`,
                  )
                : null;
        draftDevice.value = deviceSelections.value[input.id] || "";
        type.value = input.is_phone_camera ? "phone" : input.type;
        name.value = input.name;
        url.value = config?.receiver_url || "";
        adding.value = true;
    });
}
function closeForm() {
    adding.value = false;
    url.value = "";
    error.value = "";
}
const capture = createLiveInputCapture({
    limit: 2,
    changed: (rows) => {
        for (const r of rows) updateStatus(r.id, r.status);
    },
});
async function run(action) {
    busy.value = true;
    error.value = "";
    try {
        await action();
    } catch (e) {
        error.value =
            e.status === 404
                ? "Live Inputs configuration is not enabled on this installation."
                : e.message;
    } finally {
        busy.value = false;
    }
}
async function load() {
    await run(async () => {
        const d = await api("/studio/live-inputs");
        inputs.value = d.inputs;
        for (const input of d.inputs) {
            if (input.type !== "camera" || deviceSelections.value[input.id])
                continue;
            try {
                deviceSelections.value[input.id] =
                    localStorage.getItem(
                        `cuepath.capture-device.${input.id}`,
                    ) || "";
            } catch {
                /* Storage may be disabled in this browser. */
            }
        }
        if (!selected.value && d.inputs.length) choose(d.inputs[0]);
        limit.value = d.prepared_limit || 2;
        loaded.value = true;
        deliveryReady.value = !!d.media_ready;
        bufferEnabled.value = !!d.buffer_enabled;
    });
}
function choose(input) {
    selectedId.value = input.id;
    closeForm();
    emit("preview", descriptors.get(input.id) || null);
}
const cameraPermission = ref("prompt");
async function refreshDevices() {
    const all = await navigator.mediaDevices.enumerateDevices();
    devices.value = all.filter(d => d.kind === "videoinput" && d.deviceId && !["default", "communications"].includes(d.deviceId));
    try {
        const status = await navigator.permissions.query({ name: "camera" });
        cameraPermission.value = status.state;
    } catch {
        if (devices.value.some(d => d.label)) cameraPermission.value = "granted";
    }
}
async function grant() {
    await run(async () => {
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            stream.getTracks().forEach(track => track.stop());
            cameraPermission.value = "granted";
        } catch (error) {
            if (error.name !== "NotAllowedError") throw error;
            cameraPermission.value = "denied";
            return;
        }
        await refreshDevices();
    });
}
async function save() {
    await run(async () => {
        const input = editing.value ? selected.value : null;
        const endpoint = "/studio/live-inputs/sources";
        const row = await api(
            input ? `${endpoint}/${input.id}` : endpoint,
            input ? "PUT" : "POST",
            {
                name: name.value,
                type: type.value,
                ...(type.value === "vdo" ? { receiver_url: url.value } : {}),
            },
        );
        if (input) {
            inputs.value.splice(inputs.value.indexOf(input), 1, row);
            const descriptor = descriptors.get(input.id);
            if (descriptor) descriptor.name = row.name;
        } else {
            inputs.value.push(row);
        }
        if (!connectionLocked.value)
            selectDevice(
                row.id,
                row.type === "camera" ? draftDevice.value : "",
            );
        choose(row);
        await nextTick();
        (selectedCard.value?.querySelector("[data-copy-invite]") || selectedCard.value)?.focus();
    });
}
function stopLocal() {
    for (const p of publishers.values()) p.room.disconnect();
    publishers.clear();
    for (const r of remoteInputs.values()) r.dispose();
    remoteInputs.clear();
    capture.dispose();
    descriptors.clear();
    prepared.value = [];
    decoded.value.clear();
    emit("preview", null);
}
async function ownership() {
    if (lease) return;
    lease = await api("/studio/live-inputs/ownership", "POST", {
        client_id: client,
    });
    if (unmounted) {
        await api("/studio/live-inputs/ownership", "DELETE", { client_id: client, generation: lease.generation });
        throw Error("Live Inputs is closed.");
    }
    timer = setInterval(async () => {
        try {
            lease = await api("/studio/live-inputs/ownership", "PATCH", {
                client_id: client,
                generation: lease.generation,
            });
        } catch (e) {
            clearInterval(timer);
            stopLocal();
            lease = null;
            error.value = e.message;
        }
    }, 15000);
}
async function connect(input = selected.value) {
    if (!input) return;
    await run(async () => {
        if (
            !prepared.value.includes(input.id) &&
            prepared.value.length >= limit.value
        )
            throw Error(
                "Disconnect an inactive source before preparing another.",
            );
        if (input.type === "camera" && !deviceSelections.value[input.id])
            throw Error("Choose a specific camera or capture card.");
        await ownership();
        await api("/studio/live-inputs/prepare", "POST", {
            client_id: client,
            generation: lease.generation,
            input_id: input.id,
        });
        try {
            if (unmounted) return;
            let descriptor;
            if (input.type === "camera") {
                const allDevices = await navigator.mediaDevices.enumerateDevices().catch(() => []);
                const d = await capture.prepareDevice(
                    input.id,
                    deviceSelections.value[input.id],
                    pairedCameraAudio(allDevices, deviceSelections.value[input.id]),
                );
                if (!d || unmounted) return;
                const audioTrack = d.stream.getAudioTracks().find(track => track.readyState === "live");
                cameraAudioAvailable.value[input.id] = !!audioTrack;
                if (!audioTrack) sourceMutes.value[input.id] = true;
                audioTrack?.addEventListener("ended", () => {
                    if (descriptors.get(input.id)?.stream !== d.stream) return;
                    cameraAudioAvailable.value[input.id] = false;
                    sourceMutes.value[input.id] = true;
                }, { once: true });
                descriptor = {
                    id: input.id,
                    type: input.type,
                    name: input.name,
                    stream: markRaw(d.stream),
                    get audioMuted() { return sourceMuted(input.id); },
                };
                statuses.value[input.id] = "connected";
            } else {
                const c = await api(
                    `/studio/live-inputs/sources/${input.id}/configuration`,
                );
                if (unmounted) return;
                const remote = await createVdoLiveInput(c.receiver_url, {
                    changed: (value) => {
                        if (unmounted) return;
                        if (value === "ready") decoded.value.add(input.id);
                        updateStatus(input.id, value);
                    },
                });
                if (unmounted) {
                    await remote.dispose();
                    return;
                }
                remoteInputs.set(input.id, remote);
                descriptor = {
                    id: input.id,
                    type: input.type,
                    name: input.name,
                    stream: markRaw(remote.stream),
                    get audioMuted() {
                        return sourceMuted(input.id);
                    },
                };
            }
            descriptors.set(input.id, descriptor);
            prepared.value = [...new Set([...prepared.value, input.id])];
            emit("preview", descriptor);
        } catch (e) {
            updateStatus(input.id, "error");
            await api("/studio/live-inputs/prepare", "DELETE", {
                client_id: client,
                generation: lease.generation,
                input_id: input.id,
            }).catch(() => {});
            throw e;
        }
    });
}
async function requestBuffer() {
    const inputId = prepared.value.find(
        (id) => decoded.value.has(id) && statuses.value[id] === "ready",
    );
    if (!prepared.value.length) requestedGeneration = "";
    if (
        !inputId ||
        !lease ||
        !bufferEnabled.value ||
        requestingBuffer ||
        requestedGeneration === lease.generation
    )
        return;
    requestingBuffer = true;
    const generation = lease.generation;
    try {
        await api("/studio/live-inputs/programme-buffer", "POST", {
            input_id: inputId,
            generation,
            client_id: client,
        });
        requestedGeneration = generation;
    } catch (e) {
        error.value = e.message;
    } finally {
        requestingBuffer = false;
    }
}
watch([prepared, statuses, decoded], requestBuffer, { deep: true });
watch(
    () => props.programmeBuffer,
    (current, previous) => {
        if (previous && !current) {
            requestedGeneration = "";
            requestBuffer();
        }
    },
);
// Only restore a currently confirmed, interrupted take. A later manual cut wins at the server.
watch(
    () => {
        const bg = props.live?.background;
        return !busy.value &&
            bg?.kind === "live_input" &&
            bg.status === "interrupted" &&
            bg.input_generation === lease?.generation &&
            statuses.value[bg.id] === "ready"
            ? bg
            : null;
    },
    (bg, previous) => {
        if (
            bg &&
            previous?.playback_id !== bg.playback_id &&
            !recoveries.has(bg.playback_id)
        ) {
            recoveries.add(bg.playback_id);
            publishPicture(bg.id, bg.fit, bg.playback_id).catch(() => {});
        }
    },
);
const recoveries = new Set();
watch(
    () => props.live?.background?.playback_id,
    () => recoveries.clear(),
);
watch(
    () => props.live?.background?.status,
    (value) => {
        if (value === "live")
            recoveries.delete(props.live.background.playback_id);
    },
);
function isLive(id) {
    return (
        props.live?.background?.kind === "live_input" &&
        props.live.background.id === id
    );
}
const sourceMutes = ref({});
function hasCameraAudio(id) {
    if (prepared.value.includes(id)) return !!cameraAudioAvailable.value[id];
    return isLive(id) && !!props.live.background.audio_available;
}
function sourceMuted(id) {
    if (inputs.value.some(input => input.id === id && input.type === "camera") && !hasCameraAudio(id)) return true;
    if (isLive(id)) {
        return props.live.background.source_audio_muted ?? true;
    }
    return sourceMutes.value[id] ?? true;
}
async function toggleSourceAudio(id) {
    const muted = !sourceMuted(id);
    await run(async () => {
        if (isLive(id)) {
            const live = await api("/studio/live-inputs/live", "PATCH", {
                input_id: id,
                playback_id: props.live.background.playback_id,
                source_audio_muted: muted,
            });
            emit("live", live);
        }
        sourceMutes.value[id] = muted;
    });
}
async function previewInput(input) {
    if (busy.value) return;
    choose(input);
    if (
        prepared.value.includes(input.id) &&
        !interrupted(input) && statuses.value[input.id] !== "disconnected"
    )
        return;
    if (remoteInputs.has(input.id)) {
        await remoteInputs.get(input.id).dispose();
        remoteInputs.delete(input.id);
    }
    if (isLive(input.id)) recoveries.delete(props.live.background.playback_id);
    await connect(input);
}
async function disconnect(id) {
    await run(async () => {
        if (
            props.live?.background?.kind === "live_input" &&
            props.live.background.id === id
        )
            throw Error(
                "Currently Live. Stop BG or send another source Live before disconnecting.",
            );
        if (lease)
            await api("/studio/live-inputs/prepare", "DELETE", {
                client_id: client,
                generation: lease.generation,
                input_id: id,
            });
        const pub = publishers.get(id);
        publishers.delete(id);
        await pub?.room.disconnect();
        await remoteInputs.get(id)?.dispose();
        remoteInputs.delete(id);
        capture.remove(id);
        descriptors.delete(id);
        decoded.value.delete(id);
        prepared.value = prepared.value.filter((i) => i !== id);
        statuses.value[id] = "disconnected";
        if (id === selectedId.value) emit("preview", null);
    });
}
async function remove(input = selected.value) {
    if (!input || !confirm(`Delete saved source “${input.name}”?`)) return;
    await run(async () => {
        await api(`/studio/live-inputs/sources/${input.id}`, "DELETE");
        const pub = publishers.get(input.id);
        publishers.delete(input.id);
        await pub?.room.disconnect();
        await remoteInputs.get(input.id)?.dispose();
        remoteInputs.delete(input.id);
        capture.remove(input.id);
        descriptors.delete(input.id);
        decoded.value.delete(input.id);
        prepared.value = prepared.value.filter((id) => id !== input.id);
        inputs.value = inputs.value.filter((i) => i.id !== input.id);
        selectDevice(input.id, "");
        delete deviceSelections.value[input.id];
        delete cameraAudioAvailable.value[input.id];
        delete sourceMutes.value[input.id];
        if (selectedId.value === input.id) {
            selectedId.value = "";
            emit("preview", null);
        }
    });
}
function status(value) {
    if (value.status === "ready") decoded.value.add(value.id);
    updateStatus(value.id, value.status);
    if (value.message) error.value = value.message;
}
defineExpose({ status, publish: publishPicture });
onMounted(() => {
    load();
    refreshDevices().catch(e => error.value = e.message);
});
onBeforeUnmount(() => {
    unmounted = true;
    clearInterval(timer);
    stopLocal();
    if (lease)
        api("/studio/live-inputs/ownership", "DELETE", {
            client_id: client,
            generation: lease.generation,
        }).catch(() => {});
});
</script>
<template>
    <aside v-show="active" class="library panel live-input-library">
            <OpenInCompanion />
        <div class="panel-heading">
            <small>YOUR LIBRARY</small>
            <h2>Live Inputs</h2>
            <p>Live pictures · independent Main audio</p>
        </div>
        <div class="source-tools">
            <input
                v-model="search"
                aria-label="Search live inputs"
                placeholder="Search inputs…"
            />
            <button @click="beginInput" :disabled="busy || !loaded">
                Add input
            </button>
        </div>
        <div class="library-items">
            <button
                v-for="entry in shownInputs"
                :key="entry.id"
                class="source-item"
                :class="{ selected: entry.id === selectedId }"
                :disabled="busy"
                @click="choose(entry)"
            >
                <strong>{{ entry.name }}</strong>
                <small>{{ sourceOption(entry).label }} · {{ sourceStatus(entry) }}</small>
            </button>
            <p v-if="!shownInputs.length" class="empty">
                {{
                    search
                        ? "No matching inputs."
                        : "Add a phone or capture device to get started."
                }}
            </p>
        </div>
        <p class="source-note">
            {{ prepared.length }} / {{ limit }} prepared · Preview stays private
        </p>
    </aside>
    <section v-show="active" class="editor panel live-input-editor">
        <ProductionControls />
        <div v-if="adding || !selected" class="panel-heading">
            <h2>
                {{
                    editing
                        ? "Edit input"
                        : adding
                          ? "Add input"
                          : selected?.name || "Live Inputs"
                }}
            </h2>
            <button v-if="adding" @click="closeForm" :disabled="busy">
                Cancel
            </button>
        </div>
        <div class="source-setup">
            <p v-if="programmeBuffer" role="status">
                {{
                    programmeBuffer.seconds >= 6
                        ? "OBS output · about 6 s behind projector"
                        : programmeBuffer.delayed
                          ? "Waiting for buffered media…"
                          : !programmeBuffer.run
                            ? "Waiting for programme renderer…"
                            : "Preparing OBS output · " +
                              (6 - programmeBuffer.seconds) +
                              " s remaining"
                }}
            </p>
            <p
                v-else-if="bufferEnabled && busy && !prepared.length"
                role="status"
            >
                Connecting source…
            </p>
            <p v-else-if="prepared.length && !bufferEnabled" role="status">
                OBS output · Immediate. Buffered delivery is unavailable on this
                installation.
            </p>
            <p v-if="error" role="alert" class="source-error">{{ error }}</p>
            <form v-if="adding" @submit.prevent="save">
                <div class="source-types" role="group" aria-label="Input type">
                    <button
                        v-for="option in sourceTypes"
                        :key="option.value"
                        type="button"
                        :disabled="busy || connectionLocked"
                        :aria-pressed="type === option.value"
                        @click="type = option.value"
                    >
                        <span class="source-glyph" aria-hidden="true" v-html="option.glyph"></span>
                        <span>{{ option.label }}</span>
                    </button>
                </div>
                <label
                    >Source name<input
                        v-model="name"
                        required
                        maxlength="160"
                        placeholder="e.g. Stage camera" /></label
                ><template v-if="type === 'vdo'"
                    ><label
                        >VDO.Ninja receiver link<input
                            v-model="url"
                            :readonly="busy || connectionLocked"
                            required
                            type="url"
                            placeholder="https://vdo.ninja/?view=…"
                            autocomplete="off"
                    /></label>
                    <p>
                        Use the view / receiver link for a single sender. The
                        sender must be running. Its audio can be monitored
                        before taking it Live.
                    </p>
                    <button
                        v-if="!editing"
                        type="button"
                        :disabled="busy"
                        @click="type = 'phone'"
                    >Generate a remote camera invite instead</button>
                </template>
                <p v-else-if="type === 'phone' && !editing">
                    Choose Create invite to get a link or QR code for the camera operator.
                </p>
                <template v-else-if="type === 'camera'">
                    <CaptureDeviceSelect
                        v-model="draftDevice"
                        :devices="devices"
                        :name="name"
                        :disabled="busy || connectionLocked"
                        :permission="cameraPermission"
                        @grant="grant"
                        @refresh="run(refreshDevices)"
                    />
                    <p>Audio comes from Main.</p>
                </template>
                <p v-if="connectionLocked">
                    Deactivate this input to change its connection. If it is
                    Live, switch to another source first.
                </p>
                <button :disabled="busy || !loaded || !name.trim()">
                    {{ editing ? "Save changes" : type === "phone" ? "Create invite" : "Save source" }}
                </button>
            </form>
            <template v-else-if="selected">
                <article
                    :key="selected.id" ref="selectedCard" tabindex="-1"
                    class="input-card"
                    :class="{ selected: selected.id === selectedId }"
                    :aria-label="selected.name"
                >
                    <header class="card-title">
                        <h2>{{ selected.name }}</h2>
                        <StudioPopover :label="`More options for ${selected.name}`" align-end button-class="source-options">
                            <template #trigger><Ellipsis :size="20" /></template>
                            <button type="button" :disabled="busy" @click="editInput(selected)">Edit input</button>
                            <button type="button" :disabled="busy || isLive(selected.id)" @click="remove(selected)">Delete source</button>
                        </StudioPopover>
                    </header>
                    <div class="input-card-heading">
                        <strong><span class="source-glyph" v-html="sourceOption(selected).glyph"></span>{{ sourceOption(selected).label }}</strong>
                        <span class="source-status" role="status">{{ sourceStatus(selected) }}</span>
                    </div>
                    <div v-if="liveInterrupted(selected)" class="signal-warning" role="alert">
                        <strong>This input is still assigned to Live.</strong>
                        <p>The picture may return on air automatically. Switch to another input first to prevent this.</p>
                    </div>
                    <CaptureDeviceSelect v-if="selected.type === 'camera'"
                        :model-value="deviceSelections[selected.id]" :devices="devices" :name="selected.name"
                        :permission="cameraPermission" :disabled="busy || prepared.includes(selected.id) || isLive(selected.id)"
                        @update:model-value="selectDevice(selected.id, $event)" @grant="grant" @refresh="run(refreshDevices)" />
                    <template v-else>
                        <PhoneCameraInvite v-if="active && selected.is_phone_camera" :input="selected" />
                        <strong v-if="!selected.is_phone_camera && selected.has_receiver_link">Receiver link saved</strong>
                        <p v-if="interrupted(selected) || (!isLive(selected.id) && statuses[selected.id] !== 'ready')" class="input-help">{{ interrupted(selected)
                            ? "Check that the sender is still sharing and both devices are online."
                            : statuses[selected.id] === "waiting" ? "Start sharing on the sending device. The picture will appear in Preview when it arrives."
                            : selected.is_phone_camera ? "Open the invite on your phone. Allow camera access and start sharing."
                            : "Start sharing on the sending device, then open this input in Preview." }}</p>
                    </template>
                    <div class="source-audio">
                        <span class="source-glyph" v-html="sourceMuted(selected.id) ? audioMuted : audioOn"></span>
                        <strong>Source audio</strong><span role="status">{{ sourceMuted(selected.id) ? "Muted" : "On" }}</span>
                        <button type="button" :disabled="busy || (selected.type === 'camera' && !hasCameraAudio(selected.id))" @click="toggleSourceAudio(selected.id)">{{ sourceMuted(selected.id) ? "Unmute" : "Mute" }}</button>
                        <small v-if="isLive(selected.id)">Changes affect Live audio.</small>
                    </div>
                    <button v-if="statuses[selected.id] !== 'waiting' || !prepared.includes(selected.id) || isLive(selected.id)"
                        class="open-preview" :class="{ recovering: liveInterrupted(selected) }"
                        type="button" @click="previewInput(selected)"
                        :disabled="busy || (selected.type === 'camera' && !prepared.includes(selected.id) &&
                            (cameraPermission !== 'granted' || !devices.some(d => d.deviceId === deviceSelections[selected.id])))">
                        <span class="source-glyph" v-html="interrupted(selected) ? refreshGlyph : previewGlyph"></span>
                        {{ interrupted(selected) ? (liveInterrupted(selected) ? "Reconnect live input" : "Reconnect") : "Open in Preview" }}
                    </button>
                    <button v-if="prepared.includes(selected.id)" type="button" @click="disconnect(selected.id)"
                        :disabled="busy || isLive(selected.id)" :title="isLive(selected.id) ? 'Switch away from this live input first' : undefined">
                        {{ statuses[selected.id] === "waiting" ? "Stop waiting" : "Deactivate" }}
                    </button>
                    <p v-if="!isLive(selected.id)" class="input-help privacy">{{ statuses[selected.id] === "waiting" && selected.is_phone_camera ? "Your saved invite will still work." : "Preview is private. Use Send Live when ready." }}</p>
                </article>
            </template>
            <p v-else>Select a saved input or add a new one.</p>
            <div v-if="loaded && !adding && !deliveryReady" class="delivery-status" role="status">
                <strong>Preview available · Send Live unavailable</strong>
                <p>Configure the live picture delivery service to enable Send Live.</p>
            </div>
        </div>
    </section>
</template>
<style scoped>
.live-input-library,
.live-input-editor {
    min-height: 0;
    display: flex;
    flex-direction: column;
}
.panel-heading p,
.source-note {
    font-size: 12px;
    color: var(--ui-muted);
}
.source-tools,
.source-setup {
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.source-setup {
    overflow: auto;
}
.source-setup p {
    font-size: 13px;
    line-height: 1.6;
}
.source-tools form {
    display: flex;
    gap: 5px;
}
.source-tools input {
    min-width: 0;
}
.source-setup form {
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.source-setup :deep(label) {
    display: flex;
    flex-direction: column;
    gap: 7px;
    font-size: 13px;
}
input,
.source-setup :deep(select) {
    padding: 9px;
    border: 1px solid var(--ui-border);
    border-radius: 6px;
    background: var(--ui-control);
    color: var(--ui-ink);
    width: 100%;
}
button,
.source-setup :deep(.invite-actions button),
.source-setup :deep(.refresh-device) {
    border: 1px solid var(--ui-border);
    padding: var(--cuepath-button-padding, 8px 16px);
    min-height: var(--cuepath-button-height, 36px);
    border-radius: var(--cuepath-button-radius, 5px);
    color: var(--ui-ink);
    background: var(--ui-control);
    cursor: pointer;
    font-size: var(--cuepath-button-font-size, 12px);
    font-weight: var(--cuepath-button-font-weight, 600);
}
button:disabled {
    opacity: 0.45;
    cursor: default;
}
.source-types {
    container-type: inline-size;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
}
.source-types button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-width: 0;
    min-height: 42px;
    padding: 6px 4px;
    line-height: 1.2;
}
.source-types button[aria-pressed="true"] {
    --source-glyph-accent: var(--ui-bookmark);
    background: var(--ui-selected);
    border-color: var(--ui-focus);
}
.source-types button:focus-visible {
    outline: 3px solid var(--ui-focus);
    outline-offset: 2px;
}
.source-glyph, .source-glyph :deep(svg) {
    display: block;
    width: 20px;
    height: 20px;
    flex: none;
}
@container (max-width: 388px) {
    .source-types button {
        flex-direction: column;
    }
    .source-types button > span:last-child {
        max-width: 9ch;
        text-wrap: balance;
    }
}
button[aria-pressed="true"],
.source-item.selected {
    background: var(--ui-selected);
}
.source-item {
    display: block;
    width: 100%;
    text-align: left;
    margin-bottom: 8px;
}
.source-item small {
    display: block;
    margin-top: 6px;
    color: var(--ui-muted);
}
.source-note {
    padding: 12px 16px;
    margin-top: auto;
}
.empty {
    padding: 16px;
    font-size: 13px;
}
.source-error {
    color: var(--ui-danger);
}
.delivery-status {
    padding: 14px;
    border: 1px solid var(--ui-divider);
    border-radius: 8px;
    margin-top: 15px;
}
.delivery-status p {
    margin-bottom: 0;
}
.source-status {
    font-weight: 600;

}
</style>

<style scoped>
.live-input-library > .panel-heading,
.live-input-editor > .panel-heading {
    display: block;
}
.panel-heading h2 {
    margin: 6px 0;
}
.panel-heading p {
    margin: 4px 0;
}
</style>

<style scoped>
.live-input-editor .panel-heading > button {
    margin-top: 12px;
}
</style>

<style scoped>
.input-card {
    border: 1px solid var(--ui-border);
    border-radius: 8px;
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.input-card.selected {
    background: var(--ui-surface);
}
.card-title, .source-audio, .input-card-heading strong, .input-card .open-preview {
    display:flex;align-items:center;gap:8px;
}
.card-title {justify-content:space-between;}
.card-title h2 {font-size:20px;margin:0;overflow-wrap:anywhere;}
.input-card-heading {padding-bottom:16px;border-bottom:1px solid var(--ui-divider);}
.input-card-heading strong {--source-glyph-accent:var(--ui-bookmark);font-size:13px;color:var(--ui-muted);}
.source-audio {flex-wrap:wrap;border-top:1px solid var(--ui-divider);padding-top:12px;font-size:13px;}
.source-audio button {margin-left:auto;}
.source-audio small {width:100%;}
.source-setup :deep(.permission button) {
    background: var(--ui-action);
    color: var(--ui-action-ink);
}
.input-card :deep(.studio-popover) { width: min(200px, calc(100vw - 16px)); }
.input-card :deep(.studio-popover button) { display:block; width:100%; text-align:left; }
.input-card :deep(.studio-popover button + button) { margin-top:6px; }
.input-card .open-preview {justify-content:center;background:var(--ui-action);color:var(--ui-action-ink);}
.input-card .open-preview.recovering {background:var(--ui-live-bg);color:var(--ui-live-ink);}
.signal-warning {border:1px solid var(--ui-danger);padding:12px;border-radius:6px;}
.signal-warning strong {color:var(--ui-danger);}
.signal-warning p {margin:6px 0 0;}
.privacy {text-align:center;}
.input-card :deep(.source-options) {background:var(--ui-control);color:var(--ui-ink);border:1px solid var(--ui-border);border-radius:5px;min-height:36px;padding:5px 9px;}
@media(pointer:coarse) {
    .input-card :deep(button),
    .input-card :deep(.source-options),
    .source-setup :deep(.refresh-device) { min-height:44px; min-width:44px; }
}
.input-card-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}
.input-card h4 {
    margin: 0 0 5px;
    font-size: 14px;
}
.input-card small,
.input-help {
    color: var(--ui-muted);
}
.input-card .source-status {
    font-size: 11px;
    text-align: right;
}
.input-card .input-help {
    margin: 0;
    font-size: 12px;
}
.input-card button[aria-pressed="true"] {
    background: var(--ui-selected);
}
.input-help {
    font-size: 12px;
}
@media (pointer: coarse) {
    .source-setup :deep(.invite-actions button),
    .source-types button,
    .source-setup form button,
    .live-input-editor .panel-heading > button,
    .library > button {
        min-height: var(--cuepath-button-touch-size, 44px);
    }
}
</style>
