# CuePath Programme recording and streaming

Implementation scope · 23 December 2026

## Operator flow

Outputs offers two independent actions from every Studio section. Both use the finished picture and enabled Programme audio on the existing private output link. Send Live controls the content. Preview and local monitoring remain private.

- **Record programme** is optional and writes directly to the editor’s computer. Choose a folder, start recording and stop to save an MP4 in a separate session folder. The folder and file use the editor’s local start date and time, for example `cuepath-2026-12-23_09-15-30/output-2026-12-23_09-15-30.mp4`. Recording requires no Egress session, server-side media archive or download.
- **Stream programme** uses LiveKit Web Egress. Choose either YouTube or Facebook, confirm the destination and start. The server opens the ordinary audience output URL and sends its rendered picture and sound to that destination.
- Either action can run alone. When both run, each has its own status and Stop control.

## Six-second buffer and resume

Preserve the output link’s existing automatic delivery decision. When a buffered run starts, the output shows standby until it has six seconds of playable media. Egress and local capture consume the same audience output, so each inherits that delay once. When the link uses immediate delivery, both follow immediate delivery. Projector routing stays independent.

Buffered frames give the receiver a cushion during a brief interruption while playable media remains. Test source loss, late segments and recovery separately. Missing source footage cannot be reconstructed. A destination disconnect or failed Egress job also needs delivery recovery. Do not present the six-second delay as an end-to-end latency guarantee or guaranteed uninterrupted playback.

## Implementation

1. The editor grants folder access and starts recording in Outputs. A dedicated server renderer reads the existing audience output and streams fragmented MP4 (H.264/AAC) chunks to Studio over an authenticated response. Write bounded, recoverable segments to the chosen folder and finalise locally. Handle low disk space, revoked permission and browser termination. After a crash, offer recovery of completed segments and require explicit action to resume capture.
2. For streaming, validate operator permissions and entitlement on the server. Resolve the correct workspace/operator Programme, keep private URLs and stream keys out of logs, and send to one authorised platform ingest endpoint. Verify Web Egress provisioning, media reachability and audio playback with the deployed service.
3. Persist streaming control state, including operator, output identity, destination, job ID, generation, timestamps and stop intent. Reconcile provider events with actual job status. On Studio reload, attach to the existing healthy job. On job failure, use bounded recovery and report any gap. Guard against duplicate starts, stale callbacks and restarting after explicit Stop. Handle destination errors independently of local recording.
4. Distinguish sending to a destination from confirmed public broadcast. Document each platform’s final publish/end steps. Start and Stop never replay Send Live.

## Acceptance and capacity

- Exercise immediate output and the six-second buffered path. Compare a timestamped cue and audio marker on the existing output link, the local file and the destination receiver. Allow for additional platform latency; check that CuePath has introduced no second buffer. Test interruptions shorter and longer than the available buffer.
- Record a two-hour disposable Programme. Verify picture, audio sync, bounded memory, finalisation and recovery after disk or browser failure. Interrupt local recording while a stream is active and confirm the stream continues.
- Test each destination independently with an authorised account. Verify bad credentials, duplicate clicks, operator reload, interrupted delivery, worker restart and explicit stop while local recording continues. Exercise workspace isolation and key rotation.
- Measure local CPU, disk throughput and file size for recording. For streaming, measure worker capacity, startup time, dropped frames, bandwidth and cost per active Egress job. Account separately for the existing buffer workers. Enable each capability after its tests pass.

[Existing output renderer](../../resources/js/Pages/Output.vue) · [Programme buffer](../../app/ProgrammeBuffer.php) · [LiveKit Web Egress](https://docs.livekit.io/transport/media/ingress-egress/egress/composite-recording/)

## Service configuration

Local recording uses one Chrome renderer and one streaming HTTP worker per active session. Set `STUDIO_LOCAL_RECORDING_ENABLED` after verifying Chrome, Node, HTTP streaming without proxy buffering, and sufficient spare request workers to serve the output and Stop requests. `STUDIO_RECORDING_SLOTS` limits concurrent recordings (default one); `STUDIO_RECORDING_NODE` may specify the Node executable. To calibrate a recording host where the picture consistently leads the sound, compare a recorded clip with its source, then set `STUDIO_RECORDING_PICTURE_DELAY_MS` to the measured lead (0–1000 ms, default 0). With a nonzero value the renderer requires FFmpeg on its PATH or a configured executable in `STUDIO_RECORDING_FFMPEG` and shifts MP4 video timestamps by stream copy. The camera delivery buffer and live outputs use their original timing. Each recording session has a six-hour ceiling. Leave room on disk for both the chunks and the finished file during finalisation.

Set `STUDIO_EGRESS_OUTPUT_ORIGIN` to the HTTPS Studio origin reachable by the Egress worker. Provision Web Egress on the LiveKit installation configured for Studio audio and enable `STUDIO_EGRESS_ENABLED` after checking private test broadcasts. Run the Laravel scheduler for background reconciliation when Studio is closed. The operator selects a fixed 720p30 or 1080p30 Programme profile. Live camera quality can adapt upstream when the publisher and receiving connection support it.
