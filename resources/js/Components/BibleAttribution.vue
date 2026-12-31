<script setup>
defineProps({ credit: { type: Object, required: true } });
</script>

<template>
    <span>
        {{ credit.copyright }}
        <a v-if="credit.biblica_attribution" href="https://www.biblica.com/" target="_blank" rel="noopener noreferrer" @click.stop>Biblica</a>
    </span>
</template>

<style scoped>
a { color: inherit; text-decoration: underline; pointer-events: auto; }
</style>
