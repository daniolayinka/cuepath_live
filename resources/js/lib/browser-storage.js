export function migrateBrowserKey(destination, suffix, storage) {
    try {
        storage ||= globalThis.localStorage;
        const keys = Array.from({ length: storage.length }, (_, index) =>
            storage.key(index),
        ).filter((key) => key && key !== destination && key.endsWith(suffix));
        for (const key of keys) {
            const value = storage.getItem(key);
            if (value === null) continue;
            const current = storage.getItem(destination);
            if (current === null) storage.setItem(destination, value);
            else if (current !== value)
                storage.setItem(
                    `cuepath.recovered.${encodeURIComponent(suffix)}.${Date.now()}.${keys.indexOf(key)}`,
                    value,
                );
            storage.removeItem(key);
        }
    } catch {
        // Keep the original value when browser storage is unavailable or full.
    }
    return destination;
}
export function readBrowserValue(destination, suffix, storage) {
    try {
        storage ||= globalThis.localStorage;
        migrateBrowserKey(destination, suffix, storage);
        return storage.getItem(destination);
    } catch {
        return null;
    }
}
