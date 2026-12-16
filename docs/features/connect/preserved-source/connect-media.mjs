/** Dedicated LiveKit composition worker. Run with: npm run connect:media */
import http from "node:http";
import { createHmac, timingSafeEqual, randomUUID } from "node:crypto";
import {
    AccessToken,
    RoomServiceClient,
    TrackSource,
} from "livekit-server-sdk";
import { chromium } from "playwright-core";

const secret = process.env.CONNECT_MEDIA_SECRET || "";
const livekitUrl = process.env.LIVEKIT_URL || "";
const appUrl = process.env.CONNECT_APP_URL || process.env.APP_URL || "";
const apiKey = process.env.LIVEKIT_API_KEY,
    apiSecret = process.env.LIVEKIT_API_SECRET;
if (secret.length < 32 || !livekitUrl || !apiKey || !apiSecret || !appUrl)
    throw new Error(
        "Set CONNECT_MEDIA_SECRET (32+ characters), LIVEKIT_URL, LIVEKIT_API_KEY, LIVEKIT_API_SECRET and CONNECT_APP_URL before starting the worker.",
    );
const rooms = new RoomServiceClient(
    livekitUrl.replace(/^ws/, "http"),
    apiKey,
    apiSecret,
);
const sessions = new Map();
const signature = (timestamp, path, body) =>
    createHmac("sha256", secret)
        .update(`${timestamp}.${path}.${body}`)
        .digest("hex");
const equal = (a, b) =>
    a.length === b.length && timingSafeEqual(Buffer.from(a), Buffer.from(b));
const roomName = (session, kind) =>
    `cuepath-${session.id}-${session.generation}-${kind}`;
