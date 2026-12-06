export function createParagraphBuffer({
    key,
    commit,
    changed,
    storage = localStorage,
    pauseMs = 8000,
    now = Date.now,
    schedule = setTimeout,
    cancel = clearTimeout,
}) {
    let draft = null,
        timer,
        durable = true;
    try {
        draft = JSON.parse(storage.getItem(key) || "null");
    } catch {
        durable = false;
    }
    if (
        draft &&
        (!draft.id || typeof draft.body !== "string" || !draft.groupId)
    )
        draft = null;
    function persist() {
        try {
            draft
                ? storage.setItem(key, JSON.stringify(draft))
                : storage.removeItem(key);
        } catch {
            durable = false;
        }
        changed(draft ? { ...draft } : null, durable);
    }
    function flush() {
        cancel(timer);
        if (!draft) return;
        const entry = { ...draft };
        delete entry.lastSpeech;
        commit(entry);
        draft = null;
        persist();
    }
    function touch() {
        cancel(timer);
        if (draft) {
            draft.lastSpeech = now();
            timer = schedule(flush, pauseMs);
        }
    }
    function add(entry) {
        if (
            draft &&
            (draft.groupId !== entry.groupId ||
                draft.session_id !== entry.session_id ||
                now() - draft.lastSpeech >= pauseMs)
        )
            flush();
        if (!draft) draft = { ...entry, lastSpeech: now() };
        else {
            draft.body = `${draft.body} ${entry.body}`;
            draft.lastSpeech = now();
        }
        persist();
        const words = draft.body.trim().split(/\s+/).length;
        if ((words >= 100 && /[.!?][”'"’)]*$/.test(draft.body)) || words >= 140)
            flush();
        else touch();
    }
    persist();
    return {
        add,
        touch,
        flush,
        recover: flush,
        hasDraft: () => !!draft,
        dispose() {
            flush();
            cancel(timer);
        },
    };
}
