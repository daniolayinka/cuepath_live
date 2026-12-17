<script setup>
import { Head, useForm } from "@inertiajs/vue3";
import BrandLogo from "../Components/BrandLogo.vue";
const props = defineProps({
    optedIn: Boolean,
    updateUrl: String,
    status: String,
});
const form = useForm({ marketing_opt_in: props.optedIn });
</script>
<template>
    <main class="email-preferences">
        <Head title="Email preferences · CuePath"
            ><meta name="robots" content="noindex, nofollow"
        /></Head>
        <section>
            <BrandLogo />
            <h1>Email preferences</h1>
            <p>
                Choose whether to receive subscription follow-ups and product
                emails from CuePath. Account security and password-recovery
                emails are managed separately.
            </p>
            <p v-if="status" role="status">{{ status }}</p>
            <form @submit.prevent="form.post(updateUrl)">
                <label
                    ><input
                        v-model="form.marketing_opt_in"
                        type="checkbox"
                    />Receive subscription follow-ups and product emails</label
                ><button :disabled="form.processing">
                    Save email preferences
                </button>
            </form>
        </section>
    </main>
</template>
<style scoped>
.email-preferences {
    min-height: 100vh;
    display: grid;
    place-items: center;
    padding: 24px;
    color: #171d35;
    background: #f3f4fa;
    font:
        14px/1.8 Arial,
        sans-serif;
}
section {
    width: min(100%, 540px);
    padding: 32px;
    border: 1px solid #dfe3ee;
    background: white;
    border-radius: 20px;
}
h1 {
    font:
        700 min(var(--cuepath-type-form-title), 30px) "CuePath Display",
        sans-serif;
    margin: 24px 0;
}
p {
    margin: 20px 0;
}
label {
    display: flex;
    gap: 12px;
    align-items: center;
}
button {
    margin-top: 24px;
    border: 0;
    border-radius: var(--cuepath-button-radius);
    min-height: var(--cuepath-button-height-lg);
    padding: var(--cuepath-button-padding-lg);
    font-size: var(--cuepath-button-font-size-lg);
    background: #d4ef55;
    color: #171d35;
    font-weight: 700;
}
input {
    accent-color: #8b87ea;
}
</style>
