<script setup>
import { Link, useForm } from "@inertiajs/vue3";
import AdminShell from "../Components/AdminShell.vue";
const props = defineProps({
    navigation: Array,
    staffRole: String,
    urls: Object,
    records: Object,
    roles: Array,
    storeUrl: String,
    status: String,
});
const form = useForm({
    mode: "assign",
    email: "",
    role: "support",
    reason: "",
});
function save() {
    form.post(props.storeUrl, {
        preserveScroll: true,
        onSuccess: () => form.reset("email", "reason"),
    });
}
</script>
<template>
    <AdminShell
        :navigation="navigation"
        :staff-role="staffRole"
        :urls="urls"
        section="staff"
        title="Staff"
        badge="Staff management"
    >
        <p v-if="status" role="status">{{ status }}</p>
        <section id="add-staff">
            <h2>Add staff</h2>
            <form @submit.prevent="save">
                <label
                    >Choose an action<select v-model="form.mode">
                        <option value="assign">Assign existing account</option>
                        <option value="invite">
                            Invite new staff by email
                        </option>
                    </select></label
                >
                <label
                    >Email address<input
                        v-model="form.email"
                        type="email"
                        required
                        maxlength="255"
                        autocomplete="off"
                /></label>
                <label
                    >Staff role<select v-model="form.role">
                        <option v-for="role in roles" :key="role" :value="role">
                            {{ role.replaceAll("_", " ") }}
                        </option>
                    </select></label
                >
                <label
                    >Reason<input
                        v-model="form.reason"
                        required
                        minlength="5"
                        maxlength="500"
                /></label>
                <p>
                    {{
                        form.mode === "invite"
                            ? "The recipient must verify this address and accept the invitation within 48 hours."
                            : "This changes staff permissions on the active, verified account with this email address."
                    }}
                </p>
                <p v-for="(error, key) in form.errors" :key="key" role="alert">
                    {{ error }}
                </p>
                <button :disabled="form.processing">
                    {{
                        form.mode === "invite"
                            ? "Send invitation"
                            : "Assign staff role"
                    }}
                </button>
            </form>
        </section>
        <section>
            <h2>Staff directory</h2>
            <ul>
                <li v-for="person in records.data" :key="person.id">
                    <div>
                        <Link :href="person.url">{{ person.name }}</Link
                        ><small>{{ person.email }}</small>
                    </div>
                    <span
                        >{{ person.role }} ·
                        {{ person.active ? "Active" : "Suspended" }}</span
                    >
                </li>
            </ul>
            <nav aria-label="Staff directory pages">
                <Link v-if="records.prev_page_url" :href="records.prev_page_url"
                    >Previous</Link
                >
                <Link v-if="records.next_page_url" :href="records.next_page_url"
                    >Next</Link
                >
            </nav>
        </section>
    </AdminShell>
</template>
<style scoped>
section {
    background: var(--paper);
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: clamp(16px, 3vw, 28px);
    margin: 20px 0;
}
h2 {
    margin: 0 0 16px;
}
form {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr));
    gap: 16px;
}
label,
small {
    display: grid;
    gap: 6px;
}
input,
select,
button {
    font: inherit;
    color: inherit;
    border: 1px solid var(--line);
    border-radius: 5px;
    padding: 8px 12px;
    background: var(--back);
}
form p,
button {
    grid-column: 1/-1;
}
form p {
    margin: 0;
}
button {
    justify-self: start;
    background: var(--selected-back);
    color: var(--selected-ink);
    cursor: pointer;
}
ul {
    list-style: none;
    padding: 0;
}
li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding: 12px 0;
    border-bottom: 1px solid var(--line);
}
small {
    color: var(--muted);
}
a {
    color: inherit;
}
</style>
