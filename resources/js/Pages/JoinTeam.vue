<script setup>
import BrandLogo from "../Components/BrandLogo.vue";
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
            <div class="auth-brand"><BrandLogo /><span>CuePath</span></div>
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

<style scoped>
.auth-panel .primary {
    min-height: var(--cuepath-button-height-lg);
    padding: var(--cuepath-button-padding-lg);
    font-size: var(--cuepath-button-font-size-lg);
    border-radius: var(--cuepath-button-radius);
}

.auth-story h1 {
    font-size: var(--cuepath-type-section);
    line-height: 1.2;
}
.auth-panel h2 {
    font-size: var(--cuepath-type-form-title);
    line-height: 1.25;
}
</style>
