<script setup>
import { ref, computed, onBeforeUnmount } from "vue";
import { Link } from "@inertiajs/vue3";
import { Room, createLocalTracks, Track, RoomEvent } from "livekit-client";
import ConnectShell from "../Components/ConnectShell.vue";
import ConnectPlayer from "../Components/ConnectPlayer.vue";
import { api } from "../lib/api";
const props = defineProps({ community: Object, meeting: Object });
const meeting = ref(props.meeting),
    participants = ref([]),
    self = ref(null),
    joined = ref(false),
    busy = ref(false),
    error = ref(""),
    camera = ref(false),
    preview = ref(null),
    mediaConfigured = ref(false),
    localReady = ref(false),
    micMuted = ref(false);
const connectionId = crypto.randomUUID(),
    base = `/connect/meetings/${props.meeting.id}`;
let timer = null,
    heartbeat = null,
    room = null,
    tracks = [],
    lastState = "",
    disposed = false;
const labels = {
    watching: "Watching",
    requested: "Hand raised",
    approved: "Please wait. You are not live yet.",
    ready: "Ready — waiting for the studio",
    take_pending: "Please wait. You are not live yet.",
    on_air: "You are live now",
    unavailable: "Programme unavailable — you are not confirmed live",
    disconnected: "Disconnected",
    removed: "Removed",
};
const live = computed(() => self.value?.status === "on_air");
const status = computed(
    () => labels[self.value?.status] || "Join the Meeting to watch",
);
async function run(action) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    try {
        await action();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
async function stopDevices() {
    const old = room;
    room = null;
    for (const track of tracks) track.stop();
    tracks = [];
    if (preview.value) preview.value.srcObject = null;
    localReady.value = false;
    micMuted.value = false;
    await old?.disconnect();
}
async function refresh() {
    try {
        const data = await api(`${base}/state`);
        if (disposed) return;
        meeting.value = data.meeting;
        participants.value = data.participants;
        mediaConfigured.value = data.media_configured;
        const next = data.self?.status || "";
        if (
            next === "approved" &&
            ["ready", "take_pending"].includes(lastState)
        )
            await stopDevices();
        if (lastState === "on_air" && next !== "on_air") {
            window.speechSynthesis?.cancel();
            await stopDevices();
        }
        if (
            ["watching", "unavailable", "disconnected", "removed"].includes(
                next,
            ) &&
            tracks.length
        )
            await stopDevices();
        self.value = data.self;
        if (
            next === "approved" &&
            lastState !== "approved" &&
            "speechSynthesis" in window
        ) {
            speechSynthesis.cancel();
            speechSynthesis.speak(
                new SpeechSynthesisUtterance(
                    "Please wait. You are not live yet.",
                ),
            );
        }
        if (next === "on_air" && lastState !== "on_air") {
            if ("speechSynthesis" in window) {
                speechSynthesis.cancel();
                speechSynthesis.speak(
                    new SpeechSynthesisUtterance("You are live now"),
                );
            }
        }
        lastState = next;
        if (meeting.value.status !== "active" || !data.self) {
            joined.value = false;
            await stopDevices();
            clearInterval(heartbeat);
        }
    } catch (e) {
        if (!disposed) {
            error.value = e.message;
            await stopDevices();
        }
    }
}
async function join() {
    await run(async () => {
        await api(`${base}/join`, "POST", { connection_id: connectionId });
        joined.value = true;
        await refresh();
        heartbeat = setInterval(async () => {
            try {
                await api(`${base}/heartbeat`, "POST", {
                    connection_id: connectionId,
                });
            } catch (e) {
                error.value = e.message;
                joined.value = false;
                await stopDevices();
                clearInterval(heartbeat);
            }
        }, 10000);
        timer = setInterval(refresh, 2500);
    });
}
async function requestHand() {
    await run(async () => {
        await api(`${base}/hand`, "POST", {
            connection_id: connectionId,
            camera: camera.value,
        });
        await refresh();
    });
}
async function enableDevices() {
    await run(async () => {
        if (!navigator.mediaDevices?.getUserMedia)
            throw new Error(
                "Camera and microphone need a secure browser connection.",
            );
        const credentials = await api(`${base}/credentials`, "POST", {
            capability: "contribution",
            connection_id: connectionId,
        });
        try {
            tracks = await createLocalTracks({
                audio: true,
                video: !!self.value.camera_requested,
            });
            room = new Room();
            room.on(RoomEvent.Disconnected, () => {
                if (room) {
                    error.value =
                        "Device connection interrupted. Prepare again before going live.";
                    stopDevices();
                }
            });
            await room.connect(credentials.url, credentials.token, {
                autoSubscribe: false,
            });
            for (const track of tracks) {
                track.mediaStreamTrack.addEventListener("ended", () => {
                    stopDevices();
                    api(`${base}/withdraw`, "POST", {
                        connection_id: connectionId,
                    }).catch(() => {});
                });
                await room.localParticipant.publishTrack(track);
            }
            const video = tracks.find(
                (track) => track.kind === Track.Kind.Video,
            );
            if (video && preview.value) {
                preview.value.srcObject = new MediaStream([
                    video.mediaStreamTrack,
                ]);
                await preview.value.play();
            }
            await api(`${base}/ready`, "POST", {
                connection_id: connectionId,
                consent: true,
            });
            localReady.value = true;
            await refresh();
        } catch (e) {
            await stopDevices();
            throw e;
        }
    });
}
async function withdraw() {
    await stopDevices();
    await run(async () => {
        await api(`${base}/withdraw`, "POST", { connection_id: connectionId });
        await refresh();
    });
}
async function leave() {
    await stopDevices();
    await run(async () => {
        await api(`${base}/leave`, "POST", { connection_id: connectionId });
        joined.value = false;
        self.value = null;
        clearInterval(timer);
        clearInterval(heartbeat);
    });
}
async function toggleMic() {
    const track = tracks.find((track) => track.kind === Track.Kind.Audio);
    if (track) {
        if (micMuted.value) await track.unmute();
        else await track.mute();
        micMuted.value = !micMuted.value;
    }
}
onBeforeUnmount(() => {
    disposed = true;
    clearInterval(timer);
    clearInterval(heartbeat);
    stopDevices();
    if (joined.value)
        api(`${base}/leave`, "POST", { connection_id: connectionId }).catch(
            () => {},
        );
});
</script>
<template>
    <ConnectShell :title="meeting.title"
        ><Link :href="community.url" class="connect-link"
            >← {{ community.name }}</Link
        >
        <div class="connect-hero" style="margin-top: 25px">
            <p class="connect-eyebrow">Community Meeting</p>
            <h1>{{ meeting.title }}</h1>
        </div>
        <p v-if="error" class="connect-alert error" role="alert">{{ error }}</p>
        <div class="connect-columns">
            <section>
                <div class="connect-screen">
                    <ConnectPlayer
                        v-if="joined && meeting.media_ready"
                        :endpoint="`${base}/credentials`"
                        :connection-id="connectionId"
                        :refresh-key="live ? 'return' : 'audience'"
                    />
                    <div v-else class="connect-placeholder">
                        <h2>
                            {{
                                joined
                                    ? "Waiting for the Programme"
                                    : meeting.status === "active"
                                      ? "You’re invited to join."
                                      : "This Meeting is not open."
                            }}
                        </h2>
                        <p>
                            {{
                                joined
                                    ? "The studio Programme will appear here when it is available."
                                    : "Join to watch and listen. Your camera and microphone stay off."
                            }}
                        </p>
                        <button
                            v-if="!joined && meeting.status === 'active'"
                            class="connect-button lime"
                            :disabled="busy"
                            @click="join"
                        >
                            Join and enable sound
                        </button>
                    </div>
                </div>
                <div class="connect-screen-status">
                    <span
                        class="connect-status"
                        role="status"
                        aria-live="polite"
                        >{{ status }}</span><button
                        v-if="joined"
                        class="connect-button"
                        :disabled="busy"
                        @click="leave"
                    >
                        Leave Meeting
                    </button>
                </div>
                <section v-if="joined" class="connect-card">
                    <h2>Share your voice</h2>
                    <p v-if="!mediaConfigured" class="connect-alert">
                        Live contributions are not available yet. You can still
                        raise your hand; the organiser will see your request.
                    </p>
                    <template v-if="self?.status === 'watching'"
                        ><p class="connect-muted">
                            Raise your hand to request a turn. The studio
                            decides when an approved contribution goes Live.
                        </p>
                        <div class="connect-choices">
                            <label
                                ><input
                                    v-model="camera"
                                    type="radio"
                                    :value="false"
                                />Microphone only</label
                            ><label
                                ><input
                                    v-model="camera"
                                    type="radio"
                                    :value="true"
                                />Microphone and camera</label
                            >
                        </div>
                        <button
                            class="connect-button primary"
                            style="margin-top: 20px"
                            :disabled="busy"
                            @click="requestHand"
                        >
                            Raise hand
                        </button></template
                    >
                    <template v-else
                        ><p class="connect-muted">{{ status }}</p>
                        <p
                            v-if="self?.status === 'approved'"
                            class="connect-muted"
                        >
                            Enable your devices when you are ready. Your tracks
                            are private to the studio during preparation. Use
                            headphones.
                        </p>
                        <video
                            ref="preview"
                            v-show="localReady && self?.camera_requested"
                            class="connect-device-preview"
                            muted
                            playsinline
                            aria-label="Muted local camera preview — not proof of being live"
                        ></video>
                        <div class="connect-actions">
                            <button
                                v-if="self?.status === 'approved'"
                                class="connect-button primary"
                                :disabled="busy || !mediaConfigured"
                                @click="enableDevices"
                            >
                                Enable devices and prepare</button
                            ><button
                                v-if="localReady"
                                class="connect-button"
                                @click="toggleMic"
                            >
                                {{
                                    micMuted
                                        ? "Unmute my microphone"
                                        : "Mute my microphone"
                                }}</button
                            ><button
                                class="connect-button danger"
                                :disabled="busy"
                                @click="withdraw"
                            >
                                {{
                                    live ? "Stop speaking" : "Withdraw request"
                                }}
                            </button>
                        </div></template
                    >
                </section>
            </section>
            <aside class="connect-card">
                <div class="connect-toolbar">
                    <h2>Participants</h2>
                    <span class="connect-pill"
                        >{{ participants.length }} /
                        {{ meeting.capacity }}</span
                    >
                </div>
                <ul v-if="participants.length" class="connect-list">
                    <li
                        v-for="participant in participants"
                        :key="participant.id"
                    >
                        <div>
                            {{ participant.name
                            }}<small>{{
                                labels[participant.status] || participant.status
                            }}</small>
                        </div>
                        <span
                            v-if="participant.status === 'on_air'"
                            class="connect-pill live"
                            >Live</span
                        >
                    </li>
                </ul>
                <p v-else class="connect-muted">Join to see who is here.</p>
            </aside>
        </div></ConnectShell
    >
</template>
