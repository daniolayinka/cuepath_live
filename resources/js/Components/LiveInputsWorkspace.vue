<script setup>
import { ref, computed, markRaw, onMounted, onBeforeUnmount, watch } from "vue";
import { api } from "../lib/api";
import { createLiveInputCapture } from "../lib/live-input-capture";
import { createVdoLiveInput } from "../lib/vdo-live-input";
const props = defineProps({ live: Object, active: Boolean });
const emit = defineEmits(["preview", "ready", "live"]);
const deliveryReady = ref(false);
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
            })
                .then((live) => emit("live", live))
                .catch((e) => (error.value = e.message));
    }
}
async function publishPicture(id = selectedId.value, fit = "contain") {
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
                },
            );
            const { Room, RoomEvent, Track } = await import("livekit-client");
            const room = new Room();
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
                    simulcast: false,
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
        const live = await api("/studio/live-inputs/live", "POST", {
            client_id: client,
            generation: lease.generation,
            input_id: id,
            fit,
            audio_enabled: stream
                .getAudioTracks()
                .some((track) => track.readyState === "live"),
        });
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
    groups = ref([]),
    selectedId = ref(""),
    group = ref(""),
    search = ref(""),
    error = ref(""),
    busy = ref(false),
    loaded = ref(false),
    adding = ref(false),
    creatingGroup = ref(false),
    choosingType = ref(false),
    type = ref("vdo"),
    name = ref(""),
    url = ref(""),
    deviceSelections = ref({}),
    devices = ref([]),
    feedAudioDevices = ref([]),
    audioSelections = ref({}),
    newGroup = ref("");
const statuses = ref({}),
    prepared = ref([]),
    limit = ref(2);