const maxMeetings = Number(process.env.CONNECT_COMPOSITOR_MEETING_LIMIT || 2);
let shuttingDown = false;
function requireSession(data) {
    const session = sessions.get(data.meeting_id);
    if (!session || session.generation !== data.generation || session.closed)
        throw new Error("Unknown or stale Meeting generation");
    return session;
}
async function token(
    session,
    kind,
    identity,
    { publish = false, subscribe = false, sources = [] } = {},
) {
    const access = new AccessToken(apiKey, apiSecret, { identity, ttl: 60 });
    access.addGrant({
        roomJoin: true,
        room: roomName(session, kind),
        canPublish: publish,
        canSubscribe: subscribe,
        canPublishData: false,
        canUpdateOwnMetadata: false,
        ...(publish ? { canPublishSources: sources } : {}),
    });
    return access.toJwt();
}
async function callback(session, data) {
    const body = JSON.stringify({
        event_id: randomUUID(),
        meeting_id: session.id,
        generation: session.generation,
        ...data,
    });
    const timestamp = String(Math.floor(Date.now() / 1000)),
        path = "/connect/media/events";
    const result = await fetch(new URL(path, appUrl), {
        method: "POST",
        body,
        headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-Connect-Timestamp": timestamp,
            "X-Connect-Signature": signature(timestamp, path, body),
        },
        signal: AbortSignal.timeout(5000),
    });
    if (!result.ok)
        throw new Error(`Application rejected media event (${result.status})`);
}
async function apply(session, value, programme = null) {
    // Stop old audio first. Never overlap community microphones during replacement.
    if (session.selection)
        await session.pages
            .get("feed")
            ?.evaluate(() => window.connectRenderer.apply(null));
    await session.pages
        .get("feed")
        ?.evaluate((value) => window.connectRenderer.apply(value), value);
    await session.pages
        .get("minus")
        ?.evaluate(
            ([value, programme]) =>
                window.connectRenderer.apply(value, programme),
            [value, programme],
        );
    await session.pages
        .get("programme")
        ?.evaluate(
            ([value, programme]) =>
                window.connectRenderer.apply(value, programme),
            [value, programme],
        );
    session.selection = value;
}
async function close(session) {
    if (session.closing) return session.closing;
    session.closed = true;
    session.ready = false;
    clearInterval(session.heartbeat);
    session.closing = (async () => {
        await Promise.all(
            [...session.pages.values()].map((page) =>
                page.close().catch(() => {}),
            ),
        );
        await session.browser?.close().catch(() => {});
        await Promise.all(
            ["backstage", "feed", "programme", "minus"].map((kind) =>
                rooms.deleteRoom(roomName(session, kind)).catch(() => {}),
            ),
        );
        if (sessions.get(session.id) === session) sessions.delete(session.id);
    })();
    return session.closing;
}
async function initialise(session, renderUrls) {
    try {
        for (const kind of ["backstage", "feed", "programme", "minus"])
            await rooms.createRoom({
                name: roomName(session, kind),
                emptyTimeout: 60,
                departureTimeout: 10,
                metadata: JSON.stringify({
                    meeting_id: session.id,
                    generation: session.generation,
                }),
            });
        if (session.closed) return;
        session.stage = "launching compositor";
        session.browser = await chromium.launch({
            headless: true,
            ignoreDefaultArgs: ["--mute-audio"],
            channel: process.env.CONNECT_CHROMIUM_CHANNEL || "chrome",
            args: [
                "--autoplay-policy=no-user-gesture-required",
                "--auto-accept-this-tab-capture",
                "--enable-usermedia-screen-capturing",
                "--allow-http-screen-capture",
                "--disable-dev-shm-usage",
            ],
        });
        const context = await session.browser.newContext({
            viewport: {
                width: Number(process.env.CONNECT_COMPOSITOR_WIDTH || 1280),
                height: Number(process.env.CONNECT_COMPOSITOR_HEIGHT || 720),
            },
            ignoreHTTPSErrors: process.env.NODE_ENV !== "production",
        });
        // Feed is ready before the Programme and minus subscribers are started.
        for (const kind of ["feed", "programme", "minus"]) {
            const url = new URL(renderUrls[kind]);
            if (
                url.origin !== new URL(appUrl).origin ||
                !url.pathname.startsWith("/connect/render/")
            )
                throw new Error("Invalid controlled renderer URL");
            session.stage = `starting ${kind}`;
            const page = await context.newPage();
            session.pages.set(kind, page);
            await page.goto(url.href, {
                waitUntil: "domcontentloaded",
                timeout: 30000,
            });
            await page
                .getByRole("button", { name: "Start compositor" })
                .click();
            await page.waitForFunction(
                () => window.connectRenderer || window.connectRendererError,
                {},
                { timeout: 40000 },
            );
            const failure = await page.evaluate(
                () => window.connectRendererError,
            );
            if (failure) throw new Error(failure);
            await page.evaluate(() => window.connectRenderer.touch());
            session.readyPages.add(page);
            // Touch earlier pages during startup, without declaring the whole Meeting ready.
            for (const existing of session.pages.values())
                await existing.evaluate(() => window.connectRenderer?.touch());
        }
        session.stage = "ready";
        session.ready = true;
        await callback(session, { type: "heartbeat", ready: true });
    } catch (error) {
        console.error(
            `Connect compositor ${session.id} failed at ${session.stage}: ${error.message}`,
        );
        await callback(session, { type: "heartbeat", ready: false }).catch(
            () => {},
        );
        await close(session);
    }
}
async function execute(session, data) {
    if (session.closed || !session.ready)
        throw new Error("Compositor is not ready");
    if (session.commands.has(data.id)) return;
    if (data.revision <= session.revision)
        throw new Error("Stale production revision");
    if (Date.parse(data.expires_at) <= Date.now())
        throw new Error("Production command expired");
    session.commands.add(data.id);
    session.revision = data.revision;
    try {
        let selection = null;
        if (data.action === "take") {
            selection = {
                identity: data.media_identity,
                name: data.name || "Community contributor",
                camera: !!data.camera,
            };
            // participation_id is also carried explicitly by the application, never inferred from a track event.
            if (session.revoked.has(selection.identity))
                throw new Error("Contribution was revoked");
            const participant = await rooms.getParticipant(
                roomName(session, "backstage"),
                selection.identity,
            );
            if (
                !participant.tracks.some(
                    (track) =>
                        track.source === TrackSource.MICROPHONE && !track.muted,
                )
            )
                throw new Error("Contributor microphone is unavailable");
            if (
                selection.camera &&
                !participant.tracks.some(
                    (track) =>
                        track.source === TrackSource.CAMERA && !track.muted,
                )
            )
                throw new Error("Contributor camera is unavailable");
        }
        await apply(session, selection, data.programme || null);
        if (selection && session.revoked.has(selection.identity))
            throw new Error("Contribution was revoked during take");
        await callback(session, {
            type: "committed",
            command_id: data.id,
            revision: data.revision,
            output_ready: true,
            private_routes_excluded: true,
        });
        if (data.action === "end") await close(session);
    } catch (error) {
        await apply(session, null).catch(() => {});
        await callback(session, {
            type: "failed",
            command_id: data.id,
            revision: data.revision,
        }).catch(() => {});
        console.error(`Connect command ${data.id} failed: ${error.message}`);
    }
}
async function handle(path, data) {
    if (path === "/v1/meetings/start") {
        const existing = sessions.get(data.meeting_id);
        if (
            existing &&
            existing.generation === data.generation &&
            !existing.closed
        )
            return { accepted: true };
        if (existing) await close(existing);
        if (shuttingDown || sessions.size >= maxMeetings)
            throw new Error("Compositor capacity reached");
        const session = {
            id: data.meeting_id,
            generation: data.generation,
            selection: null,
            pages: new Map(),
            readyPages: new Set(),
            commands: new Set(),
            revoked: new Set(),
            revision: 0,
            ready: false,
            closed: false,
            chain: Promise.resolve(),
        };
        sessions.set(session.id, session);
        session.heartbeat = setInterval(async () => {
            try {
                for (const page of session.readyPages)
                    await page.evaluate(() => window.connectRenderer?.touch());
                if (session.selection) {
                    const contributor = await rooms.getParticipant(
                        roomName(session, "backstage"),
                        session.selection.identity,
                    );
                    if (
                        !contributor.tracks.some(
                            (track) => track.source === TrackSource.MICROPHONE,
                        ) ||
                        (session.selection.camera &&
                            !contributor.tracks.some(
                                (track) => track.source === TrackSource.CAMERA,
                            ))
                    ) {
                        throw new Error("Contributor tracks disconnected");
                    }
                }
                if (session.ready)
                    await callback(session, { type: "heartbeat", ready: true });
            } catch (error) {
                console.error(
                    `Connect compositor ${session.id} lease failed: ${error.message.split("\n")[0]}`,
                );
                await callback(session, {
                    type: "heartbeat",
                    ready: false,
                }).catch(() => {});
                await close(session);
            }
        }, 3000);
        void initialise(session, data.render_urls);
        return { accepted: true };
    }
    const session = requireSession(data);
    if (path === "/v1/status")
        return {
            ready: session.ready,
            closed: session.closed,
            stage: session.stage,
            pages: session.pages.size,
        };
    if (path === "/v1/renderer") {
        if (!["feed", "programme", "minus"].includes(data.kind))
            throw new Error("Invalid renderer");
        const publish = await token(session, data.kind, `worker:${data.kind}`, {
            publish: true,
            sources: [TrackSource.SCREEN_SHARE, TrackSource.SCREEN_SHARE_AUDIO],
        });
        const subscribe = await token(
            session,
            data.kind === "feed" ? "backstage" : "feed",
            `renderer:${data.kind}`,
            { subscribe: true },
        );
        return { url: livekitUrl, publish, subscribe };
    }
    if (path === "/v1/credentials") {
        if (!session.ready) throw new Error("Compositor is not ready");
        let kind,
            grants = { subscribe: true };
        if (data.capability === "contribution") {
            if (session.revoked.has(data.identity))
                throw new Error("Contribution was revoked");
            kind = "backstage";
            grants = {
                publish: true,
                sources: [TrackSource.MICROPHONE, TrackSource.CAMERA],
            };
        } else if (data.capability === "programme") kind = "programme";
        else if (data.capability === "contributor_return") {
            if (session.selection?.identity !== data.identity)
                throw new Error("Contributor is not on air");
            kind = "minus";
        } else if (data.capability === "monitor") kind = "backstage";
        else if (data.capability === "feed") {
            if (!session.selection) throw new Error("Feed is off air");
            kind = "feed";
        } else throw new Error("Unknown media capability");
        return {
            url: livekitUrl,
            protocol: "livekit",
            token: await token(session, kind, data.identity, grants),
        };
    }
    if (path === "/v1/readiness") {
        const participant = await rooms.getParticipant(
            roomName(session, "backstage"),
            data.identity,
        );
        const microphone = participant.tracks.some(
            (track) => track.source === TrackSource.MICROPHONE && !track.muted,
        );
        const camera =
            !data.camera ||
            participant.tracks.some(
                (track) => track.source === TrackSource.CAMERA && !track.muted,
            );
        return { ready: session.ready && microphone && camera };
    }
    if (path === "/v1/revoke") {
        session.revoked.add(data.identity);
        session.chain = session.chain.then(async () => {
            if (session.selection?.identity === data.identity)
                await apply(session, null);
            for (const [kind, identity] of [
                ["backstage", data.identity],
                ["minus", data.identity],
                ...(data.all_access
                    ? [["programme", data.audience_identity]]
                    : []),
            ]) {
                try {
                    await rooms.removeParticipant(
                        roomName(session, kind),
                        identity,
                        {
                            revokeTokenTs: BigInt(
                                Math.floor(Date.now() / 1000) + 1,
                            ),
                        },
                    );
                } catch (error) {
                    if (error.code !== "not_found" && error.status !== 404)
                        throw error;
                }
            }
        });
        await session.chain;
        return { revoked: true };
    }
    if (path === "/v1/commands") {
        session.chain = session.chain
            .then(() => execute(session, data))
            .catch((error) =>
                console.error(`Connect command rejected: ${error.message}`),
            );
        return { accepted: true };
    }
    if (path === "/v1/meetings/stop") {
        await close(session);
        return { stopped: true };
    }
    throw new Error("Unknown media endpoint");
}
const server = http.createServer(async (request, response) => {
    const json = (status, value) => {
        response.writeHead(status, {
            "Content-Type": "application/json",
            "Cache-Control": "no-store",
        });
        response.end(JSON.stringify(value));
    };
    if (request.method !== "POST") return json(405, { error: "POST required" });
    try {
        let body = "";
        for await (const chunk of request) {
            body += chunk;
            if (body.length > 65536) throw new Error("Request too large");
        }
        const timestamp = String(request.headers["x-connect-timestamp"] || ""),
            given = String(request.headers["x-connect-signature"] || "");
        if (
            !/^\d+$/.test(timestamp) ||
            Math.abs(Date.now() / 1000 - Number(timestamp)) > 60 ||
            !equal(signature(timestamp, request.url, body), given)
        )
            return json(401, { error: "Invalid request signature" });
        const data = JSON.parse(body);
        if (
            !Number.isSafeInteger(data.meeting_id) ||
            !/^[a-f0-9-]{36}$/.test(data.generation)
        )
            throw new Error("Invalid Meeting scope");
        json(200, await handle(request.url, data));
    } catch (error) {
        json(503, { error: error.message });
    }
});
server.listen(
    Number(process.env.CONNECT_MEDIA_PORT || 9009),
    process.env.CONNECT_MEDIA_HOST || "127.0.0.1",
    () => console.log("CuePath Connect media worker is listening."),
);
for (const signal of ["SIGTERM", "SIGINT"])
    process.on(signal, async () => {
        shuttingDown = true;
        server.close();
        for (const session of sessions.values()) await close(session);
        process.exit(0);
    });
