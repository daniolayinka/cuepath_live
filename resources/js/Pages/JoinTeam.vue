<script setup>
import { Head, useForm } from "@inertiajs/vue3";
const props = defineProps({ token: String, email: String, ownerName: String });
const form = useForm({ name: "", password: "", password_confirmation: "" });
function submit() {
    form.post(`/join/${props.token}`, {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
}
</script>
<template>
    <main class="auth-layout">
        <Head title="Join your team" />
        <section class="auth-story">
            <div class="auth-brand">
                <img
                    :src="'/newtribes-logo.png'"
                    alt="NewTribes Assembly"
                    style="
                        width: 90px;
                        background: white;
                        border-radius: 5px;
                        padding: 8px;
                    "
                /><span>Stream Assets</span>
            </div>
            <div>
                <p class="eyebrow">CREATE TOGETHER</p>
                <h1>One library.<br />Your own output.</h1>
                <p>
                    Join {{ ownerName }}’s workspace. Share content and
                    transcription while controlling your own live screen.
                </p>
            </div>
        </section>
        <section class="auth-panel">
            <form @submit.prevent="submit">
                <h2>Join the team</h2>
                <p class="muted">Your sign-in email: {{ email }}</p>
                <label
                    >Your name<input
                        v-model="form.name"
                        required
                        maxlength="100"
                        autocomplete="name" /></label
                ><label
                    >Password<input
                        v-model="form.password"
                        type="password"
                        required
                        minlength="12"
                        autocomplete="new-password" /></label
                ><label
                    >Confirm password<input
                        v-model="form.password_confirmation"
                        type="password"
                        required
                        minlength="12"
                        autocomplete="new-password"
                /></label>
                <p v-for="(error, key) in form.errors" :key="key" class="error">
                    {{ error }}
                </p>
                <button class="primary" :disabled="form.processing">
                    Join workspace
                </button>
            </form>
        </section>
    </main>
</template>
