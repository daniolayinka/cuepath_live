> Historical design/implementation record. Current scope is defined by [Product direction](../../product/DIRECTION.md) and [Studio ownership](README.md). Connect is paused; central audio and Live Inputs remain active. Original proposals and branch names below are retained as dated context.

# Live Inputs, central audio and transcription: implementation handover

Prepared: 13 December 2026
Target: version 1.1 implementation agent
Status: product handover from ideation; this document does not claim implementation or media acceptance.

## Purpose and scope

CuePath should accept live pictures from remote feeds and local capture devices, use those pictures as the Programme background, and place its existing graphics over them. Sound normally comes separately from a sound card or microphone. A central Audio panel controls Programme sound, operator listening and the transcription source without coupling them together.

The user requested this handover for the implementation agent. Do not treat earlier discussion as permission to change code in this documentation task. Recheck the working tree and current implementation before starting development; parallel work exists, including Connect changes. Preserve unrelated work. Never run `migrate:fresh`.

## Product direction carried forward

| Area | Direction |
| --- | --- |
| Navigation | Add **Live Inputs** under the existing Media menu. Keep Videos for uploaded clips, YouTube and supported video-file links. |
| Organisation | Reuse source groups and the familiar library/editor layout. Keep the shared Preview and Live monitors. |
| Live picture | Capture-card, webcam and supported remote video become background sources. |
| Graphics | Lower thirds, excerpts, Bible, songs, ticker and transcript can appear over the background. Changing text sections must not unexpectedly replace the background. |
| Main audio | A separately selected sound card or microphone normally supplies Programme audio. Live video inputs do not automatically contribute audio. |
| Central controls | Provide an Audio panel listing available channels, their levels, Programme routing and local Listen selection. |
| Preview | A clip can be listened to before sending it Live without affecting outgoing Programme sound. |
| Programme listening | The operator can listen to the final outgoing mix, then turn listening off without muting the audience. |
| Transcription | Use a branch of the captured audio; listening selection must not change the transcription source. |
| Audience check | Open the actual audience/output link on another system and check picture and sound there. A built-in Return Listen feature is unnecessary for this scope. |

The new background sources must use the existing explicit BG behaviour: selecting or preparing a source and taking it Live are separate actions. Clearing or disabling a background must not leave a hidden source that reappears when another section opens.

## Proposed version 1.1 boundaries

These are implementation recommendations, not claims of settled capacity or completed features:

- Initially support two connected/prepared live inputs, with one selected background on Programme. Permit any supported combination rather than fixed link/card slots.
- Start with VDO.Ninja receive links and operating-system-exposed camera/capture devices. Do not accept arbitrary webpages as video players.
- Default operator listening to Off and select one listening channel at a time.
- Default transcription to Main input. An explicit Follow Programme option may be added if needed.
- Keep one selected Programme audio path for the initial release. Define an explicit policy for media clips with sound before implementation; do not silently mix all sources.
- Retain the browser-based Studio. Select a transport/composition solution through a real-media proof before promising every output is supported.

## Screens and controls

### Live Inputs

Use the left column for groups and saved sources, the centre for source setup/readiness, and the existing right column for Preview and Live.

Each source needs a name, type, connection state, Preview action, Send Live action, settings, reconnect and removal. Show Waiting for sender, Connecting, Ready, Interrupted, Permission required or Error as appropriate. Do not display duration, seeking or looping for a live camera feed.

For local devices, choose the video device explicitly. For VDO.Ninja, accept a receiver/view link; the phone uses its separate sender link. Do not expose private receiver links in screenshots, telemetry or public error messages.

### Central Audio panel

| Channel | Programme routing | Local listening |
| --- | --- | --- |
| Main input | Selected sound card/mic supplies Programme when that route is active. | Listen directly to the input. |
| Preview media | Never enters Programme merely because it is previewed or listened to. | Listen before sending Live. |
| Live Programme | The final outgoing mix, including the selected route and Programme gain/mute. | Listen to what CuePath is sending. |

Provide input-device selection, level meters, Programme gain/mute, local listening level, clear source labels, and transcription source/status/start/stop. Live Programme is a monitoring destination, not another input to mix back into itself.

Always distinguish these states visibly:

- **Programme source:** Main input / Media audio / None.
- **Programme:** Audio active / Muted / Input unavailable.
- **Listening to:** Main input / Preview / Programme / Off.
- **Transcription source:** Main input / Follow Programme, if supported.
- **Transcription:** Stopped / Listening / Reconnecting / Error.

