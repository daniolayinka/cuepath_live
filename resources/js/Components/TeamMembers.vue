<script setup>
import { onMounted, ref } from "vue";
import { X, Plus, Copy, Users } from "lucide-vue-next";
import { api } from "../lib/api";
const emit = defineEmits(["close"]);
const members = ref([]),
    invitations = ref([]),
    email = ref(""),
    inviteUrl = ref(""),
    error = ref(""),
    busy = ref(false);
async function load() {
    const data = await api("/studio/team");
    members.value = data.members;
    invitations.value = data.invitations;
}
async function act(callback) {
    busy.value = true;
    error.value = "";
    try {
        await callback();
        await load();
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
function invite() {
    return act(async () => {
        const data = await api("/studio/team/invitations", "POST", {
            email: email.value,
        });
        inviteUrl.value = data.url;
        email.value = "";
    });
}
function toggle(member) {
    return act(() =>
        api(`/studio/team/members/${member.id}`, "PATCH", {
            is_active: !member.is_active,
        }),
    );
}
function cancel(invitation) {
    return act(async () => {
        await api(`/studio/team/invitations/${invitation.id}`, "DELETE");
        inviteUrl.value = "";
    });
}
async function copy() {
    try {
        await navigator.clipboard.writeText(inviteUrl.value);
    } catch {
        error.value = "Select the invitation link and copy it.";
    }
}
onMounted(() => act(async () => {}));
</script>
<template>
    <div class="modal-backdrop" @click.self="emit('close')">
        <section
            class="modal team-dialog"
            role="dialog"
            aria-modal="true"
            aria-label="Team members"
        >
            <header class="modal-heading">
                <div>
                    <p class="eyebrow">SHARED WORKSPACE</p>
                    <h2><Users :size="20" />Team members</h2>
                </div>
                <button
                    class="icon-button"
                    aria-label="Close team members"
                    @click="emit('close')"
                >
                    <X :size="20" />
                </button>
            </header>
            <p>
                Members share your library and saved transcription. Each member
                has a separate output link and live screen.
            </p>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
            <form @submit.prevent="invite">
                <label
                    >Member email<input
                        v-model="email"
                        type="email"
                        required
                        maxlength="255"
                        autocomplete="email" /></label
                ><button class="primary" :disabled="busy">
                    <Plus :size="15" />Create invitation
                </button>
            </form>
            <div v-if="inviteUrl" class="invitation-result">
                <label
                    >Invitation link<input
                        :value="inviteUrl"
                        readonly
                        @focus="$event.target.select()" /></label
                ><button class="secondary" @click="copy">
                    <Copy :size="14" />Copy invitation link
                </button>
                <p>
                    Share this link with the member. It expires in seven days
                    and can be used once.
                </p>
            </div>
            <h3>Members</h3>
            <p v-if="!members.length">No team members yet.</p>
            <div v-for="member in members" :key="member.id" class="team-row">
                <div>
                    <strong>{{ member.name }}</strong
                    ><small
                        >{{ member.email }} ·
                        {{
                            member.is_active ? "Active" : "Access removed"
                        }}</small
                    >
                </div>
                <button
                    class="secondary"
                    :disabled="busy"
                    @click="toggle(member)"
                >
                    {{ member.is_active ? "Remove access" : "Restore access" }}
                </button>
            </div>
            <h3 v-if="invitations.length">Pending invitations</h3>
            <div
                v-for="invitation in invitations"
                :key="invitation.id"
                class="team-row"
            >
                <span>{{ invitation.email }}</span
                ><button
                    class="text-button"
                    :disabled="busy"
                    @click="cancel(invitation)"
                >
                    Cancel invitation
                </button>
            </div>
        </section>
    </div>
</template>
<style scoped>
.team-dialog {
    max-height: 90dvh;
    overflow: auto;
    width: min(620px, 94vw);
}
h2 {
    display: flex;
    align-items: center;
    gap: 8px;
}
h3 {
    margin-top: 24px;
}
p {
    font-size: 12px;
    line-height: 1.6;
}
form {
    margin-top: 18px;
}
.invitation-result {
    background: #f1f4eb;
    padding: 12px;
    border-radius: 6px;
    margin-top: 14px;
}
.team-row {
    display: flex;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    padding: 12px 0;
    border-bottom: 1px solid #ededeb;
    font-size: 12px;
}
.team-row small {
    display: block;
    color: #737c71;
    margin-top: 5px;
}
.team-row > div {
    min-width: 0;
    overflow-wrap: anywhere;
}
</style>
