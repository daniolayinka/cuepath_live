<script setup>
import { ref, onMounted, onBeforeUnmount } from "vue";
import ConnectPlayer from "./ConnectPlayer.vue";
import { api } from "../lib/api";
const emit = defineEmits(["prepare"]);
const listen = ref(false);
const source = ref(null),
    participants = ref([]),
    selected = ref(null),
    error = ref(""),
    commands = ref([]),
    busy = ref(false);
let timer,
    disposed = false;
async function refresh() {
    try {
        const data = await api("/studio/connect/source");
        if (disposed) return;
        source.value = data;
        if (data.meeting) {
            const state = await api(
                `/connect/meetings/${data.meeting.id}/state`,
            );
            if (disposed) return;
            participants.value = state.participants;
            commands.value = state.commands || [];
            if (
                selected.value &&
                !participants.value.some(
                    (p) => p.id === selected.value && p.status === "ready",
                )
            ) {
                selected.value = null;
                emit("prepare", null);
            }
        }
    } catch (e) {
        if (!disposed) error.value = e.message;
    }
}
function prepare(participant) {
    selected.value = participant.id;
    emit("prepare", { meeting: source.value.meeting, participant });
}
async function publish(composition = {}) {
    if (!selected.value || !source.value?.meeting) return;
    busy.value = true;
    error.value = "";
    try {
        await api(
            `/studio/connect/meetings/${source.value.meeting.id}/production`,
            "POST",
            {
                command_id: crypto.randomUUID(),
                expected_revision: source.value.meeting.revision,
                action: "take",
                participation_id: selected.value,
                ...composition,
            },
        );
        selected.value = null;
        emit("prepare", null);
        await refresh();
    } catch (e) {
        error.value = e.message;
        throw e;
    } finally {
        busy.value = false;
    }
}
async function offAir() {
    if (!source.value?.meeting) return;
    busy.value = true;
    error.value = "";
    try {
        await api(
            `/studio/connect/meetings/${source.value.meeting.id}/production`,
            "POST",
            {
                command_id: crypto.randomUUID(),
                expected_revision: source.value.meeting.revision,
                action: "off_air",
            },
        );
        await refresh();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
onMounted(() => {
    refresh();
    timer = setInterval(refresh, 2500);
});
onBeforeUnmount(() => {
    disposed = true;
    clearInterval(timer);
});
defineExpose({ publish });
</script>
<template>
    <section class="connect-studio-panel">
        <div class="connect-studio-heading">
            <strong>Community Feed</strong
            ><a href="/studio/connect" target="_blank" rel="noopener"
                >Manage Community ↗</a
            >
        </div>
        <p v-if="error" role="alert">{{ error }}</p>
        <template v-if="source?.community"
            ><p>
                {{ source.community.name }} ·
                {{ source.meeting?.title || "No active Meeting" }}
            </p>
            <p
                v-if="
                    source.meeting &&
                    source.meeting.studio_user_id !== source.user_id
                "
            >
                This Meeting is bound to another team member’s studio output.
            </p>
            <p v-if="source.meeting && !source.meeting.media_ready">
                Programme media is unavailable. Contributions cannot be sent
                Live.
            </p>
            <div
                v-for="participant in participants.filter((p) =>
                    ['ready', 'on_air', 'take_pending'].includes(p.status),
                )"
                :key="participant.id"
                class="connect-studio-person"
            >
                <span
                    >{{ participant.name }} ·
                    {{ participant.status.replaceAll("_", " ") }}</span
                ><button
                    v-if="participant.status === 'ready'"
                    :disabled="
                        busy ||
                        !source.meeting.media_ready ||
                        source.meeting.studio_user_id !== source.user_id
                    "
                    :aria-pressed="selected === participant.id"
                    @click="prepare(participant)"
                >
                    {{
                        selected === participant.id
                            ? "Prepared in Preview"
                            : "Preview"
                    }}
                </button>
            </div>
            <div
                v-if="selected"
                style="height: 180px; background: #0b1424; margin-top: 14px"
            >
                <ConnectPlayer
                    :endpoint="`/connect/meetings/${source.meeting.id}/credentials`"
                    capability="monitor"
                    :filter-identity="
                        participants.find((p) => p.id === selected)
                            ?.media_identity
                    "
                    :refresh-key="selected"
                    :quiet="!listen"
                />
            </div>
            <button v-if="selected" @click="listen = !listen">
                {{ listen ? "Stop Preview listening" : "Listen to Preview" }}
            </button>
            <p v-if="selected">
                Prepared in Preview. Use the existing Send Live button when
                ready.
            </p>
            <button
                v-if="
                    participants.some((p) =>
                        ['on_air', 'take_pending'].includes(p.status),
                    )
                "
                :disabled="busy"
                @click="offAir"
            >
                Take Community Feed off air
            </button>
            <p
                v-for="command in commands.filter(
                    (c) => c.status === 'pending',
                )"
                :key="command.id"
            >
                Waiting for confirmed Programme inclusion…
                {{ command.failure || "" }}
            </p></template
        >
        <p v-else>
            Open Community management to create or manage your Community.
        </p>
    </section>
</template>
<style scoped>
.connect-studio-panel {
    margin: 16px 20px 16px 76px;
    padding: 16px;
    border: 1px solid var(--ui-border, #cbd5e1);
    border-left: 3px solid #9db202;
    border-radius: 8px;
    font-size: 12px;
}
.connect-studio-heading {
    display: flex;
    justify-content: space-between;
    gap: 12px;
}
.connect-studio-heading a {
    color: inherit;
    text-decoration: underline;
}
.connect-studio-panel p {
    margin: 10px 0;
    color: var(--ui-muted, #64748b);
}
.connect-studio-person {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 0;
    gap: 12px;
}
.connect-studio-panel button {
    border: 1px solid var(--ui-border, #cbd5e1);
    padding: 6px 10px;
    border-radius: 5px;
    cursor: pointer;
    background: var(--ui-panel, #fff);
    color: inherit;
}
.connect-studio-panel button:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}
</style>