Use icons alongside text and accessible pressed states. Do not use one ambiguous sound button for both audience mute and headphone listening. Meter activity does not by itself prove that audio is routed to Programme.

## Operator workflow

1. Select the sound card in Audio and check the input meter. The intended mixer/USB input remains selected; connecting a camera must not replace it.
2. Prepare a live picture and check it in Preview. Its audio is excluded by default.
3. Send the picture Live. Existing graphics remain usable over the background; main sound continues independently.
4. Load another source or clip into Preview. Live picture and audio remain unchanged.
5. Select Listen on Preview to check its sound through headphones. This changes local listening only.
6. When sending a clip Live, apply the explicit media-audio policy. Display the resulting Programme audio source.
7. Select Listen to Programme to check the outgoing mix. Turn Listen off when done; audience sound continues.
8. Start transcription from the selected transcription source. Show or hide transcript graphics without stopping recognition unless explicitly requested.
9. Check the actual output link on another system using headphones to avoid acoustic feedback.

Sending a clip Live must not silently preserve Preview listening in a way that creates duplicate local playback. Define the transition explicitly and test it. Returning from a clip must restore the intended main-audio route according to the selected policy.

## Audio and transcription architecture

```text
Capture card / webcam / remote video
                    |
             Background picture + CuePath graphics
                    |
             Programme video --------------------> Authorised outputs

Sound card / microphone -> capture once
                    |----> Programme routing/gain/mute -> Programme audio
                    |----> transcription preparation -> recognition service
                    `----> optional local input listening

