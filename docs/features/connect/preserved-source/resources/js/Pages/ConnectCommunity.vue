<script setup>
import { computed, ref, onMounted, onBeforeUnmount } from "vue";
import { Link, router } from "@inertiajs/vue3";
import ConnectShell from "../Components/ConnectShell.vue";
import { api } from "../lib/api";
const props = defineProps({
    community: Object,
    member: Boolean,
    meetings: Array,
    members: Object,
});
const ongoing = computed(() =>
    props.meetings.find((meeting) => meeting.status === "active"),
);
const upcoming = computed(() =>
    props.meetings.filter((meeting) => meeting.status === "scheduled"),
);
let meetingPoll;
onMounted(() => {
    meetingPoll = setInterval(() => {
        if (props.member) router.reload({ only: ["community", "meetings"] });
    }, 15000);
});
onBeforeUnmount(() => clearInterval(meetingPoll));
const busy = ref(false),
    error = ref("");
async function join() {
    busy.value = true;
    error.value = "";
    try {
        await api(`${props.community.url}/join`, "POST");
        router.reload();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <ConnectShell :title="community.name">
        <div class="connect-hero" style="margin-top: 30px">
            <p class="connect-eyebrow">Community</p>
            <h1>{{ community.name }}</h1>
            <p class="connect-muted">{{ community.description }}</p>
            <span v-if="member" class="connect-pill ready"
                >Community member</span
            >
        </div>
        <p v-if="error" class="connect-alert error" role="alert">{{ error }}</p>
        <section v-if="!member" class="connect-card">
            <h2>You’re welcome here.</h2>
            <p class="connect-muted">
                Join this Community to attend its Meetings. Participation is
                managed by the studio, so everyone can follow the Programme.
            </p>
            <button
                class="connect-button primary"
                :disabled="busy"
                @click="join"
            >
                Join Community
            </button>
        </section>
        <div v-else class="connect-columns">
            <div>
                <section
                    v-if="ongoing"
                    class="connect-card"
                    style="margin-bottom: 24px"
                >
                    <p class="connect-eyebrow">Ongoing Meeting</p>
                    <h2>{{ ongoing.title }}</h2>
                    <p class="connect-muted">
                        Your Community is meeting now. Enter to watch the
                        Programme and participate.
                    </p>
                    <Link
                        :href="`/connect/meetings/${ongoing.id}`"
                        class="connect-button primary"
                        >Enter Meeting</Link
                    >
                </section>
                <section class="connect-card">
                    <h2>Upcoming Meetings</h2>
                    <ul v-if="upcoming.length" class="connect-list">
                        <li v-for="meeting in upcoming" :key="meeting.id">
                            <div>
                                <h3>{{ meeting.title }}</h3>
                                <small>{{
                                    meeting.scheduled_at
                                        ? new Date(
                                              meeting.scheduled_at,
                                          ).toLocaleString()
                                        : "Time to be announced"
                                }}</small>
                            </div>
                            <span class="connect-pill">Scheduled</span>
                        </li>
                    </ul>
                    <p v-else class="connect-muted">
                        There are no upcoming Meetings yet. Check back soon.
                    </p>
                </section>
            </div>
            <section class="connect-card">
                <h2>
                    Members
                    <span class="connect-pill">{{ members.total }}</span>
                </h2>
                <ul class="connect-list" aria-label="Community members">
                    <li v-for="person in members.data" :key="person.id">
                        {{ person.name }}
                    </li>
                </ul>
                <nav
                    v-if="members.last_page > 1"
                    aria-label="Members pages"
                    class="connect-actions"
                >
                    <Link
                        v-if="members.prev_page_url"
                        :href="members.prev_page_url"
                        class="connect-button"
                        preserve-scroll
                        >Previous</Link
                    >
                    <span class="connect-muted"
                        >{{ members.current_page }} /
                        {{ members.last_page }}</span
                    >
                    <Link
                        v-if="members.next_page_url"
                        :href="members.next_page_url"
                        class="connect-button"
                        preserve-scroll
                        >Next</Link
                    >
                </nav>
            </section>
        </div>
    </ConnectShell>
</template>
