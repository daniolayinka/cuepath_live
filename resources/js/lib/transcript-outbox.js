export function createOutbox({
  userId,
  send,
  saved,
  changed,
  storage = localStorage,
}) {
  const key = `transcribe.pending.${userId}`;
  let pending = [],
    busy = false;
  try {
    pending = JSON.parse(storage.getItem(key) || "[]");
  } catch {
    /* A blocked store must not prevent capture. */
  }
  if (!Array.isArray(pending)) pending = [];
  const persist = () => {
    let durable = true;
    try {
      pending.length
        ? storage.setItem(key, JSON.stringify(pending))
        : storage.removeItem(key);
    } catch {
      durable = false;
    }
    changed({ pending: pending.length, durable });
  };
  persist();
  async function flush() {
    if (busy || !pending.length) return;
    busy = true;
    changed({ saving: true, error: "" });
    try {
      while (pending.length) {
        const groupId = pending[0].groupId;
        const batch = pending.filter((e) => e.groupId === groupId).slice(0, 50);
        const response = await send(groupId, batch);
        const ids = new Set(response.saved);
        if (!batch.every((e) => ids.has(e.id)))
          throw new Error("Some text was not acknowledged. Retry saving.");
        pending = pending.filter((e) => !ids.has(e.id));
        persist();
        saved(batch);
      }
    } catch (e) {
      changed({
        error:
          e.status === 419 || e.status === 401
            ? "Your sign-in expired. Stop capture, download pending text, then sign in again."
            : `Text is waiting to save. ${e.message}`,
      });
    } finally {
      busy = false;
      changed({ saving: false });
    }
  }
  return {
    add(entry) {
      pending.push(entry);
      persist();
      void flush();
    },
    flush,
    entries: () => [...pending],
  };
}
