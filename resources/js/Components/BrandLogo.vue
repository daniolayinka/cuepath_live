<template>
    <span class="brand-logo" role="img" aria-label="Borderline">
        <img
            class="brand-logo-color"
            :src="'/brand/borderline-color.svg'"
            alt=""
            aria-hidden="true"
        />
        <img
            class="brand-logo-white"
            :src="'/brand/borderline-white.svg'"
            alt=""
            aria-hidden="true"
        />
    </span>
</template>
<style scoped>
.brand-logo {
    display: inline-flex;
    width: var(--brand-logo-size, 44px);
    height: var(--brand-logo-size, 44px);
    flex: none;
    line-height: 0;
}
.brand-logo img {
    display: block;
    width: 100%;
    height: 100%;
    padding: 0;
    background: transparent;
    object-fit: contain;
}
.brand-logo .brand-logo-white {
    display: none;
}
.dark-mode .brand-logo .brand-logo-color,
.auth-story .brand-logo .brand-logo-color {
    display: none;
}
.dark-mode .brand-logo .brand-logo-white,
.auth-story .brand-logo .brand-logo-white {
    display: block;
}
</style>
