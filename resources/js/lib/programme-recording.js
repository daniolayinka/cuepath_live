import { api, csrfHeaders } from "./api";

// Chunks from one MediaRecorder must be joined in order, including its first header.
export async function finaliseRecording(folder) {
    const marker = await folder
        .getFileHandle("cuepath-recording.json")
        .catch(() => null);
    const format =
        marker && JSON.parse(await (await marker.getFile()).text()).format;
    const extension =
        format === "cuepath-mp4-v1"
            ? "mp4"
            : format === "cuepath-webm-v1"
              ? "webm"
              : null;
    if (!extension)
        throw Error("Choose the Programme folder created by CuePath.");
    const parts = [];
    for await (const [name, handle] of folder.entries()) {
        if (
            name.startsWith("part-") &&
            name.endsWith("." + extension + "chunk")
        )
            parts.push([name, handle]);
    }
    parts.sort(([a], [b]) => a.localeCompare(b));
    if (
        !parts.length ||
        parts.some(([name], i) => name !== partName(i, extension))
    )
        throw Error("Recording pieces are incomplete.");
    // Preserve an earlier recovery or any file the operator put in this folder.
    const base =
        extension === "webm"
            ? "Programme"
            : folder.name.replace(/^cuepath-/, "output-");
    let name = base + "." + extension;
    let copy = 1;
    while (
        await folder.getFileHandle(name).then(
            () => true,
            (error) => {
                if (error.name === "NotFoundError") return false;
                throw error;
            },
        )
    )
        name = base + "-" + ++copy + "." + extension;
    const file = await folder.getFileHandle(name, { create: true });
    const writer = await file.createWritable();
    try {
        for (const [, handle] of parts) {
            const blob = await handle.getFile();
            await writer.write(blob);
        }
        await writer.close();
    } catch (error) {
        await writer.abort().catch(() => {});
        throw error;
    }
    for (const [part] of parts) await folder.removeEntry(part);
    await folder.removeEntry("cuepath-recording.json");
    return name;
}
function partName(index, extension) {
    return "part-" + String(index).padStart(8, "0") + "." + extension + "chunk";
}

// A length prefix delimits each complete encoder chunk, even when fetch splits a write.
async function* recordingChunks(reader) {
    let buffer = new Uint8Array(0);
    for (;;) {
        const { value, done } = await reader.read();
        if (done) throw Error("The Programme connection was interrupted.");
        const joined = new Uint8Array(buffer.length + value.length);
        joined.set(buffer);
        joined.set(value, buffer.length);
        buffer = joined;
        while (buffer.length >= 4) {
            const size = new DataView(
                buffer.buffer,
                buffer.byteOffset,
            ).getUint32(0);
            if (size === 0) return;
            if (size > 16 * 1024 * 1024)
                throw Error("Invalid Programme recording data.");
            if (buffer.length < size + 4) break;
            yield buffer.subarray(4, 4 + size);
            buffer = buffer.subarray(4 + size);
        }
    }
}

async function writeFile(folder, name, data) {
    const file = await folder.getFileHandle(name, { create: true });
    const writer = await file.createWritable();
    try {
        await writer.write(data);
        await writer.close();
    } catch (error) {
        await writer.abort().catch(() => {});
        throw error;
    }
}

export async function interruptedRecordings(parent) {
    const found = [];
    const { held } = await navigator.locks.query();
    for await (const [name, dir] of parent.entries()) {
        if (
            dir.kind !== "directory" ||
            (!name.startsWith("cuepath-") && !name.startsWith("Programme-")) ||
            held.some((lock) => lock.name === "cuepath.record." + name)
        )
            continue;
        const marker = await dir
            .getFileHandle("cuepath-recording.json")
            .catch(() => null);
        if (
            marker &&
            ((await dir.getFileHandle(partName(0, "mp4")).catch(() => null)) ||
                (await dir
                    .getFileHandle(partName(0, "webm"))
                    .catch(() => null)))
        )
            found.push(dir);
    }
    return found;
}

function sessionName(start) {
    const pad = (value) => String(value).padStart(2, "0");
    const date = [
        start.getFullYear(),
        pad(start.getMonth() + 1),
        pad(start.getDate()),
    ].join("-");
    const time = [start.getHours(), start.getMinutes(), start.getSeconds()]
        .map(pad)
        .join("-");
    return "cuepath-" + date + "_" + time;
}

async function createSessionFolder(parent, base) {
    return navigator.locks.request(
        "cuepath.record.folder-allocation",
        async () => {
            for (let index = 1; ; index++) {
                const name = index === 1 ? base : base + "-" + index;
                try {
                    await parent.getDirectoryHandle(name);
                } catch (error) {
                    if (error.name === "TypeMismatchError") continue;
                    if (error.name !== "NotFoundError") throw error;
                    return parent.getDirectoryHandle(name, { create: true });
                }
            }
        },
    );
}

export async function recordProgramme({ parent, signal, started }) {
    const base = sessionName(new Date());
    const endpoint = "/studio/output/record/" + crypto.randomUUID();
    const response = await fetch(endpoint, {
        method: "POST",
        credentials: "same-origin",
        headers: {
            ...csrfHeaders(),
            Accept: "application/json",
            "X-CuePath-Recording-Format": "mp4",
        },
        signal,
    });
    if (
        !response.ok ||
        response.headers.get("Content-Type")?.split(";")[0] !==
            "application/x-cuepath-recording"
    )
        throw Error(
            (await response.json().catch(() => ({}))).message ||
                "Programme recording could not start.",
        );
    if (response.headers.get("X-CuePath-Recording-Format") !== "mp4") {
        await response.body.cancel();
        throw Error("Refresh Studio to use MP4 recording.");
    }
    const reader = response.body.getReader();
    try {
        const chunks = recordingChunks(reader);
        const first = await chunks.next();
        if (first.done) throw Error("No Programme frames were received.");
        const folder = await createSessionFolder(parent, base);
        return await navigator.locks.request(
            "cuepath.record." + folder.name,
            async () => {
                await writeFile(
                    folder,
                    "cuepath-recording.json",
                    '{"format":"cuepath-mp4-v1"}',
                );
                await writeFile(folder, partName(0, "mp4"), first.value);
                started(() =>
                    api(endpoint, "DELETE", null, {
                        signal: AbortSignal.timeout(15000),
                    }),
                );
                let index = 1;
                // The remuxer can split one second of video into many small pipe writes.
                let pending = [],
                    bytes = 0,
                    lastWrite = performance.now();
                try {
                    for await (const chunk of chunks) {
                        pending.push(chunk);
                        bytes += chunk.byteLength;
                        if (
                            bytes >= 512 * 1024 ||
                            performance.now() - lastWrite >= 1000
                        ) {
                            const batch = new Blob(pending);
                            pending = [];
                            bytes = 0;
                            await writeFile(
                                folder,
                                partName(index++, "mp4"),
                                batch,
                            );
                            lastWrite = performance.now();
                        }
                    }
                } finally {
                    if (bytes)
                        await writeFile(
                            folder,
                            partName(index, "mp4"),
                            new Blob(pending),
                        );
                }
                return folder.name + "/" + (await finaliseRecording(folder));
            },
        );
    } finally {
        await reader.cancel().catch(() => {});
        reader.releaseLock();
    }
}

export function recoverRecording(folder) {
    return navigator.locks.request(
        "cuepath.record." + folder.name,
        { ifAvailable: true },
        (lock) => {
            if (!lock)
                throw Error(
                    "This recording is still open in another Studio tab.",
                );
            return finaliseRecording(folder);
        },
    );
}
