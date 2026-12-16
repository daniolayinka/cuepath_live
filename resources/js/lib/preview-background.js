import { computed, ref } from "vue";

// Selection is temporary; only the BG action changes the background carried
// into text sections. A cleared background must never fall back to Live.
export function usePreviewBackground({ mediaActive, selection, fallback }) {
    const pinned = ref(undefined);
    const hidden = ref(false);
    const clearedSelection = ref(null);
    const key = (media) => (media ? `${media.id}:${media.page || 1}` : null);
    const source = computed(() =>
        mediaActive.value
            ? clearedSelection.value === key(selection.value)
                ? null
                : selection.value
            : hidden.value
              ? null
              : pinned.value !== undefined
                ? pinned.value
                : fallback.value,
    );
    const enabled = computed(() =>
        mediaActive.value
            ? !!selection.value &&
              !hidden.value &&
              !!pinned.value &&
              key(pinned.value) === key(selection.value) &&
              clearedSelection.value !== key(selection.value)
            : !!source.value,
    );
    const available = computed(() =>
        mediaActive.value
            ? !!selection.value
            : !!(pinned.value !== undefined ? pinned.value : fallback.value),
    );
    function toggle() {
        if (mediaActive.value) {
            if (!selection.value) return;
            if (enabled.value) {
                pinned.value = null;
                hidden.value = true;
                clearedSelection.value = key(selection.value);
            } else {
                pinned.value = JSON.parse(JSON.stringify(selection.value));
                hidden.value = false;
                clearedSelection.value = null;
            }
        } else {
            // Keep a restorable copy even if Send Live subsequently clears the
            // server background while this Preview layer is hidden.
            if (!hidden.value && pinned.value === undefined && source.value)
                pinned.value = JSON.parse(JSON.stringify(source.value));
            hidden.value = !hidden.value;
        }
    }
    const override = computed(() =>
        mediaActive.value
            ? clearedSelection.value === key(selection.value) &&
              !!selection.value
                ? null
                : undefined
            : hidden.value
              ? null
              : pinned.value,
    );
    return { pinned, source, enabled, available, override, toggle };
}
