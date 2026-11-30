<script setup>
import { useForm, Head } from "@inertiajs/vue3";
import { ArrowRight } from "lucide-vue-next";
const props = defineProps({ setup: Boolean, errors: Object });
const form = useForm({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
});
const submit = () =>
    form.post(props.setup ? "/setup" : "/login", {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
</script>
<template>
    <main class="auth-layout">
        <Head :title="setup ? 'Set up your studio' : 'Welcome back'" />
        <section class="auth-story">
            <div class="auth-brand">
                <img :src="'/newtribes-logo.png'" alt="NewTribes Assembly" />
                <span>Stream Assets</span>
            </div>
            <div>
                <p class="eyebrow">READY FOR THE MOMENT</p>
                <h1>Your message.<br />Your colours.<br /><em>Live.</em></h1>
                <p>
                    Prepare with care. Preview with confidence.<br />Bring every
                    word to the screen.
                </p>
            </div>
            <footer>ONE STUDIO. ONE CLEAR MESSAGE.</footer>
        </section>
        <section class="auth-panel">
            <form @submit.prevent="submit">
                <p class="eyebrow">YOUR BROADCAST STARTS HERE</p>
                <h2>{{ setup ? "Create your studio" : "Welcome back" }}</h2>
                <p class="muted">
                    {{
                        setup
                            ? "Set up the single owner account for this studio."
                            : "Sign in to prepare your next moment."
                    }}
                </p>
                <label v-if="setup"
                    >Your name<input
                        v-model="form.name"
                        required
                        autocomplete="name" /></label
                ><label
                    >Email address<input
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="email" /></label
                ><label
                    >Password<input
                        aria-label="Password"
                        v-model="form.password"
                        type="password"
                        required
                        minlength="12"
                        :autocomplete="
                            setup ? 'new-password' : 'current-password'
                        "
                    /><small v-if="setup"
                        >Use at least 12 characters.</small
                    ></label
                ><label v-if="setup"
                    >Confirm password<input
                        v-model="form.password_confirmation"
                        type="password"
                        required
                        autocomplete="new-password"
                /></label>
                <p v-for="error in form.errors" class="error">{{ error }}</p>
                <button class="primary" :disabled="form.processing">
                    {{ setup ? "Create studio" : "Open studio"
                    }}<ArrowRight :size="18" />
                </button>
            </form>
        </section>
    </main>
</template>