let lease, timer, taking;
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
const ungroupedId = "__ungrouped__";
const libraryGroups = computed(() => [
    ...groups.value,
    ...(inputs.value.some((input) => !input.group_id)
        ? [{ id: ungroupedId, name: "Ungrouped inputs", legacy: true }]
        : []),
]);
const shownGroups = computed(() =>
    libraryGroups.value.filter((g) =>
        g.name.toLowerCase().includes(search.value.trim().toLowerCase()),
    ),
);
const selectedGroup = computed(() =>
    libraryGroups.value.find((g) => g.id === group.value),
);
function inputsForGroup(id) {
    return inputs.value.filter((input) =>
        id === ungroupedId ? !input.group_id : input.group_id === id,
    );
}
const groupInputs = computed(() => inputsForGroup(group.value));
function openGroup(id = group.value) {
    group.value = id;
    search.value = "";
    selectedId.value = "";
    adding.value = false;
    creatingGroup.value = false;
    choosingType.value = false;
    error.value = "";
    emit("preview", null);
}
function beginGroup() {
    openGroup("");
    creatingGroup.value = true;
    newGroup.value = "";
}
function beginInput() {
    if (!selectedGroup.value || selectedGroup.value.legacy) return;
    selectedId.value = "";
    adding.value = false;
    creatingGroup.value = false;
    choosingType.value = true;
    emit("preview", null);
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
        groups.value = d.groups;
        limit.value = d.prepared_limit || 2;
        loaded.value = true;
        deliveryReady.value = !!d.media_ready;
    });
}
function choose(input) {
    selectedId.value = input.id;
    group.value = input.group_id || ungroupedId;
    adding.value = false;
    creatingGroup.value = false;
    choosingType.value = false;
    emit("preview", descriptors.get(input.id) || null);
}
function add(kind) {
    if (!selectedGroup.value || selectedGroup.value.legacy) return;
    choosingType.value = false;
    creatingGroup.value = false;
    adding.value = true;
    type.value = kind;
    name.value = "";
    url.value = "";
    emit("preview", null);
}
async function refreshDevices() {
    await run(async () => {
        const all = await navigator.mediaDevices.enumerateDevices();
        feedAudioDevices.value = all.filter(
            (d) =>
                d.kind === "audioinput" &&
                d.deviceId &&
                !["default", "communications"].includes(d.deviceId),
        );
        devices.value = all.filter(
            (d) =>
                d.kind === "videoinput" &&
                d.deviceId &&
                !["default", "communications"].includes(d.deviceId),
        );
    });
}
async function grant() {
    await run(async () => {
        const s = await navigator.mediaDevices.getUserMedia({
            video: true,
            audio: false,
        });
        s.getTracks().forEach((t) => t.stop());
        await refreshDevices();
    });
}
async function grantFeedAudio() {
    await run(async () => {
        const permission = await navigator.mediaDevices.getUserMedia({
            audio: true,
            video: false,
        });
        permission.getTracks().forEach((track) => track.stop());
        await refreshDevices();
    });
}
async function save() {
    await run(async () => {
        const row = await api("/studio/live-inputs/sources", "POST", {
            name: name.value,
            type: type.value,
            group_id: group.value || null,
            ...(type.value === "vdo" ? { receiver_url: url.value } : {}),
        });
        inputs.value.push(row);
        choose(row);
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
    emit("preview", null);
}
async function ownership() {
    if (lease) return;
    lease = await api("/studio/live-inputs/ownership", "POST", {
        client_id: client,
    });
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
            let descriptor;
            if (input.type === "camera") {
                const d = await capture.prepareDevice(
                    input.id,
                    deviceSelections.value[input.id],
                    audioSelections.value[input.id] || "",
                );
                descriptor = {
                    id: input.id,
                    type: input.type,
                    name: input.name,
                    stream: markRaw(d.stream),
                };
                statuses.value[input.id] = "connected";
            } else {
                const c = await api(
                    `/studio/live-inputs/sources/${input.id}/configuration`,
                );
                const remote = await createVdoLiveInput(c.receiver_url, {
                    changed: (value) => updateStatus(input.id, value),
                });
                remoteInputs.set(input.id, remote);
                descriptor = {
                    id: input.id,
                    type: input.type,
                    name: input.name,
                    stream: markRaw(remote.stream),
                };
                statuses.value[input.id] = "waiting";
            }
            descriptors.set(input.id, descriptor);
            prepared.value = [...new Set([...prepared.value, input.id])];
            emit("preview", descriptor);
        } catch (e) {
            await api("/studio/live-inputs/prepare", "DELETE", {
                client_id: client,
                generation: lease.generation,
                input_id: input.id,
            }).catch(() => {});
            throw e;
        }
    });
}
function isLive(id) {
    return (
        props.live?.background?.kind === "live_input" &&
        props.live.background.id === id
    );
}
async function previewInput(input) {
    if (busy.value) return;
    choose(input);
    if (prepared.value.includes(input.id)) return;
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
        prepared.value = prepared.value.filter((id) => id !== input.id);
        inputs.value = inputs.value.filter((i) => i.id !== input.id);
        delete deviceSelections.value[input.id];
        if (selectedId.value === input.id) {
            selectedId.value = "";
            emit("preview", null);
        }
    });
}
async function createGroup() {
    await run(async () => {
        const g = await api("/studio/live-inputs/groups", "POST", {
            name: newGroup.value.trim(),
        });
        groups.value.push(g);
        openGroup(g.id);
        newGroup.value = "";
    });
}
function status(value) {
    updateStatus(value.id, value.status);
    if (value.message) error.value = value.message;
}
defineExpose({ status, publish: publishPicture });
onMounted(() => {
    load();
    refreshDevices();
});
onBeforeUnmount(() => {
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
        <div class="panel-heading">
            <small>YOUR LIBRARY</small>
            <h2>Live Inputs</h2>
            <p>Live pictures · independent Main audio</p>
        </div>
        <div class="source-tools">
            <input
                v-model="search"
                aria-label="Search live input groups"
                placeholder="Search groups…"
            />
            <button @click="beginGroup" :disabled="busy || !loaded">
                Create group
            </button>
        </div>
        <div class="library-items">
            <button
                v-for="entry in shownGroups"
                :key="entry.id"
                class="source-item group-item"
                :class="{ selected: entry.id === group }"
                :aria-current="entry.id === group ? 'true' : undefined"
                :disabled="busy"
                @click="openGroup(entry.id)"
            >
                <strong>{{ entry.name }}</strong><small
                    >{{ inputsForGroup(entry.id).length }}
                    {{
                        inputsForGroup(entry.id).length === 1
                            ? "input"
                            : "inputs"
                    }}</small
                >
            </button>
            <p v-if="!shownGroups.length" class="empty">
                {{
                    search
                        ? "No matching groups."
                        : "Create your first group to organise live inputs."
                }}
            </p>
        </div>
        <p class="source-note">
            {{ prepared.length }} / {{ limit }} prepared · Preview stays private
        </p>
    </aside>
    <section v-show="active" class="editor panel live-input-editor">
        <div class="panel-heading">
            <small v-if="selectedGroup && (adding || choosingType)"
                >GROUP · {{ selectedGroup.name }}</small
            >
            <h2>
                {{
                    creatingGroup
                        ? "Create group"
                        : adding
                          ? "Add input"
                          : choosingType
                            ? "Choose input type"
                            : selectedGroup?.name || "Live Inputs"
                }}
            </h2>
            <p>
                {{
                    creatingGroup
                        ? "Name the group, then add its live inputs."
                        : "Set up your group and inputs here. Preview and Live stay on the right."
                }}
            </p>
            <button
                v-if="adding || choosingType"
                @click="openGroup()"
                :disabled="busy"
            >
                Back to {{ selectedGroup?.name || "all inputs" }}
            </button>
        </div>
        <div class="source-setup">
            <p v-if="error" role="alert" class="source-error">{{ error }}</p>
            <form
                v-if="creatingGroup"
                @submit.prevent="createGroup"
                class="group-create-form"
            >
                <label
                    >Group name<input
                        v-model="newGroup"
                        required
                        maxlength="160"
                        placeholder="e.g. Stage cameras"
                        aria-label="Group name"
                /></label>
                <p>
                    After creating the group, you can add VDO.Ninja links and
                    camera / capture card inputs to it.
                </p>
                <div class="source-actions">
                    <button :disabled="busy || !loaded || !newGroup.trim()">
                        Create and open group</button
                    ><button
                        type="button"
                        @click="openGroup()"
                        :disabled="busy"
                    >
                        Cancel
                    </button>
                </div>
            </form>
            <div v-else-if="choosingType" class="input-type-picker">
                <p>
                    Choose an input type for
                    <strong>{{ selectedGroup?.name }}</strong>.
                </p>
                <div class="source-actions">
                    <button @click="add('vdo')">VDO.Ninja link</button
                    ><button @click="add('camera')">
                        Camera / capture card
                    </button>
                </div>
            </div>
            <form v-else-if="adding" @submit.prevent="save">
                <div class="source-types">
                    <button
                        type="button"
                        :aria-pressed="type === 'vdo'"
                        @click="type = 'vdo'"
                    >
                        VDO.Ninja link</button
                    ><button
                        type="button"
                        :aria-pressed="type === 'camera'"
                        @click="type = 'camera'"
                    >
                        Camera / capture card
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
                            required
                            type="url"
                            placeholder="https://vdo.ninja/?view=…"
                            autocomplete="off"
                    /></label>
                    <p>
                        Use the view / receiver link for a single sender. The
                        sender must be running. Its audio can be monitored
                        before taking it Live.
                    </p></template
                >
                <p v-else>
                    Use a browser-visible camera or USB capture card. Choose the
                    exact device after saving. Device selection stays on this
                    computer; choose a specific feed audio input if needed.
                </p>
                <button :disabled="busy || !loaded || !name.trim()">
                    Save source
                </button>
            </form>
            <template v-else-if="selectedGroup">
                <div class="group-editor-heading">
                    <h3>
                        {{
                            groupInputs.length
                                ? `${groupInputs.length} input${groupInputs.length === 1 ? "" : "s"}`
                                : "No inputs yet"
                        }}
                    </h3>
                    <button
                        v-if="!selectedGroup.legacy"
                        @click="beginInput"
                        :disabled="busy || !loaded"
                    >
                        Add input
                    </button>
                </div>
                <p v-if="selectedGroup.legacy">
                    These existing inputs have no group. Create or select a
                    named group to add new inputs.
                </p>
                <p v-if="!groupInputs.length">
                    Add the first VDO.Ninja link or camera / capture card input
                    to {{ selectedGroup.name }}.
                </p>
                <article
                    v-for="input in groupInputs"
                    :key="input.id"
                    class="input-card"
                    :class="{ selected: input.id === selectedId }"
                    :aria-label="input.name"
                >
                    <header class="input-card-heading">
                        <div>
                            <h4>{{ input.name }}</h4>
                            <small>{{
                                input.type === "vdo"
                                    ? "VDO.Ninja"
                                    : "Camera / capture card"
                            }}</small>
                        </div>
                        <span class="source-status" role="status">{{
                            isLive(input.id)
                                ? "Live"
                                : statuses[input.id] || "Not connected"
                        }}</span>
                    </header>
                    <template v-if="input.type === 'camera'">
                        <label
                            >Camera / capture card<select
                                v-model="deviceSelections[input.id]"
                                :aria-label="`Camera or capture card for ${input.name}`"
                                :disabled="busy || prepared.includes(input.id)"
                            >
                                <option :value="undefined">
                                    Choose a specific device
                                </option>
                                <option
                                    v-for="d in devices"
                                    :key="d.deviceId"
                                    :value="d.deviceId"
                                >
                                    {{ d.label || "Camera / capture device" }}
                                </option>
                            </select></label
                        >
                        <label
                            >Feed audio input<select
                                v-model="audioSelections[input.id]"
                                :aria-label="`Feed audio input for ${input.name}`"
                                :disabled="busy || prepared.includes(input.id)"
                            >
                                <option value="">No feed audio</option>
                                <option
                                    v-for="device in feedAudioDevices"
                                    :key="device.deviceId"
                                    :value="device.deviceId"
                                >
                                    {{ device.label || "Audio input" }}
                                </option>
                            </select></label
                        >
                        <button
                            type="button"
                            @click="grantFeedAudio"
                            :disabled="busy"
                        >
                            Allow audio access / refresh inputs
                        </button>
                        <button type="button" @click="grant" :disabled="busy">
                            Allow camera access / refresh devices
                        </button>
                    </template>
                    <p v-else class="input-help">
                        Preview connects to the saved receiver link. Keep its
                        sender running.
                    </p>
                    <div class="source-actions">
                        <button
                            type="button"
                            @click="previewInput(input)"
                            :disabled="
                                busy ||
                                (input.type === 'camera' &&
                                    !prepared.includes(input.id) &&
                                    !deviceSelections[input.id])
                            "
                            :aria-pressed="input.id === selectedId"
                        >
                            Preview
                        </button>
                        <button
                            v-if="prepared.includes(input.id)"
                            type="button"
                            @click="disconnect(input.id)"
                            :disabled="busy || isLive(input.id)"
                            :title="
                                isLive(input.id)
                                    ? 'Stop BG or replace this Live source first'
                                    : undefined
                            "
                        >
                            Disconnect
                        </button>
                        <button
                            type="button"
                            @click="remove(input)"
                            :disabled="busy || isLive(input.id)"
                        >
                            Delete source
                        </button>
                    </div>
                </article>
                <p v-if="groupInputs.length" class="input-help">
                    Preview is private. Use Send Live when the selected input is
                    ready. Feed audio goes with the picture when sent Live. Main
                    stays independent.
                </p>
            </template>
            <template v-else>
                <h3>Choose a group</h3>
                <p>
                    Select a group from the library on the left to view its
                    inputs, or create a new group.
                </p>
                <button
                    v-if="!groups.length"
                    @click="beginGroup"
                    :disabled="busy || !loaded"
                >
                    Create your first group
                </button>
            </template>
            <div
                v-if="!creatingGroup && !choosingType && !adding"
                class="delivery-status"
                role="status"
            >
                <strong>{{
                    deliveryReady
                        ? "Live picture delivery available"
                        : "Live picture delivery not configured"
                }}</strong>
                <p>
                    {{
                        deliveryReady
                            ? "Connect a source, wait for Ready in Preview, then use Send Live. Its picture becomes the background beneath graphics. Main audio stays independent. If interrupted, reconnect and send it Live again."
                            : "Configure the picture delivery service before using Send Live. Source setup and Preview remain available."
                    }}
                </p>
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
label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    font-size: 13px;
}
input,
select {
    padding: 9px;
    border: 1px solid var(--ui-border);
    border-radius: 6px;
    background: var(--ui-control);
    color: var(--ui-ink);
    width: 100%;
}
button {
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
.source-types,
.source-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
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
    text-transform: capitalize;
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
.group-editor-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.input-type-picker {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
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
    border-color: var(--ui-lime);
    background: var(--ui-inset);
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
    .source-actions button,
    .source-types button,
    .source-setup form button,
    .live-input-editor .panel-heading > button,
    .library > button {
        min-height: var(--cuepath-button-touch-size, 44px);
    }
}
</style>
