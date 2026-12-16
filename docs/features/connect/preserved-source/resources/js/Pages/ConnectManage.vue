<script setup>
import { ref, onMounted, onBeforeUnmount } from "vue";
import { Link, router } from "@inertiajs/vue3";
import ConnectShell from "../Components/ConnectShell.vue";
import { api } from "../lib/api";
const props = defineProps({ community: Object });
const notice = ref("");
async function copyInvite() {
    try {
        await navigator.clipboard.writeText(
            new URL(props.community.url, location.origin).href,
        );
        notice.value = "Community link copied.";
    } catch {
        notice.value = new URL(props.community.url, location.origin).href;
    }
}
const name = ref(""),
    slug = ref(""),
    description = ref(""),
    title = ref(""),
    scheduled = ref(""),
    members = ref([]),
    pagination = ref(null),
    meetings = ref([]),
    active = ref(null),
    participants = ref([]),
    busy = ref(false),
    error = ref(""),
    mediaConfigured = ref(false);
let timer = null,
    disposed = false;
async function run(action) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    try {
        await action();
        await refresh();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
async function refresh(page = 1) {
    if (!props.community) return;
    try {
        const data = await api(
            `/studio/connect/communities/${props.community.id}/state?page=${page}`,
        );
        if (disposed) return;
        members.value = data.members.data;
        pagination.value = data.members;
        meetings.value = data.meetings;
        active.value = data.meetings.find((m) => m.status === "active") || null;
        mediaConfigured.value = data.media_configured;
        if (active.value) {
            const state = await api(
                `/connect/meetings/${active.value.id}/state`,
            );
            if (!disposed) participants.value = state.participants;
        } else participants.value = [];
    } catch (e) {
        if (!disposed) error.value = e.message;
    }
}
async function create() {
    await run(async () => {
        await api("/studio/connect/communities", "POST", {
            name: name.value,
            slug: slug.value,
            description: description.value,
        });
        router.reload();
    });
}
async function createMeeting() {
    await run(async () => {
        await api(
            `/studio/connect/communities/${props.community.id}/meetings`,
            "POST",
            {
                title: title.value,
                scheduled_at: scheduled.value
                    ? new Date(scheduled.value).toISOString()
                    : null,
            },
        );
        title.value = "";
        scheduled.value = "";
    });
}
function start(meeting) {
    run(() => api(`/studio/connect/meetings/${meeting.id}/start`, "POST"));
}
function end(meeting) {
    if (confirm("End this Meeting for everyone?"))
        run(() =>
            api(`/studio/connect/meetings/${meeting.id}/end`, "POST", {
                command_id: crypto.randomUUID(),
                expected_revision: meeting.revision,
            }),
        );
}
function decide(participant, action) {
    run(() =>
        api(
            `/studio/connect/meetings/${active.value.id}/requests/${participant.id}`,
            "POST",
            { action },
        ),
    );
}
function membership(member) {
    if (
        confirm(
            `${member.status === "active" ? "Suspend" : "Restore"} this Community membership?`,
        )
    )
        run(() =>
            api(
                `/studio/connect/communities/${props.community.id}/members/${member.id}`,
                "PATCH",
                { status: member.status === "active" ? "suspended" : "active" },
            ),
        );
}
onMounted(() => {
    refresh();
    timer = setInterval(
        () => refresh(pagination.value?.current_page || 1),
        5000,
    );
});
onBeforeUnmount(() => {
    disposed = true;
    clearInterval(timer);
});
</script>
<template>
    <ConnectShell title="Community management" management
        ><div class="connect-hero">
            <p class="connect-eyebrow">Workspace · Community management</p>
            <h1>{{ community?.name || "Create your Community" }}</h1>
            <p class="connect-muted">
                Bring your Community together. Manage membership, prepare
                Meetings and coordinate participation.
            </p>
        </div>
        <p v-if="error" class="connect-alert error" role="alert">{{ error }}</p>
        <form
            v-if="!community"
            class="connect-card connect-form"
            @submit.prevent="create"
        >
            <label class="connect-field"
                >Community name<input
                    v-model="name"
                    required
                    maxlength="100"
                    @input="
                        slug = name
                            .toLowerCase()
                            .replace(/[^a-z0-9]+/g, '-')
                            .replace(/^-|-$/g, '')
                    " /></label
            ><label class="connect-field"
                >Community link name<input
                    v-model="slug"
                    required
                    pattern="[a-z0-9]+(-[a-z0-9]+)*"
                    maxlength="120"
                /><small
                    >Use lowercase letters, numbers and hyphens.</small
                ></label
            ><label class="connect-field"
                >About your Community<textarea
                    v-model="description"
                    maxlength="1000"
                ></textarea></label
            ><button class="connect-button primary" :disabled="busy">
                Create Community
            </button>
        </form>
        <template v-else
            ><div class="connect-toolbar">
                <Link :href="community.url" class="connect-button"
                    >Open member view</Link
                ><span class="connect-pill">One stable Community Feed</span>
            </div>
            <p v-if="!mediaConfigured" class="connect-alert">
                Live media is not configured. You can manage your Community and
                test Meeting participation; the Programme and contribution
                controls remain unavailable.
            </p>
            <div class="connect-columns">
                <div class="connect-stack">
                    <section class="connect-card">
                        <div class="connect-toolbar"><h2>Meetings</h2></div>
                        <ul class="connect-list">
                            <li v-for="meeting in meetings" :key="meeting.id">
                                <div>
                                    <h3>{{ meeting.title }}</h3>
                                    <span
                                        class="connect-pill"
                                        :class="{
                                            ready: meeting.status === 'active',
                                        }"
                                        >{{
                                            meeting.status === "active"
                                                ? "Open"
                                                : meeting.status
                                        }}</span><small
                                        v-if="meeting.scheduled_at"
                                        >{{
                                            new Date(
                                                meeting.scheduled_at,
                                            ).toLocaleString()
                                        }}</small
                                    >
                                </div>
                                <div class="connect-actions" style="margin: 0">
                                    <button
                                        v-if="meeting.status === 'scheduled'"
                                        class="connect-button primary"
                                        :disabled="busy || !!active"
                                        @click="start(meeting)"
                                    >
                                        Start Meeting</button
                                    ><button
                                        v-if="meeting.status === 'active'"
                                        class="connect-button danger"
                                        :disabled="busy"
                                        @click="end(meeting)"
                                    >
                                        End Meeting
                                    </button>
                                </div>
                            </li>
                        </ul>
                        <p v-if="!meetings.length" class="connect-muted">
                            Prepare the first Meeting below.
                        </p>
                        <form
                            style="margin-top: 25px"
                            @submit.prevent="createMeeting"
                        >
                            <label class="connect-field"
                                >Meeting title<input
                                    v-model="title"
                                    required
                                    maxlength="160"
                                    placeholder="What’s bringing everyone together?" /></label
                            ><label class="connect-field"
                                >Scheduled time (optional)<input
                                    v-model="scheduled"
                                    type="datetime-local" /></label
                            ><button class="connect-button" :disabled="busy">
                                Create Meeting
                            </button>
                        </form>
                    </section>
                    <section class="connect-card">
                        <div class="connect-toolbar">
                            <h2>Members</h2>
                            <span class="connect-pill">{{
                                pagination?.total || 0
                            }}</span>
                        </div>
                        <p class="connect-muted">
                            Community members join immediately. Their membership
                            does not grant workspace access.
                        </p>
                        <div class="connect-table-wrap">
                            <table class="connect-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Status</th>
                                        <th>Membership</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="member in members"
                                        :key="member.id"
                                    >
                                        <td>
                                            {{ member.name
                                            }}<small
                                                style="
                                                    display: block;
                                                    color: #758198;
                                                "
                                                >{{ member.email }}</small
                                            >
                                        </td>
                                        <td>{{ member.status }}</td>
                                        <td>
                                            <button
                                                class="connect-button"
                                                :disabled="busy"
                                                @click="membership(member)"
                                            >
                                                {{
                                                    member.status === "active"
                                                        ? "Suspend"
                                                        : "Restore"
                                                }}
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div
                            v-if="pagination?.last_page > 1"
                            class="connect-actions"
                        >
                            <button
                                class="connect-button"
                                :disabled="pagination.current_page <= 1"
                                @click="refresh(pagination.current_page - 1)"
                            >
                                Previous</button
                            ><span
                                >{{ pagination.current_page }} /
                                {{ pagination.last_page }}</span
                            ><button
                                class="connect-button"
                                :disabled="
                                    pagination.current_page >=
                                    pagination.last_page
                                "
                                @click="refresh(pagination.current_page + 1)"
                            >
                                Next
                            </button>
                        </div>
                    </section>
                </div>
                <aside class="connect-stack">
                    <section class="connect-card connect-source">
                        <p class="connect-eyebrow">Community Feed</p>
                        <h2>
                            {{
                                active
                                    ? "Meeting open"
                                    : "Ready for your next Meeting"
                            }}
                        </h2>
                        <p class="connect-muted">
                            Keep this source in the studio. The link stays the
                            same when the speaker changes.
                        </p>
                        <button class="connect-button" @click="copyInvite">
                            Copy Community invitation link
                        </button>
                        <p v-if="notice" role="status" class="connect-muted">
                            {{ notice }}
                        </p>
                        <a
                            href="/"
                            target="_blank"
                            rel="noopener"
                            class="connect-button primary"
                            >Open studio</a
                        >
                    </section>
                    <section v-if="active" class="connect-card">
                        <div class="connect-toolbar">
                            <h2>Participants</h2>
                            <span class="connect-pill"
                                >{{ participants.length }} /
                                {{ active.capacity }}</span
                            >
                        </div>
                        <ul class="connect-list">
                            <li
                                v-for="participant in participants"
                                :key="participant.id"
                            >
                                <div>
                                    {{ participant.name
                                    }}<small>{{
                                        participant.status.replaceAll("_", " ")
                                    }}</small>
                                    <div
                                        v-if="
                                            participant.status === 'requested'
                                        "
                                        class="connect-actions"
                                    >
                                        <button
                                            class="connect-button"
                                            :disabled="busy"
                                            @click="
                                                decide(participant, 'approve')
                                            "
                                        >
                                            Approve</button
                                        ><button
                                            class="connect-button"
                                            :disabled="busy"
                                            @click="decide(participant, 'deny')"
                                        >
                                            Decline
                                        </button>
                                    </div>
                                </div>
                                <span
                                    v-if="participant.status === 'on_air'"
                                    class="connect-pill live"
                                    >Live</span
                                >
                            </li>
                        </ul>
                        <p v-if="!participants.length" class="connect-muted">
                            No Participants are connected yet.
                        </p>
                    </section>
                </aside>
            </div></template
        ></ConnectShell
    >
</template>
