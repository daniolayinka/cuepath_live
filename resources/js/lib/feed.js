import { ref, onUnmounted, watch, toValue } from "vue";
import Echo from "laravel-echo";
import Pusher from "pusher-js";
export function useLiveFeed(url, token, settings, initial) {
    const clockOffset = ref(0);
    const reachable = ref(null);
    const responseState = ref("checking");
    let slowResponses = 0;
    const programmeBuffer = ref(null);
    const state = ref(initial),
        connection = ref("Connecting"),
        revoked = ref(false);
    let channel = null;
    let stopped = false,
        echo = null,
        busy = false,
        generation = 0;
    const closed = ref(false);
    const closingAt = ref(null);
    const audienceClosed = ref(null);
    const receive = (data, g = generation) => {
        if (data.output_access_changed || data.outputs_closed || data.outputs_reopened) {
            if (g === generation) sync();
            return;
        }
        if (closed.value) return;
        if (
            g === generation &&
            !revoked.value &&
            (!state.value ||
                data.revision > state.value.revision ||
                (data.revision === state.value.revision &&
                    data.entitlement !== undefined &&
                    data.entitlement !== state.value.entitlement))
        )
            state.value = data;
    };
    async function sync() {
        if (stopped || busy) return;
        const g = generation;
        busy = true;
        try {
            const sentAt = Date.now();
            const endpoint = new URL(toValue(url), location.href);
            if (state.value) {
                endpoint.searchParams.set("revision", state.value.revision);
                if (state.value.entitlement)
                    endpoint.searchParams.set(
                        "entitlement",
                        state.value.entitlement,
                    );
            }
            const r = await fetch(endpoint, {
                cache: "no-store",
                signal: AbortSignal.timeout(8000),
                headers: { Accept: "application/json" },
            });
            if (g !== generation) return;
            if (r.status === 423) {
                closingAt.value = null;
                closed.value = true;
                programmeBuffer.value = null;
                state.value = null;
                reachable.value = true;
                connection.value = "Outputs closed";
                return;
            }
            if (r.status === 404 || r.status === 410) {
                revoke(g);
                return;
            }
            if (!r.ok) {
                responseState.value = r.status === 401 || r.status === 403 ? "access" : "server-error";
                reachable.value = false;
                slowResponses = 0;
                connection.value = "Reconnecting";
                return;
            }
            const data = await r.json();
            if (g !== generation) return;
            if (Number.isFinite(data.server_time))
                clockOffset.value =
                    data.server_time - (sentAt + Date.now()) / 2;
            if (!Number.isFinite(data.server_time))
                throw Error("Missing server acknowledgement");
            closingAt.value = Number(data.output_closing_at) || null;
            closed.value = false;
            if ("audience_closed" in data) audienceClosed.value = data.audience_closed;
            if ("programme_buffer" in data) programmeBuffer.value = data.programme_buffer;
            slowResponses = Date.now() - sentAt >= 1500 ? slowResponses + 1 : 0;
            responseState.value = slowResponses >= 2 ? "slow" : "connected";
            reachable.value = true;
            if (!data.unchanged) receive(data, g);
            connection.value =
                echo?.connector?.pusher?.connection?.state === "connected"
                    ? "Connected"
                    : "Connected · syncing";
        } catch {
            if (g === generation) {
                reachable.value = false;
                connection.value = "Reconnecting";
                responseState.value = "unconfirmed";
                slowResponses = 0;
            }
        } finally {
            busy = false;
        }
    }
    function revoke(g) {
        if (g !== generation) return;
        responseState.value = "expired";
        closingAt.value = null;
        revoked.value = true;
        programmeBuffer.value = null;
        state.value = null;
        stopped = true;
        connection.value = "Link expired";
        echo?.disconnect();
    }
    function connect() {
        responseState.value = "checking";
        slowResponses = 0;
        generation++;
        const g = generation;
        stopped = false;
        revoked.value = false;
        closed.value = false;
        echo?.disconnect();
        channel?.close();
        channel =
            typeof BroadcastChannel === "function"
                ? new BroadcastChannel(`cuepath.output.${toValue(token)}`)
                : null;
        if (channel) channel.onmessage = (event) => receive(event.data, g);
        echo = null;
        if (settings?.key) {
            window.Pusher = Pusher;
            echo = new Echo({
                broadcaster: "reverb",
                key: settings.key,
                wsHost: settings.host,
                wsPort: settings.port,
                wssPort: settings.port,
                forceTLS: settings.scheme === "https",
                enabledTransports: ["ws", "wss"],
                disableStats: true,
            });
            echo.channel(`output.${toValue(token)}`)
                .listen(".live.changed", (data) => receive(data, g))
                .listen(".output.revoked", () => revoke(g));
            echo.connector.pusher.connection.bind("connected", () => {
                if (g === generation) {
                    connection.value = "Connected";
                    sync();
                }
            });
            echo.connector.pusher.connection.bind("disconnected", () => {
                if (g === generation) connection.value = "Reconnecting";
            });
        }
        sync();
    }
    watch(() => toValue(token), connect, { immediate: true });
    watch(state, (value) => {
        if (value && !revoked.value)
            channel?.postMessage(JSON.parse(JSON.stringify(value)));
    });
    const timer = setInterval(sync, 2000);
    onUnmounted(() => {
        stopped = true;
        generation++;
        clearInterval(timer);
        channel?.close();
        echo?.disconnect();
    });
    return { closingAt, closed, audienceClosed, programmeBuffer, responseState, reachable, state, connection, revoked, sync, clockOffset };
}
