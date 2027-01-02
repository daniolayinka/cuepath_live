import { reactive, ref, watch, onBeforeUnmount, onMounted } from "vue";
import { api } from "./api";
import { createStudioAudio } from "./studio-audio";

// Only this owner captures a device. Receivers get the post-mute Programme
// branch; transcription and Main Listen borrow the private, pre-mute input.
export function useStudioAudio(live, changed, audible) {
    const state = reactive({}),
        devices = ref([]),
        outputDevices = ref([]),
        monitorOutput = ref(""),
        error = ref(""),
        busy = ref(false);
    const mixer = createStudioAudio(state);
    const client = crypto.randomUUID();
    let sequence = 0;
    let room,
        generation,
        expires = 0,
        heartbeat,
        expiry,
        observation,
        lastObservation = "",
        disposed = false;
    const lease = () => ({ client_id: client, generation });
    function apply() {
        const a = live.value?.audio || {};
        mixer.setProgrammeSource((a.main_sent || a.projector_sent) ? "main" : "none");
        mixer.setChannelGain(
            "main",
            (a.main_gain ?? 1) * (a.ducking ? (a.duck_level ?? 0.25) : 1),
        );
        mixer.setChannelMuted("main", !!a.main_muted);
        mixer.setProgrammeGain(a.programme_gain ?? 1);
        mixer.setProgrammeMuted(!!a.programme_muted);
    }
    function stopDelivery() {
        state.mainPublishing = false;
        clearInterval(heartbeat);
        clearTimeout(expiry);
        generation = null;
        const previous = room;
        room = null;
        previous?.disconnect();
    }
    function localStop() {
        stopDelivery();
        mixer.stopMain();
        if (audible.value === "main") audible.value = "";
    }
    function accept(payload) {
        if (payload.revision < (live.value?.revision ?? 0)) return;
        changed(payload);
        if (!generation) return;
        const a = payload.audio;
        if (a?.main_generation !== generation) {
            stopDelivery();
            error.value =
                "Main moved to another Studio tab. Reconnect explicitly.";
            return;
        }
        expires = a.main_expires_at;
        clearTimeout(expiry);
        expiry = setTimeout(
            () => {
                stopDelivery();
                error.value = "Main connection expired. Reconnect explicitly.";
            },
            Math.max(0, expires - Date.now()),
        );
    }
    async function refreshDevices() {
        const all = await navigator.mediaDevices.enumerateDevices();
        outputDevices.value = all.filter(
            (d) => d.kind === "audiooutput" && d.deviceId,
        );
        devices.value = all.filter(
            (d) =>
                d.kind === "audioinput" &&
                !["default", "communications"].includes(d.deviceId) &&
                d.deviceId,
        );
    }
    async function allowDevices() {
        error.value = "";
        try {
            // Explicit permission action only. This temporary grant is never published.
            const permission = await navigator.mediaDevices.getUserMedia({
                audio: true,
                video: false,
            });
            permission.getTracks().forEach((t) => t.stop());
            await refreshDevices();
        } catch {
            error.value =
                "Allow microphone access to list sound cards and microphones.";
        }
    }
    async function disconnect() {
        const previous = generation ? lease() : null;
        localStop();
        if (previous)
            try {
                changed(await api("/studio/audio/main", "DELETE", previous));
            } catch (e) {
                error.value = e.message;
            }
    }
    async function connect(deviceId, processing = "mixer") {
        if (busy.value || disposed) return;
        busy.value = true;
        error.value = "";
        try {
            await mixer.selectMain(deviceId, processing);
        } catch (e) {
            error.value = e.message;
            return;
        } finally {
            busy.value = false;
        }
        const audio = live.value?.audio;
        if ((audio?.main_sent || audio?.projector_sent) && !audio.main_reserved && !audio.main_active) {
            await publishMain();
        }
    }
    async function stopPublication() {
        const previous = generation ? lease() : null;
        stopDelivery();
        if (previous) {
            try {
                changed(await api("/studio/audio/main", "DELETE", previous));
            } catch (e) {
                error.value = e.message;
            }
        }
    }
    async function publishMain(takeover = false) {
        if (
            busy.value ||
            disposed ||
            generation ||
            state.mainStatus !== "ready"
        )
            return;
        busy.value = true;
        error.value = "";
        try {
            const result = await api("/studio/audio/main", "POST", {
                client_id: client,
                takeover,
            });
            if (disposed) return;
            generation = result.generation;
            sequence = 0;
            if (observation)
                observation = {
                    ...observation,
                    observation_sequence: ++sequence,
                };
            lastObservation = "";
            accept(result.live);
            apply();
            if (!generation || disposed) return;
            const { Room, RoomEvent, Track } = await import("livekit-client");
            const current = generation,
                next = new Room();
            room = next;
            next.on(RoomEvent.Disconnected, () => {
                if (current === generation) {
                    stopDelivery();
                    error.value =
                        "Main delivery disconnected. Reconnect explicitly.";
                }
            });
            await next.connect(
                result.credentials.url,
                result.credentials.token,
                { autoSubscribe: false },
            );
            if (generation !== current || disposed) {
                await next.disconnect();
                return;
            }
            await next.localParticipant.publishTrack(
                mixer.getProgrammeStream().getAudioTracks()[0].clone(),
                {
                    name: "Main",
                    source: Track.Source.Microphone,
                    dtx: false,
                    stopMicTrackOnMute: false,
                },
            );
            if (generation !== current) return;
            accept(await api("/studio/audio/main/confirm", "POST", lease()));
            state.mainPublishing = true;
            heartbeat = setInterval(async () => {
                if (!generation) return;
                try {
                    accept(
                        await api("/studio/audio/main", "PATCH", {
                            ...lease(),
                            ...observation,
                        }),
                    );
                } catch (e) {
                    if (e.status === 409 || e.status === 403) stopDelivery();
                    error.value = e.message;
                }
            }, 15000);
            lastObservation = "";
            if (observation) observe(observation);
        } catch (e) {
            error.value = e.message;
            await stopPublication();
        } finally {
            busy.value = false;
        }
    }
    async function settings(data) {
        try {
            error.value = "";
            changed(await api("/studio/audio", "PATCH", data));
        } catch (e) {
            error.value = e.message;
        }
    }
    async function observe(value) {
        const different =
            JSON.stringify(value) !==
            JSON.stringify(
                observation && {
                    playback_id: observation.playback_id,
                    status: observation.status,
                },
            );
        if (different)
            observation = { ...value, observation_sequence: ++sequence };
        if (!generation || busy.value || !live.value?.audio?.main_active)
            return;
        const key = JSON.stringify(observation);
        if (lastObservation === key) return;
        lastObservation = key;
        try {
            accept(
                await api("/studio/audio/clip-state", "POST", {
                    ...lease(),
                    ...observation,
                }),
            );
        } catch (e) {
            lastObservation = "";
            if (e.status === 409) localStop();
            error.value = e.message;
        }
    }
    watch(
        () => live.value?.audio,
        (a) => {
            apply();
            if (generation && a?.main_generation !== generation) stopDelivery();
        },
        { deep: true, immediate: true },
    );
    watch(
        () => !!(live.value?.audio?.main_sent || live.value?.audio?.projector_sent),
        async (sent) => {
            if (sent) await publishMain();
            else await stopPublication();
        },
    );
    let outputObserver;
    async function applyOutput() {
        const nodes = document.querySelectorAll(
            ".monitor-column audio, .monitor-column video",
        );
        for (const node of nodes) {
            if (node.setSinkId) {
                if (node.sinkId !== monitorOutput.value)
                    await node.setSinkId(monitorOutput.value);
            } else if (monitorOutput.value)
                throw Error(
                    "This browser cannot select a monitoring speaker. Use the system output device.",
                );
        }
    }
    async function setMonitorOutput(value) {
        try {
            await mixer.setListenOutput(value);
            monitorOutput.value = value;
            await applyOutput();
        } catch (e) {
            error.value = e.message;
        }
    }
    onMounted(() => {
        const root = document.querySelector(".monitor-column");
        if (!root) return;
        outputObserver = new MutationObserver(() =>
            applyOutput().catch((e) => (error.value = e.message)),
        );
        outputObserver.observe(root, { childList: true, subtree: true });
    });
    watch(audible, async (value) => {
        try {
            await mixer.listenTo(value === "main" ? "main" : "off");
        } catch (e) {
            error.value = e.message;
            audible.value = "";
        }
    });
    watch(
        () => state.mainStatus,
        (value) => {
            if (value === "unavailable" && generation) {
                error.value = state.error;
                disconnect();
            }
        },
    );
    onBeforeUnmount(() => {
        disposed = true;
        outputObserver?.disconnect();
        disconnect();
        mixer.dispose();
    });
    return {
        state,
        devices,
        outputDevices,
        monitorOutput,
        setMonitorOutput,
        error,
        busy,
        refreshDevices,
        allowDevices,
        connect,
        disconnect,
        settings,
        takeoverMain: () => publishMain(true),
        observe,
        borrowMain: () => mixer.borrowMain(),
    };
}
