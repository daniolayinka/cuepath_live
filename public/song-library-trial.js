async function inspectCloudSongLibrary(options = {}) {
    if (location.origin !== "https://app.cloudofworship.com") {
        alert(
            "Open Cloud of Worship → My Library → Songs in this browser, then click this bookmark again.",
        );
        return;
    }
    const importing = typeof options.destination === "string";
    const hostId = importing
        ? "stream-assets-song-library-import"
        : "stream-assets-song-library-trial";
    if (document.getElementById(hostId)) {
        document.getElementById(hostId).focus();
        return;
    }
    let transferCleanup = () => {};
    const previousFocus = document.activeElement;
    const host = document.createElement("iframe");
    host.title = "Stream Assets read-only song library trial";
    host.id = hostId;
    host.style.cssText =
        "position:fixed;inset:0;z-index:2147483647;width:100vw;height:100vh;border:0;display:block;background:transparent;";
    document.body.append(host);
    const root = host.contentDocument;
    root.documentElement.lang = "en";
    root.title = "Read-only song library trial";
    const policy = root.createElement("meta");
    policy.httpEquiv = "Content-Security-Policy";
    policy.content =
        "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'";
    root.head.append(policy);
    const style = document.createElement("style");
    style.textContent = `
        body{margin:0;min-height:100vh;display:grid;place-items:center;padding:18px;background:#111b2bc7;font:14px/1.55 system-ui,-apple-system,sans-serif;color:#172239}*{box-sizing:border-box}
        .dialog{background:#fff;border-radius:14px;box-shadow:0 20px 90px #0005;width:min(1040px,100%);max-height:92vh;display:flex;flex-direction:column;overflow:hidden}
        header,footer{padding:18px 24px;flex:none}header{border-bottom:1px solid #e4e7dd;display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
        h1{font-size:23px;line-height:1.3;margin:0 0 5px}h2{font-size:18px;margin:0 0 10px}p{margin:6px 0}small{font-size:12px;color:#687460}.eyebrow{font-size:10px;letter-spacing:.16em;font-weight:700;color:#73805f;margin:0 0 7px}
        button,input{font:inherit}button{cursor:pointer;border:1px solid #dfe4d7;border-radius:6px;background:white;color:#172239;padding:8px 12px}button:focus-visible,input:focus-visible{outline:3px solid #b89a5a;outline-offset:2px}button:hover{background:#f0f3e9}
        .body{padding:18px 24px;overflow:auto;min-height:0}.notice{padding:12px 14px;border-radius:7px;background:#f2f5eb;color:#4c6041;margin-bottom:16px}.warning{background:#fff4df;color:#765618}.error{background:#fff0ed;color:#8d3b30}
        .metrics{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:18px}.metric{background:#f7f8f3;border:1px solid #e5e9dd;border-radius:8px;padding:10px 16px;min-width:145px}.metric strong{display:block;font-size:25px}.metric span{font-size:12px}
        .workspace{display:grid;grid-template-columns:minmax(190px,30%) minmax(0,1fr);gap:20px;min-height:280px}.songs{max-height:52vh;overflow:auto;border:1px solid #e1e6d8;border-radius:7px;padding:6px}.song{width:100%;display:block;text-align:left;border:0;margin:2px 0}.song strong,.song small{display:block;overflow-wrap:anywhere}.song[aria-pressed=true]{background:#edf2e3}
        input{width:100%;border:1px solid #dce1d2;border-radius:6px;padding:10px;margin-bottom:9px}.detail{min-width:0}.lyrics{white-space:pre-wrap;overflow-wrap:anywhere;font:15px/1.7 system-ui;background:#fafbf7;border:1px solid #e4e8dd;padding:16px;border-radius:7px;max-height:45vh;overflow:auto;tab-size:4}.empty{color:#6b775f;padding:24px 8px}footer{display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid #e4e7dd;font-size:12px}footer p{max-width:650px}.copy-status{color:#526d43;margin-left:8px}
        @media(max-width:650px){header,.body,footer{padding:14px}.workspace{grid-template-columns:1fr}.songs{max-height:190px}.lyrics{max-height:250px}footer{align-items:flex-start;flex-direction:column}.metric{min-width:120px;flex:1}h1{font-size:20px}}
    `;
    root.head.append(style);
    function element(tag, text, className) {
        const node = root.createElement(tag);
        if (text !== undefined) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    const dialog = element("section", undefined, "dialog");
    dialog.setAttribute("role", "dialog");
    dialog.setAttribute("aria-modal", "true");
    dialog.setAttribute("aria-label", "Cloud of Worship song library trial");
    const header = element("header"),
        heading = element("div");
    heading.append(
        element(
            "p",
            importing
                ? "STREAM ASSETS · SONG TRANSFER"
                : "STREAM ASSETS · READ-ONLY TRIAL",
            "eyebrow",
        ),
        element(
            "h1",
            importing
                ? "Review your songs in Stream Assets"
                : "Check your saved song library",
        ),
        element(
            "small",
            importing
                ? "Cloud of Worship stays unchanged. Import only after reviewing and confirming in Stream Assets."
                : "This check stays in this browser. It does not import or change songs.",
        ),
    );
    const close = element("button", "Close");
    close.setAttribute("aria-label", "Close library trial");
    function dismiss() {
        transferCleanup();
        host.remove();
        if (previousFocus?.isConnected) previousFocus.focus();
    }
    close.addEventListener("click", dismiss);
    header.append(heading, close);
    const body = element("div", undefined, "body");
    body.append(element("p", "Reading the local saved-song cache…", "notice"));
    const footer = element("footer");
    footer.append(
        element(
            "p",
            importing
                ? "Send cached songs for review, then choose what to import in Stream Assets."
                : "Next: tell us the cached song count and whether a selected song’s lyrics match Cloud of Worship.",
        ),
    );
    dialog.append(header, body, footer);
    root.body.append(dialog);
    close.focus();
    root.body.addEventListener("click", (event) => {
        if (event.target === root.body) dismiss();
    });
    root.addEventListener("keydown", (event) => {
        event.stopPropagation();
        if (event.key === "Escape") {
            event.preventDefault();
            dismiss();
        }
        if (event.key === "Tab") {
            const focusable = [
                ...root.querySelectorAll("button:not([disabled]),input"),
            ];
            const first = focusable[0],
                last = focusable.at(-1);
            if (event.shiftKey && root.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && root.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
    let database;
    try {
        if (!window.indexedDB)
            throw Error(
                "This browser does not provide the local song cache. Try Chrome or Edge.",
            );
        const databaseName = "WorshipCloudDatabase";
        if (typeof indexedDB.databases === "function") {
            const databases = await indexedDB.databases();
            if (!databases.some((db) => db.name === databaseName))
                throw Error(
                    "No Cloud of Worship song cache was found. Open My Library → Songs, let it finish loading, and click this bookmark again.",
                );
        }
        database = await new Promise((resolve, reject) => {
            const request = indexedDB.open(databaseName);
            let expired = false;
            const timer = setTimeout(() => {
                expired = true;
                reject(
                    Error(
                        "The cache could not be opened within ten seconds. Close this trial and try again.",
                    ),
                );
            }, 10000);
            request.onupgradeneeded = () => {
                request.transaction.abort();
                clearTimeout(timer);
                reject(
                    Error(
                        "The expected song cache is not ready. Open My Library → Songs first. No database was created.",
                    ),
                );
            };
            request.onerror = () => {
                clearTimeout(timer);
                reject(
                    Error(
                        "The local song cache could not be opened. No data was changed.",
                    ),
                );
            };
            request.onsuccess = () => {
                clearTimeout(timer);
                if (expired || !host.isConnected) request.result.close();
                else resolve(request.result);
            };
        });
        if (!host.isConnected) return;
        if (!database.objectStoreNames.contains("library"))
            throw Error(
                "This Cloud of Worship version uses a different library format. Stop here so we can review its format before importing.",
            );
        const result = await new Promise((resolve, reject) => {
            const transaction = database.transaction("library", "readonly");
            const store = transaction.objectStore("library");
            const request = store.indexNames.contains("type")
                ? store.index("type").openCursor(IDBKeyRange.only("song"))
                : store.openCursor();
            const songs = [],
                ids = new Set();
            let missing = 0,
                duplicates = 0,
                limited = false;
            request.onsuccess = () => {
                const cursor = request.result;
                if (!cursor) return;
                const record = cursor.value;
                if (record?.type === "song") {
                    if (songs.length >= 20000) {
                        limited = true;
                        return;
                    }
                    const content = record.content;
                    if (!content || typeof content !== "object") {
                        missing++;
                        cursor.continue();
                        return;
                    }
                    const id = String(
                        content._id ||
                            content.id ||
                            record.id ||
                            cursor.primaryKey,
                    );
                    if (ids.has(id)) {
                        duplicates++;
                        cursor.continue();
                        return;
                    }
                    ids.add(id);
                    const lyrics =
                        typeof content.lyrics === "string"
                            ? content.lyrics
                            : "";
                    const verses = Array.isArray(content.verses)
                        ? content.verses
                              .map((verse) =>
                                  typeof verse === "string"
                                      ? verse
                                      : typeof verse?.text === "string"
                                        ? verse.text
                                        : "",
                              )
                              .filter(Boolean)
                        : [];
                    songs.push({
                        id,
                        title:
                            typeof content.title === "string"
                                ? content.title
                                : "Untitled song",
                        artist:
                            typeof content.artist === "string"
                                ? content.artist
                                : typeof content.author === "string"
                                  ? content.author
                                  : "",
                        lyrics,
                        verses,
                        churchId:
                            typeof content.churchId === "string"
                                ? content.churchId
                                : "",
                    });
                }
                cursor.continue();
            };
            transaction.oncomplete = () =>
                resolve({ songs, missing, duplicates, limited });
            transaction.onerror = () =>
                reject(
                    Error(
                        "The browser could not read the song cache. No data was changed.",
                    ),
                );
            transaction.onabort = () =>
                reject(
                    Error(
                        "Reading the song cache was interrupted. No data was changed.",
                    ),
                );
        });
        database.close();
        database = null;
        if (!host.isConnected) return;
        const songs = result.songs.sort((a, b) =>
            a.title.localeCompare(b.title),
        );
        const withLyrics = songs.filter((song) => song.lyrics.trim()).length;
        body.replaceChildren();
        body.append(
            element(
                "p",
                importing
                    ? "These are cached songs, not a verified online account total. Only song fields are transferred to Stream Assets, after you click Review. Passwords and sign-in tokens stay here."
                    : "These are cached songs, not a verified online account total. Open My Library → Songs and let it finish loading before checking. This trial makes no network requests and does not read sign-in tokens.",
                "notice",
            ),
        );
        if (result.limited)
            body.append(
                element(
                    "p",
                    "Stopped at 20,000 cached songs. This result is incomplete.",
                    "notice warning",
                ),
            );
        const churches = new Set(
            songs.map((song) => song.churchId).filter(Boolean),
        );
        if (churches.size > 1)
            body.append(
                element(
                    "p",
                    "The cache contains records from more than one church/workspace. We must check the correct workspace before any future import.",
                    "notice warning",
                ),
            );
        const metrics = element("div", undefined, "metrics");
        for (const [value, label] of [
            [songs.length, "Cached songs found"],
            [withLyrics, "With raw lyrics"],
            [songs.length - withLyrics, "Need lyric review"],
        ]) {
            const metric = element("div", undefined, "metric");
            metric.append(
                element("strong", String(value)),
                element("span", label),
            );
            metrics.append(metric);
        }
        body.append(metrics);
        if (result.missing || result.duplicates)
            body.append(
                element(
                    "p",
                    `${result.missing} unrecognised records · ${result.duplicates} duplicate source IDs skipped`,
                    "notice warning",
                ),
            );
        if (!songs.length) {
            body.append(
                element(
                    "p",
                    "No saved songs were found in this browser cache. Open My Library → Songs in this browser profile, wait for it to load, then run the trial again.",
                    "empty",
                ),
            );
            return;
        }
        const workspace = element("div", undefined, "workspace"),
            library = element("div"),
            detail = element("section", undefined, "detail");
        detail.setAttribute("aria-label", "Selected song details");
        const search = element("input");
        search.type = "search";
        search.placeholder = "Find a cached song…";
        search.setAttribute("aria-label", "Search cached songs");
        const list = element("div", undefined, "songs");
        list.setAttribute("aria-label", "Cached songs");
        library.append(search, list);
        workspace.append(library, detail);
        body.append(workspace);
        let selected;
        function choose(song) {
            selected = song;
            for (const button of list.querySelectorAll("button"))
                button.setAttribute(
                    "aria-pressed",
                    String(button.dataset.songId === song.id),
                );
            detail.replaceChildren(
                element("h2", song.title),
                element("p", song.artist || "No artist credit stored"),
            );
            const raw = song.lyrics || song.verses.join("\n\n");
            if (!song.lyrics && song.verses.length)
                detail.append(
                    element(
                        "p",
                        "Raw lyrics are absent. This preview uses the cached verse array and needs review.",
                        "notice warning",
                    ),
                );
            const text = element(
                "pre",
                raw || "No readable lyrics are stored for this song.",
                "lyrics",
            );
            text.setAttribute("aria-label", "Cached song lyrics");
            detail.append(
                element(
                    "small",
                    `${raw ? raw.split(/\r\n|\n|\r/).length : 0} lyric lines · ${song.verses.length} cached verse sections. Blank lines and section markers below are preserved.`,
                ),
                text,
            );
        }
        function render() {
            const query = search.value.trim().toLowerCase();
            const filtered = songs.filter((song) =>
                `${song.title} ${song.artist}`.toLowerCase().includes(query),
            );
            list.replaceChildren();
            for (const song of filtered.slice(0, 250)) {
                const button = element("button", undefined, "song");
                button.dataset.songId = song.id;
                button.setAttribute(
                    "aria-pressed",
                    String(selected?.id === song.id),
                );
                button.append(
                    element("strong", song.title),
                    element("small", song.artist || "No artist credit"),
                );
                button.addEventListener("click", () => choose(song));
                list.append(button);
            }
            if (filtered.length > 250)
                list.append(
                    element(
                        "p",
                        `Showing 250 of ${filtered.length}. Search by title or artist to inspect another song.`,
                        "empty",
                    ),
                );
            if (!filtered.length)
                list.append(element("p", "No matching songs.", "empty"));
        }
        search.addEventListener("input", render);
        render();
        choose(songs[0]);
        if (importing) {
            const payload = {
                source: "cloudofworship",
                version: 1,
                cache_complete: false,
                cached_count: songs.length,
                limited: result.limited,
                songs: songs.map((song) => ({
                    id: song.id,
                    title: song.title,
                    artist: song.artist,
                    lyrics: song.lyrics || song.verses.join("\n\n"),
                    churchId: song.churchId,
                })),
            };
            const actions = element("div"),
                send = element("button", "Review in Stream Assets"),
                download = element("button", "Download transfer file"),
                status = element("p", "");
            status.setAttribute("role", "status");
            let cancelTransfer = () => {};
            transferCleanup = () => cancelTransfer();
            send.addEventListener("click", () => {
                cancelTransfer();
                let destination;
                try {
                    destination = new URL(options.destination);
                    if (
                        destination.protocol !== "https:" &&
                        !(
                            destination.protocol === "http:" &&
                            ["localhost", "127.0.0.1"].includes(
                                destination.hostname,
                            )
                        )
                    )
                        throw Error();
                } catch {
                    status.textContent =
                        "The Stream Assets destination is invalid. Create a fresh bookmark from Stream Assets.";
                    return;
                }
                const encoded = JSON.stringify(payload);
                if (
                    new Blob([encoded]).size > 8 * 1024 * 1024 ||
                    songs.length > 5000
                ) {
                    status.textContent =
                        "This cache is too large for one transfer. Download the transfer file so its size can be reviewed.";
                    return;
                }
                const nonce = crypto.randomUUID();
                destination.searchParams.set("bridge", nonce);
                const popup = window.open(
                    destination.href,
                    "stream-assets-song-import",
                );
                if (!popup) {
                    status.textContent =
                        "The review window did not open. Allow this popup or download the transfer file and open Import songs in Stream Assets.";
                    return;
                }
                send.disabled = true;
                status.textContent =
                    "Waiting for Stream Assets. Sign in there if prompted. No songs have been imported.";
                const receive = (event) => {
                    if (
                        event.origin !== destination.origin ||
                        event.source !== popup ||
                        event.data?.nonce !== nonce
                    )
                        return;
                    if (event.data.type === "stream-assets-song-import-ready")
                        popup.postMessage(
                            {
                                type: "stream-assets-song-import-payload",
                                nonce,
                                payload,
                            },
                            destination.origin,
                        );
                    if (
                        event.data.type === "stream-assets-song-import-received"
                    ) {
                        cancelTransfer();
                        status.textContent =
                            "Songs sent for review. Choose the songs and confirm the import in Stream Assets.";
                    }
                };
                const timer = setTimeout(
                    () => {
                        cancelTransfer();
                        status.textContent =
                            "The connection timed out. Click Review again or use the transfer file.";
                    },
                    5 * 60 * 1000,
                );
                cancelTransfer = () => {
                    window.removeEventListener("message", receive);
                    clearTimeout(timer);
                    send.disabled = false;
                };
                window.addEventListener("message", receive);
                popup.focus();
            });
            download.addEventListener("click", () => {
                const url = URL.createObjectURL(
                    new Blob([JSON.stringify(payload)], {
                        type: "application/json",
                    }),
                );
                const link = document.createElement("a");
                link.href = url;
                link.download = "cloud-of-worship-songs.json";
                link.click();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
                status.textContent =
                    "Transfer file downloaded. In Stream Assets → Songs → Import songs, choose this file.";
            });
            actions.append(send, download, status);
            footer.append(actions);
            close.addEventListener("click", () => cancelTransfer());
            return;
        }
        const copy = element("button", "Copy check summary"),
            copyStatus = element("span", "", "copy-status");
        copyStatus.setAttribute("role", "status");
        copy.addEventListener("click", async () => {
            const summary = `Cloud of Worship read-only song trial\nCached songs: ${songs.length}${result.limited ? " (incomplete, limit reached)" : ""}\nWith raw lyrics: ${withLyrics}\nNeed lyric review: ${songs.length - withLyrics}\nSelected: ${selected.title}\nArtist: ${selected.artist || "Not stored"}\nCached verse sections: ${selected.verses.length}\nOnline completeness: not verified\nLyrics match Cloud of Worship: [please confirm]`;
            try {
                await navigator.clipboard.writeText(summary);
                copyStatus.textContent =
                    "Summary copied. Paste it into the chat.";
            } catch {
                copyStatus.textContent = `Cached songs: ${songs.length}; with raw lyrics: ${withLyrics}. Please tell us these counts and whether the selected lyrics match.`;
            }
        });
        const actions = element("div");
        actions.append(copy, copyStatus);
        footer.append(actions);
    } catch (error) {
        if (host.isConnected) {
            body.replaceChildren(
                element(
                    "p",
                    error.message || "The cache could not be read.",
                    "notice error",
                ),
            );
        }
    } finally {
        database?.close();
    }
}

const bookmark = document.getElementById("trial-bookmark");
if (bookmark) {
    bookmark.href =
        "javascript:" +
        encodeURIComponent(
            "void (" + inspectCloudSongLibrary.toString() + ")()",
        );
    bookmark.addEventListener("click", (event) => {
        event.preventDefault();
        document.getElementById("bookmark-help").hidden = false;
    });
}
