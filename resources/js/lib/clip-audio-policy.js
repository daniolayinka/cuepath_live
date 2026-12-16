// Invoke commitClip only after the Live take is acknowledged. Preview-player
// events must never be forwarded here. Playback IDs reject stale callbacks.
export function createClipAudioPolicy(audio, state) {
    Object.assign(state, {
        playbackId: null,
        clipAudioEnabled: false,
        clipPlayback: "stopped",
        clipMuted: false,
        mainReduction: 0.25,
        mainRestoredManually: false,
    });
    function reconcile() {
        const audible =
            state.clipAudioEnabled &&
            state.clipPlayback === "playing" &&
            !state.clipMuted;
        audio.setProgrammeSource(
            audible ? "mix" : "main",
            audible
                ? {
                      mainReduction: state.mainRestoredManually
                          ? 1
                          : state.mainReduction,
                      restoreMain: state.mainRestoredManually,
                  }
                : {},
        );
    }
    async function commitClip({ playbackId, audioEnabled }) {
        if (
            typeof playbackId !== "string" ||
            !playbackId ||
            typeof audioEnabled !== "boolean"
        )
            throw new Error(
                "Commit a specific Live clip with an explicit audio choice.",
            );
        state.playbackId = playbackId;
        state.clipAudioEnabled = audioEnabled;
        state.clipPlayback = "connecting";
        state.mainRestoredManually = false;
        // An explicit channel mute stays in force across clip replacement.
        reconcile();
        if (audio.getListeningTo() === "preview") await audio.listenTo("off");
    }
    function observe({ playbackId, status }) {
        if (playbackId !== state.playbackId) return false;
        if (
            !["playing", "paused", "ended", "stopped", "unavailable"].includes(
                status,
            )
        )
            throw new Error("Use an observed clip playback state.");
        state.clipPlayback = status;
        reconcile();
        return true;
    }
    function setClipMuted(value) {
        if (typeof value !== "boolean")
            throw new Error("Choose an explicit clip mute state.");
        state.clipMuted = value;
        audio.setChannelMuted("clip", value);
        reconcile();
    }
    function setMainMuted(value) {
        audio.setChannelMuted("main", value);
    }
    function setMainReduction(value) {
        if (
            typeof value !== "number" ||
            !Number.isFinite(value) ||
            value < 0 ||
            value >= 1
        )
            throw new Error("Choose a Main reduction below its normal level.");
        state.mainReduction = value;
        reconcile();
    }
    function restoreMain() {
        state.mainRestoredManually = true;
        reconcile();
    }
    function clearClip() {
        state.playbackId = null;
        state.clipAudioEnabled = false;
        state.clipPlayback = "stopped";
        state.mainRestoredManually = false;
        reconcile();
    }
    return {
        commitClip,
        observe,
        setClipMuted,
        setMainMuted,
        setMainReduction,
        restoreMain,
        clearClip,
    };
}
