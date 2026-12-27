<script setup>
import refreshGlyph from "../assets/live-inputs/refresh.svg?raw";
const model = defineModel({ type: String, default: "" });
defineProps({
    devices: Array,
    name: String,
    disabled: Boolean,
    permission: String,
});
defineEmits(["refresh", "grant"]);
</script>

<template>
    <div v-if="permission === 'granted'" class="device-picker">
        <label
            >Camera or capture card
            <select
                v-model="model"
                :aria-label="
                    name
                        ? `Camera or capture card for ${name}`
                        : 'Camera or capture card'
                "
                :disabled="disabled"
            >
                <option value="">Choose a specific device</option>
                <option
                    v-if="model && !devices.some((d) => d.deviceId === model)"
                    :value="model"
                >
                    Saved device unavailable
                </option>
                <option
                    v-for="device in devices"
                    :key="device.deviceId"
                    :value="device.deviceId"
                >
                    {{ device.label || "Camera or capture card" }}
                </option>
            </select>
        </label>
        <button
            type="button"
            class="refresh-device"
            aria-label="Refresh devices"
            title="Refresh devices"
            :disabled="disabled"
            @click="$emit('refresh')"
            v-html="refreshGlyph"
        ></button>
        <small>{{
            model && !devices.some((d) => d.deviceId === model)
                ? "Reconnect the saved device and refresh, or choose another device."
                : "This browser remembers your device."
        }}</small>
    </div>
    <div v-else class="permission">
        <strong>Find a camera or capture card</strong>
        <p role="status">
            {{
                permission === "denied"
                    ? "Camera access is blocked. Allow camera access in this browser’s site settings, then try again."
                    : "Give this browser permission to list your cameras and capture cards. You can then choose a device."
            }}
        </p>
        <button
            type="button"
            class="refresh-device"
            :disabled="disabled"
            @click="$emit('grant')"
        >
            Allow camera access
        </button>
    </div>
</template>

<style scoped>
.device-picker {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: end;
    gap: 8px;
}
.device-picker select, .device-picker .refresh-device {
    box-sizing: border-box;
    height: var(--cuepath-button-height, 36px);
    margin: 0;
}
@media (pointer: coarse) {
    .device-picker select, .device-picker .refresh-device {
        height: var(--cuepath-button-touch-size, 44px);
    }
}
.device-picker label {
    margin: 0;
}
.device-picker small {
    grid-column: 1/-1;
    color: var(--ui-muted);
}
.refresh-device :deep(svg) {
    display: block;
    width: 20px;
    height: 20px;
}
.permission button {
    margin-top: 12px;
    width: 100%;
}
</style>
