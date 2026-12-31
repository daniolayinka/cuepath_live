// Directory handles can be structured-cloned into IndexedDB; paths alone cannot restore access.
export async function recordingFolderPreference(editorId, folder) {
    const db = await new Promise((resolve, reject) => {
        const request = indexedDB.open("cuepath-recording-preferences", 1);
        request.onupgradeneeded = () => request.result.createObjectStore("folders");
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
    try {
        return await new Promise((resolve, reject) => {
            const transaction = db.transaction("folders", folder ? "readwrite" : "readonly");
            const store = transaction.objectStore("folders");
            const request = folder ? store.put(folder, editorId) : store.get(editorId);
            transaction.oncomplete = () => resolve(request.result);
            transaction.onabort = () => reject(transaction.error);
        });
    } finally {
        db.close();
    }
}

export function pickRecordingFolder(editorId, previous) {
    return window.showDirectoryPicker({
        id: "cuepath-record-" + editorId,
        mode: "readwrite",
        startIn: previous || "videos",
    });
}