Preview media audio ------------------------------> optional local listening
Preview media audio -> explicit take/routing ------> Programme audio
Final Programme audio ----------------------------> optional local listening
```

Capture the main device once within the owning Studio session and branch its audio. Prepare format/sample rate/chunks for the chosen transcription service without blocking Programme playback. Recognition outages or slow responses must not pause outgoing audio.

Programme mute, Listen and transcription start/stop are independent. Programme mute may leave transcription running; display both states clearly. If Follow Programme is implemented, specify whether it follows post-mute audio and how media transitions are handled. Never let headphone listening become the transcription input or be republished to Programme.

Avoid duplicate audio across Studio, OBS and output tabs. Define which session owns capture/publication and which output is responsible for audible playback. In OBS, use CuePath Programme audio or a separately configured sound-card input deliberately; enabling both paths duplicates sound.

Local Listen requires headphones when room microphones are open. It must not change the existing global USB/mixer input. A disappearing device produces a visible unavailable state; never silently fall back to the laptop microphone.

Persist device preference and routing preferences at an explicitly chosen scope. Re-enumerate devices and obtain browser permission as required; stored device identifiers are not globally portable. Do not automatically resume capture or transcription on a fresh login without the required consent/activation.

## Media transport and output proof

The earlier code review found generic video URLs treated as playable media, with a separate YouTube path. A VDO.Ninja viewer is a WebRTC receiver webpage, not a video-file URL. It needs a provider adapter rather than being assigned directly to an HTML video source. Recheck this baseline against the current branch before coding.

VDO.Ninja's iframe API is a possible integration path. Restrict allowed providers/origins, validate message origin and frame identity, and distinguish a missing sender from an unsupported source. An embedded iframe does not automatically expose its video/audio tracks to a browser canvas or unified compositor.

A local capture card yields a MediaStream in the acquiring browser. Sharing Studio state or a device ID does not transmit that stream to an OBS/projector browser on another system. Prove a delivery path: one acquisition/publisher session with authorised subscribers through a WebRTC relay/media service or suitable bridge. Laravel handles control and authorisation; it should not carry raw video frames over the application state channel.

Inspect the existing Connect media integration before choosing infrastructure. Reuse only where isolation, lifecycle, costs and output contracts are suitable; do not assume Connect's current implementation proves this feature. Keep Live Inputs independent of Community membership and Meeting management. Community Feed can later act as another source through an explicit integration.

Projector/OBS output pages must not request access to the operator's local capture hardware. They receive media and render clean output, without Studio controls. Independent output pages must not accidentally create unbounded duplicate upstream subscriptions.

Measure audio/video delay for local cards and remote feeds. A proposed manual delay control may help stable offsets; it cannot by itself solve variable network delay or growing clock drift. Verify synchronisation over a sustained session.

## Removal and failure behaviour

The prior review found deletion guarded when an asset is the current live background, plus slideshow-reference guards. The reported inability to remove Mobile was not conclusively reproduced. Recheck both client selection state and server references; do not label all removal failures as expected on-air protection.

- Allow inactive B to be removed while A remains Live.
- Explain active protection: “Currently Live. Stop or replace this source before removing.”
- Clear obsolete prepared references and dispose unused connections on allowed removal.
- Never stop unrelated Programme media or delete user content automatically.
- Keep input failure distinct from main-audio failure. A picture interruption must not implicitly mute an independently selected sound card.
- Define fallback picture, reconnect limits and whether recovery requires another take; do not unexpectedly publish a recovered source.
- Protect private links, scoped media credentials and device labels from public output and logs.

## Audience verification

The agreed practical check is a second system opening the actual audience link and checking picture and sound. Local Programme Listen confirms the outgoing mix, not physical speakers at another location.

Do not build Return Listen for version 1.1. Connection/playback indicators may help diagnosis, but cannot certify audible speakers. Record which output types and browsers were actually tested; build success is not media acceptance.

## Decisions the implementation agent must close

| Decision | Required outcome before shipping |
| --- | --- |
| Clip audio policy | Choose explicit Main input/Media audio switching or an equally clear policy; define take, end, pause, stop and failure behaviour. Automatic ducking/mixing is not agreed. |
| Transport | Prove local capture and remote sources on every claimed output, including another computer. Choose service/bridge and scoped access. |
| Capture ownership | Resolve multiple Studio tabs/team operators, publisher disconnect and reconnect without duplicate Programme audio. |
| Persistence | Define workspace/operator/browser scope for device choice, routing and source definitions. No silent permission or device fallback. |
| Transcription | Main input default; decide whether Follow Programme belongs in this release and its mute semantics. |
| Background transitions | Preserve graphics and define source readiness, explicit take, clearing and recovery behaviour. |
| Compatibility/capacity | Name tested Studio browsers, OBS browser engine, capture hardware, resolutions and simultaneous-input limit. |
| Operations | Set connection/relay budgets, input timeout, safe fallback, telemetry and service cost limits. |

## Acceptance checks

| ID | Check |
| --- | --- |
| LI01 | A valid VDO.Ninja receiver connects when its sender is available; an absent sender shows Waiting rather than a codec error. |
| LI02 | A supported capture card appears after permission and supplies video without replacing the selected main sound card. |
| LI03 | Two prepared sources can switch backgrounds while graphics remain available and main audio continues. |
| LI04 | Previewing/listening to B leaves A's live picture and audience audio unchanged. |
| AU01 | Only the selected Programme audio path reaches output; camera, Preview and monitoring audio do not leak into it. |
| AU02 | Listen switches between Main input, Preview, Programme and Off without overlapping local channels or muting Programme. |
| AU03 | Clip take/end/stop follows the documented audio policy, with no duplicate sound or unexpected main-input loss. |
| TR01 | Recognition uses the selected source; listening changes do not affect it. Hiding transcript text does not stop recognition. |
| TR02 | Recognition delay/failure leaves Programme audio and video running. Programme mute and recognition state remain distinguishable. |
| OP01 | Actual projector/OBS output on another system receives intended picture, graphics and audio; no operator controls or capture prompts appear. |
| OP02 | Reload, autoplay blocking, capture-device unplug/replug and sender loss produce honest states and controlled recovery. |
| OP03 | Sustained playback verifies synchronisation, resource use and reconnect behaviour on the claimed hardware/browser matrix. |
| RM01 | Inactive B can be removed while A stays Live. Active-source removal explains protection; stale references do not permanently block deletion. |

## Delivery evidence and references

Report application tests, real-device/browser checks and remote-output checks separately. Mark untested cases explicitly. No runtime tests were performed by writing this handover, and no feature implementation is claimed here.

- [VDO.Ninja iframe API](https://docs.vdo.ninja/guides/iframe-api-documentation)
- [Browser device capture and permission model](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia)
- [Connect handover and current verification boundaries](https://github.com/daniolayinka/cuepath_live/tree/connect-v1/docs/features/connect)

Validate provider and browser documentation against the chosen versions during implementation. This document carries the Studio discussion forward; it does not change Connect's agreed contribution or self-free audio rules.
