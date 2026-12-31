export function createSpeechSession(
    state,
    onFinal,
    env = window,
    onActivity = () => {},
    input = null,
) {
    const Recognition = env.SpeechRecognition || env.webkitSpeechRecognition;
    let stream, context, meterTimer, restartTimer, endTimer, recognition;
    let releaseInput, unbindInput;
    let wanted = false,
        generation = 0,
        sequence = 0,
        sessionId,
        groupId,
        ending = null,
        failures = 0,
        phrasesDisabled = false;
    const clear = () => {
        clearTimeout(restartTimer);
        clearTimeout(endTimer);
        clearInterval(meterTimer);
        unbindInput?.();
        unbindInput = null;
        releaseInput?.();
        releaseInput = null;
        stream = null;
        context?.close().catch(() => {});
        context = null;
        state.level = 0;
    };
    const finish = () => {
        recognition = null;
        clear();
        state.interim = "";
        if (ending) {
            state.status = ending;
            ending = null;
        }
    };
    async function bounded(promise, message, milliseconds) {
        let timer;
        try {
            return await Promise.race([
                promise,
                new Promise((_, reject) => {
                    timer = setTimeout(
                        () => reject(new Error(message)),
                        milliseconds,
                    );
                }),
            ]);
        } finally {
            clearTimeout(timer);
        }
    }
    async function check(language = state.language) {
        state.model = "checking";
        state.error = "";
        if (
            !env.isSecureContext ||
            !env.navigator.mediaDevices?.getUserMedia ||
            !Recognition ||
            !("processLocally" in Recognition.prototype) ||
            !Recognition.available ||
            !Recognition.install
        ) {
            state.model = "unsupported";
            return;
        }
        try {
            state.dictationPreferred = true;
            let result = await bounded(
                Recognition.available({
                    langs: [language],
                    processLocally: true,
                    quality: "dictation",
                }),
                "Language check timed out. Try again.",
                12000,
            );
            if (result === "unavailable") {
                state.dictationPreferred = false;
                result = await bounded(
                    Recognition.available({
                        langs: [language],
                        processLocally: true,
                    }),
                    "Language check timed out. Try again.",
                    12000,
                );
            }
            state.model = result;
        } catch (e) {
            state.model = "error";
            state.error = e.message;
        }
    }
    async function install() {
        state.model = "downloading";
        state.error = "";
        try {
            const ok = await bounded(
                Recognition.install({
                    langs: [state.language],
                    processLocally: true,
                    ...(state.dictationPreferred !== false
                        ? { quality: "dictation" }
                        : {}),
                }),
                "The download is taking longer than expected. Check again to see whether the pack is ready, or retry the download.",
                90000,
            );
            if (!ok)
                throw new Error(
                    "The language download did not finish. Check your connection and retry.",
                );
            await check();
        } catch (e) {
            state.model = "error";
            state.error = e.message;
        }
    }
    async function devices() {
        state.devices = (
            await env.navigator.mediaDevices.enumerateDevices()
        ).filter((d) => d.kind === "audioinput" && d.deviceId && !["default", "communications"].includes(d.deviceId));
    }
    async function allowDevices() {
        const media = env.navigator.mediaDevices;
        if (!media?.getUserMedia || !media.enumerateDevices)
            throw new Error("Open Studio over HTTPS in a browser that supports microphone access.");
        const permission = await media.getUserMedia({ audio: true, video: false });
        try {
            await devices();
        } finally {
            permission.getTracks().forEach((track) => track.stop());
        }
    }
    function cycle(token) {
        if (!wanted || token !== generation || !stream) return;
        const instance = new Recognition();
        recognition = instance;
        instance.lang = state.language;
        instance.processLocally = true;
        instance.continuous = true;
        instance.interimResults = true;
        state.hintsSupported =
            "phrases" in instance && !!env.SpeechRecognitionPhrase;
        state.hintsApplied = false;
        if (state.hintsSupported && !phrasesDisabled && state.hints?.trim()) {
            try {
                instance.phrases = state.hints
                    .split(/\n/)
                    .map((p) => p.trim())
                    .filter(Boolean)
                    .slice(0, 50)
                    .map(
                        (p) =>
                            new env.SpeechRecognitionPhrase(p.slice(0, 100), 3),
                    );
                state.hintsApplied = true;
            } catch {
                state.hintsApplied = false;
            }
        }
        if ("unspokenPunctuation" in instance)
            instance.unspokenPunctuation = true;
        instance.onspeechstart = onActivity;
        const completed = new Set();
        let began = Date.now();
        instance.onstart = () => {
            if (token !== generation || !wanted) {
                instance.stop();
                return;
            }
            state.status = "listening";
            began = Date.now();
        };
        instance.onresult = (event) => {
            if (token !== generation || recognition !== instance) return;
            let interim = "";
            for (let i = 0; i < event.results.length; i++) {
                const result = event.results[i];
                if (result.isFinal && !completed.has(i)) {
                    completed.add(i);
                    failures = 0;
                    const body = result[0].transcript.trim();
                    if (body)
                        onFinal({
                            id: env.crypto.randomUUID(),
                            session_id: sessionId,
                            groupId,
                            sequence: sequence++,
                            body,
                            language: state.language,
                            captured_at: new Date().toISOString(),
                        });
                } else if (!result.isFinal)
                    interim += result[0].transcript + " ";
            }
            state.interim = interim.trim();
            if (state.interim) onActivity();
        };
        instance.onerror = (event) => {
            if (token !== generation || recognition !== instance) return;
            if (
                token === generation &&
                event.error === "phrases-not-supported" &&
                state.hintsApplied &&
                !phrasesDisabled
            ) {
                phrasesDisabled = true;
                state.hintsApplied = false;
                instance.onerror = null;
                instance.abort();
                return;
            }
            if (
                token !== generation ||
                event.error === "no-speech" ||
                (event.error === "aborted" && !wanted)
            )
                return;
            wanted = false;
            state.status = "error";
            state.error =
                {
                    "not-allowed":
                        "Microphone access was denied. Allow it in your browser settings and retry.",
                    "audio-capture":
                        "The audio input is unavailable. Reconnect it and retry.",
                    "language-not-supported":
                        "The local language pack is unavailable. Check it in Audio setup.",
                    network:
                        "Local recognition failed. No online speech service was used. Please retry.",
                }[event.error] ||
                `Recognition stopped (${event.error}). Please retry.`;
            ++generation;
            instance.abort();
            clear();
            recognition = null;
        };
        instance.onend = () => {
            if (token !== generation || recognition !== instance) return;
            recognition = null;
            state.interim = "";
            if (wanted) {
                if (Date.now() - began < 2000 && ++failures >= 3) {
                    wanted = false;
                    state.status = "error";
                    state.error =
                        "Recognition repeatedly stopped. Check your audio input and retry.";
                    finish();
                } else {
                    state.status = "reconnecting";
                    restartTimer = setTimeout(() => cycle(token), 500);
                }
            } else finish();
        };
        try {
            instance.start(stream.getAudioTracks()[0]);
        } catch (e) {
            wanted = false;
            state.status = "error";
            state.error = e.message;
            finish();
        }
    }
    async function start(group) {
        if (wanted || state.status === "stopping") return;
        if (state.model !== "available") {
            state.error =
                "Prepare the local language pack in Audio setup first.";
            return;
        }
        if (!group) {
            state.error = "Create or select a transcript group first.";
            return;
        }
        if (state.status !== "paused" && state.status !== "error") {
            sessionId = env.crypto.randomUUID();
            sequence = 0;
            groupId = group;
        }
        if (groupId !== group) {
            sessionId = env.crypto.randomUUID();
            sequence = 0;
            groupId = group;
        }
        clear();
        wanted = true;
        ending = null;
        state.error = "";
        state.status = "starting";
        state.groupId = groupId;
        const token = ++generation;
        try {
            const lease = input
                ? await input.acquire()
                : await env.navigator.mediaDevices
                      .getUserMedia({
                          audio: {
                              ...(state.deviceId
                                  ? { deviceId: { exact: state.deviceId } }
                                  : {}),
                              channelCount: { ideal: 1 },
                              echoCancellation: {
                                  ideal: state.processing !== "mixer",
                              },
                              noiseSuppression: {
                                  ideal: state.processing !== "mixer",
                              },
                              autoGainControl: {
                                  ideal: state.processing !== "mixer",
                              },
                          },
                      })
                      .then((obtained) => ({
                          stream: obtained,
                          release: () =>
                              obtained
                                  .getTracks()
                                  .forEach((track) => track.stop()),
                      }));
            if (!wanted || token !== generation) {
                lease.release();
                return;
            }
            stream = lease.stream;
            releaseInput = lease.release;
            const track = stream.getAudioTracks()[0];
            if (!track || track.readyState !== "live" || lease.signal?.aborted)
                throw new Error("The selected audio input is unavailable.");
            state.deviceLabel = track.label;
            const disconnected = () => {
                ++generation;
                wanted = false;
                ending = null;
                recognition?.abort();
                finish();
                state.status = "error";
                state.error =
                    "Audio input disconnected. Reconnect it and retry.";
            };
            if (track.addEventListener) {
                track.addEventListener("ended", disconnected);
                unbindInput = () =>
                    track.removeEventListener("ended", disconnected);
            } else {
                const previous = track.onended;
                track.onended = disconnected;
                unbindInput = () => {
                    if (track.onended === disconnected)
                        track.onended = previous;
                };
            }
            lease.signal?.addEventListener("abort", disconnected, {
                once: true,
            });
            const unbindTrack = unbindInput;
            unbindInput = () => {
                unbindTrack();
                lease.signal?.removeEventListener("abort", disconnected);
            };
            // A live track is sufficient even if the browser cannot list other inputs.
            await devices().catch(() => {});
            if (!wanted || token !== generation) return;
            try {
                context = new env.AudioContext();
                await context.resume();
                const analyser = context.createAnalyser();
                analyser.fftSize = 256;
                context.createMediaStreamSource(stream).connect(analyser);
                const data = new Float32Array(analyser.fftSize);
                meterTimer = setInterval(() => {
                    analyser.getFloatTimeDomainData(data);
                    state.level = Math.min(
                        100,
                        Math.sqrt(
                            data.reduce((sum, n) => sum + n * n, 0) /
                                data.length,
                        ) * 500,
                    );
                }, 100);
            } catch {
                /* Recognition can continue if the optional level meter is unavailable. */
            }
            if (!wanted || token !== generation) return;
            cycle(token);
        } catch (e) {
            if (token !== generation || !wanted) return;
            wanted = false;
            clear();
            state.status = "error";
            state.error =
                e.name === "NotAllowedError"
                    ? "Microphone access was denied. Allow microphone access for this site and retry."
                    : `Could not open the audio input: ${e.message}`;
        }
    }
    function end(target) {
        wanted = false;
        clearTimeout(restartTimer);
        if (state.status === "starting" || !recognition) {
            ++generation;
            ending = target;
            finish();
            return;
        }
        ending = target;
        state.status = "stopping";
        try {
            recognition.stop();
        } catch {
            finish();
        }
        endTimer = setTimeout(() => {
            ++generation;
            recognition?.abort();
            finish();
        }, 2500);
    }
    function stop() {
        end("idle");
    }
    function pause() {
        end("paused");
    }
    return {
        check,
        install,
        devices,
        allowDevices,
        start,
        stop,
        pause,
        dispose() {
            ++generation;
            wanted = false;
            recognition?.abort();
            clear();
        },
    };
}
