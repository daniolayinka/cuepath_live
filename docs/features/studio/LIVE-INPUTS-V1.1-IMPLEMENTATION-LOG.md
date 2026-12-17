> Historical design/implementation record. Current scope is defined by [Product direction](../../product/DIRECTION.md) and [Studio ownership](README.md). Connect is paused; central audio and Live Inputs remain active. Original proposals and branch names below are retained as dated context.

# Version 1.1 Live Inputs and central Audio: implementation log

## PLAN CHANGE — 17 December 2026: user-approved audio monitoring and output separation

The user explicitly approved this revised Studio audio flow. This supersedes earlier video-only live-input audio and automatically sent Main behaviour in this historical log.

- Connecting a named Main input is local capture only. `Send Main to OBS` is a separate explicit setting, off by default. Monitoring and Main transcription can continue when sending is stopped. Delivery disconnect does not deliberately stop the private input.
- One local monitoring selection is active: Off, Main, Preview, or Live media. Local media monitoring is independent of outgoing mute/master gain. The selected monitoring output uses the browser's available speaker-selection API; unsupported selection reports an error rather than claiming it succeeded.
- OBS output receives enabled committed media audio plus explicitly sent Main. The existing Main reduction/mute policy remains. Preview audio and the local monitor are never republished.
- Projector output is always quiet, does not mount the Main audio receiver, and initial video mute is applied before metadata loads. It has no audio-enable control.
- VDO.Ninja receives its source audio. Camera/capture-card audio requires a separately selected, exact audio-device ID; there is no default microphone fallback. Existing source rooms can publish the associated audio track using a microphone-source grant. These remain independent of Main and Connect.
- This reuses the existing picture/Main delivery provider and dependencies. No new paid service, provisioning, recording or direct-streaming feature is introduced. Sending feed audio adds audio traffic on the existing transport.

The revised audio source was committed on `studio` at `afb563c`, included in the clean Studio handoff `fa6fd3d`. The user authorised reconciliation, merge and push to `version-1.1` for release preparation on 17 December 2026; final combined validation and release acceptance remain pending. This is not a `main` merge or deployment. Generated browser media, simulated transport and feature/unit checks are separate from real capture-card/sound-card, live VDO.Ninja sender, actual OBS/projector, output-device and second-system/sustained-sync acceptance. Those real media checks must not be inferred from historical proof entries below. No separate review app/database is started for this work.

Verification for this change: SQLite and dedicated MySQL audio/picture suites each passed 18 tests / 230 assertions. The JavaScript set passed 32 tests with one optional source-document test skipped; the focused generated-media browser checks passed 3/3, including reconnecting with saved send intent remaining local, stopping sending without stopping borrowed transcription tracks, silent projector, and independent feed monitoring/output mute. A Chrome startup timeout on one intermediate rerun occurred before tests executed; the subsequent focused rerun passed. These browser checks use simulated transport, not provider acceptance. The running signed-in app visibly exposes the separate Send Main, Monitor channels and monitor-output setup; no device capture or user Programme changes were made for that inspection.

Known acceptance limits: a VDO.Ninja audio track that becomes available only after taking a video-only source requires sending that source Live again to enable its audio. Camera/card audio remains opt-in. Actual sender track-loss behaviour, sound-card/output-device support and OBS listening must be verified with real devices before declaring the flow accepted.



Started: 13 December 2026. Branch: `connect-v1`. Status: bounded proof in progress; no feature release or media acceptance claimed.

## Current status

Bounded local audio, configured LiveKit track delivery, actual VDO.Ninja generated-sender receiver checks, and a dedicated composed-Programme candidate proof have passed. Shared capture/audio engines, the accepted clip transition policy and a disabled-by-default source/ownership server foundation are implemented locally. Current checks: **43 JavaScript unit tests; 72 application feature tests / 769 assertions; scoped Pint and syntax/diff checks passed; a temporary-directory production build passed.** Studio UI integration and all physical-device/actual OBS/projector/second-system/sustained-sync gates remain open. Production output topology is pending a user choice; no deployment has occurred.

## Baseline and working rules

The [handover](LIVE-INPUTS-AND-CENTRAL-AUDIO-HANDOVER.md) controls product scope. Implementation coordination was authorised in the Product chat and delegated to the existing Version 1.1 chat. The shared checkout already contains unrelated Studio/media and Connect changes. Preserve those changes, user content and Connect contributor/self-free-return behaviour. Do not switch branches, deploy, provision paid services or reset the database. Never run `migrate:fresh`.

Live Inputs is independent of Community membership and Meetings. Picture selection/preparation, explicit BG selection and Send Live remain distinct. Main sound-card/microphone audio, Programme mute, one local Listen destination and transcription are independent. Camera audio is excluded by default. Receive-only outputs must not request capture permission. Recognition keeps its existing local engine unless a separately reviewed change is justified.

## Checkpoint 0 — executable proof and prerequisites

Next proof: isolated browser audio graph and disposable LiveKit publisher/subscriber sessions, without starting or modifying a Connect Meeting. Exercise separate Main/Preview audio, Programme gain/mute, local Listen and borrowed recognition-track cleanup. Generated media is test media, not a physical capture-card or sound-card check. Compare delivery options before choosing a production compositor topology.

- Existing LiveKit URL/key/secret and Connect worker settings are present in the local environment; values must not appear in logs or evidence.
- Reuse installed SDKs and browser test runtime. No new dependency, account or recurring service is approved by this proof.
- Real hardware: the operator must explicitly select a capture card and sound card during a supervised check; no silent default-device capture.
- VDO.Ninja: a receiver with an active sender is required for a real-provider check. An absent sender must remain Waiting.
- Actual audience checks require a second physical system and the claimed projector/OBS/browser versions. Multiple browser contexts on one machine are not a second-system check.
- Production topology, capacity and measured sync targets remain open.

## PLAN CHANGE 1 — user-directed Main reduction with clip audio

13 December 2026, user response in the Version 1.1 chat: “Reduce the main when video playback with its clip audio goes live. And grant the features to mute either on live”.

- Previous proposal: exclusive Main/Media replacement; the transition table below was pending and was never adopted.
- Adopted direction: explicitly taking a clip with sound keeps Main at a reduced level and adds that selected clip's sound. Live controls independently mute Main and the clip; retain an independent Programme master mute.
- Reason/evidence: direct user instruction, superseding the previous exclusive-route recommendation and the handover's proposed one-path boundary for this case. This does not authorise mixing camera, Preview or listening audio into Programme.
- User impact: Main can continue underneath announcements/video; the operator can silence either on-air channel separately. Local Listen and Main transcription remain independent.
- Cost/compatibility: no additional service/dependency is required for the mixer itself. A real-output mix and ducking proof is required, including iframe-based clip providers and Connect's self-free return.
- Still pending before adopting transitions: initial adjustable reduction level; whether Main restores on pause, end, stop, clip mute and failure. No such transition is silently adopted by the low-level mixer.
- Production transport/composition topology remains open. No Connect contract changes are adopted.

## Superseded clip-audio transition proposal — reference only

This earlier exclusive-route table was not accepted. It is retained to explain PLAN CHANGE 1, not as the implementation target.

| Trigger | Recommended Programme audio | Local Listen | Transcription |
| --- | --- | --- | --- |
| Preview/select/listen to clip B while A is Live | Unchanged | Preview only if explicitly selected | Main continues |
| Take clip with Main selected | Main continues; clip audio excluded | Clear Preview Listen to avoid duplicate local playback | Main continues |
| Explicitly take clip with Media audio selected | Replace Main with selected clip audio; never mix implicitly | Clear Preview Listen; Programme Listen may remain selected | Main continues |
| Pause an on-air clip using Media audio | Silence until resume or explicit Main selection; label Paused | Follow chosen Listen destination | Main continues |
| Clip ends or operator stops it | Restore the previously intended Main route; unavailable if its device is absent | Programme Listen follows the restored route | Main continues |
| Clip fails | Silence and visible Media unavailable; explicit operator choice to return to Main | No automatic Preview listening | Main continues |
| Programme mute | Silence for the audience without changing selected route | Programme Listen hears post-mute silence; Main Listen remains independent | Main continues |
| Change Listen or turn it Off | Unchanged | Exactly one Main / Preview / Programme / Off | Unchanged |

Also pending: whether to remember an explicit Media-audio preference per clip or require selection on each take. Connect's contributor audio is a separately preserved contract; this table does not suppress it or redefine its self-free return.

## Open decisions and change control

- **D1 — clip audio:** Main reduction + clip sound and independent Live channel mutes adopted by user instruction (PLAN CHANGE 1); detailed transitions/reduction level pending.
- **D2 — transport/composition:** LiveKit is a candidate; finished Programme stream versus source-track/local rendering remains unresolved. Proof code does not adopt either as the product architecture.
- **D3 — initial capacity:** two prepared pictures is a proposed test target, not a measured production limit.
- **D4 — transcription scope:** Main-only is the proposed initial target; Follow Programme is deferred pending decision.
- **D5 — compatibility and costs:** record tested versions, relay/egress use and sustained-resource evidence before declaring support.

Before a material departure, add a **PLAN CHANGE** entry describing previous plan, proposed change, evidence/reason, user impact, cost/compatibility effects and the product decision required. Independent work can continue while dependent decisions remain pending. PLAN CHANGE 1 records the user-directed audio change.

## Evidence ledger

| Category | Status |
| --- | --- |
| Existing media/background/speech unit baseline | 22 passed during read-only review |
| Shared local audio core / recognition lease isolation | 21 unit tests passed (16 speech-session and 5 audio ownership); generated-signal Web Audio proof passed in Chrome 158.0.8127.109 |
| Actual LiveKit media transport | Passed bounded generated-camera/audio proof, two browser contexts on one machine; disposable room removed |
| Physical capture card / sound card | Not tested |
| VDO.Ninja with actual sender | Passed isolated receiver check using generated sender devices; Waiting → Ready from decoded-frame counters → Interrupted after sender loss |
| Actual OBS / projector on another system | Not tested |
| Sustained A/V sync / reconnect / capacity | Not tested |
| Connect contributor and self-free-return media regression | Not tested by this work |
| Current application production build | Passed to a new `/tmp/cuepath-v11-build.*` directory; existing public build left untouched by this work |

## Required checkpoints

For each checkpoint record changed files, proven behaviour, failures/gaps, next step and any plan change:

1. Bounded transport/audio proof.
2. Source/audio state and capture ownership.
3. UI integration.
4. Acceptance verification.

Do not equate unit/build results, generated media or baseline tests with physical-device or real audience acceptance. `docs` and `tests` are ignored by the existing repository policy; new files there remain local unless explicitly force-added. This work does not change that policy.

## Checkpoint 1a — local audio proof

Changed files:

- `resources/js/lib/studio-audio.js`: independent Main capture, stable Programme stream, gain/mute, exclusive local Listen and recognition leases. Device selection is exact; default/communications aliases are refused. Media-audio routing remains unavailable pending D1.
- `resources/js/lib/speech-session.js`: optional externally acquired input lease; legacy callers keep their existing local capture and local recognition engine. Cleanup releases the supplied lease rather than stopping an owner track.
- `tests/Unit/studio-audio.test.js` and added speech-session cases: single capture, lease release, ownership loss, unplug/no fallback and late permission resolution.
- `tests/Proof/live-inputs/client.js` and `run.mjs`: isolated loopback-only surface using existing installed SDK/runtime. No Laravel route, Studio UI, Connect Meeting, production output or security-header behaviour changed.

Proven with generated signals: Main at 440 Hz reaches Programme; Preview at 880 Hz does not leak while listened to; selecting Programme None or mute yields measured zero RMS; recognition's pre-mute branch retains Main; releasing a recognition clone leaves Programme unchanged; half Programme gain halves RMS. Browser: Chrome 158.0.8127.109. An initial fake capture obtains device labels and is stopped before the one active, exact-device Main capture. No real microphone or camera was acquired.

Limitations: this is not real sound-card, headphone/acoustic, recognition language-pack or device-unplug browser acceptance. Unit recognition tests use a recogniser stub. Cross-tab/server publication ownership, production UI integration and remote output remain unproven. Actual provider transport proof is the next check.

Plan change: none adopted. Keeping the proof outside production routes avoids choosing the unresolved topology. The implementation does not change clip transitions, introduce a cloud recognition service or alter Connect audio contracts.

The preceding paragraph describes checkpoint 1a before the user's later PLAN CHANGE 1. That later instruction now controls clip mixing.

## Checkpoint 1b — configured-provider transport and revised audio proof

Actual configured LiveKit service, Chrome 158.0.8127.109, generated camera and tones. The test created exactly one disposable room with a two-participant cap, a publish-only sender and a subscribe-only receiver. The receiver requested no capture devices (zero `getUserMedia` calls) and received camera frames up to 1280×720 plus Programme audio. No Community/Meeting was created, and the room was removed after every attempt.

- First two attempts: receiver video progressed, but the harness's audio sampling path returned silence. This was not reported as acceptance. The harness was corrected to activate the receiver audio element/playback and render a zero-gain Web Audio measurement branch. Production output code was not changed as part of that correction.
- Retest: actual remote Main audio, Programme master mute/silence and restore with local Listen Off passed.
- Revised-policy proof: generated Main 440 Hz, selected clip 660 Hz and Preview 880 Hz. Explicit mix with Main at 25% was exercised as a test value, not an adopted product default. Independent Main/clip mutes, both-muted silence, Main transcription isolation and Preview exclusion passed locally; the same controls passed the configured-provider receiver check. Additional per-tone spectral assertions distinguish a muted Main from a mix merely dominated by louder clip audio.
- Inactive B removal while A was published passed: B's track ended; A remained Live and its video/audio continued at the receiver. Active A removal produced protection. This used two fake captures of the test device, not two physical capture cards.
- Current full application build passed to a fresh temporary output directory. Existing font-resolution and large-chunk warnings remain; this is build evidence only.

Changed files since checkpoint 1a: `resources/js/lib/live-input-capture.js`, `tests/Unit/live-input-capture.test.js`, revised `studio-audio.js`/unit tests for explicit Main reduction + clip mix/channel mutes, and expanded isolated proof files. A provider-specific `vdo-receiver.js` and its unit tests now validate a single allowlisted receiver, exclude source audio and scope iframe messages to origin, frame and callback. Its real-provider check is in progress; unit fixtures alone do not establish VDO compatibility.

Next step: finish VDO receiver proof and review the production source/Programme transport contract before changing Studio or audience routes. No Studio UI, Laravel schema/routes, live output behaviour, Connect worker or provider topology has been changed by these proof modules. Source/capture code is not yet a multi-tab or server-authorised publication lease. Unit and generated-media proof do not establish real-device, OBS, projector, second-system, autoplay-without-test-flags, sustained-sync or Connect self-free-return acceptance.

## Reproducible proof commands

Run only against the intended existing proof environment. Credentials stay in `.env` and scoped browser memory; never print them or private receiver URLs.

```sh
node --test tests/Unit/live-input-capture.test.js tests/Unit/studio-audio.test.js tests/Unit/speech-session.test.js tests/Unit/media.test.js tests/Unit/js/preview-background.test.mjs tests/Unit/vdo-receiver.test.js
node tests/Proof/live-inputs/run.mjs
node --use-system-ca --env-file=.env tests/Proof/live-inputs/run.mjs --livekit
node tests/Proof/live-inputs/run.mjs --vdo
```

The default proof uses fake browser devices and generated audio only. `--livekit` opts into bounded traffic on the already configured provider. `--vdo` opts into a disposable VDO.Ninja generated sender/receiver pair. Neither is a production support declaration. No test resets the application database or provisions a new paid service.

Provider references checked for this work: [VDO iframe API](https://docs.vdo.ninja/guides/iframe-api-documentation), [video-only receiver option](https://docs.vdo.ninja/advanced-settings/audio-parameters/noaudio), [LiveKit client SDK](https://docs.livekit.io/reference/client-sdk-js/classes/Room.html), [Web Audio stream destination](https://developer.mozilla.org/en-US/docs/Web/API/AudioContext/createMediaStreamDestination).

## Checkpoint 2 preparation — source/audio ownership contract (not integrated)

Local capture lifecycle is implemented and unit-tested in `live-input-capture.js`: explicit video-only device acquisition, an explicitly supplied capacity, preparation without a take, generation-bound commit, active removal protection, inactive removal, late-permission cleanup, and recovery that cannot automatically retake a source. An obsolete on-air generation no longer blocks removal of a newly prepared inactive generation. These are local engine guarantees, not a server publication lease.

The production integration still needs:

- Workspace-owned saved source/group records, with private remote credentials protected at rest and absent from public output payloads. Local device preferences belong to the operator/browser; do not save a portable-looking workspace device ID.
- One capture/publication owner per operator output, with server-held client ID, generation and expiring lease. Acquire/renew/release and explicit takeover must invalidate the older publisher, not merely update a UI label. A transcript-group lease is insufficient for this purpose.
- Separate prepared input, selected Preview background and committed Live input references. Removal checks must compare the actual committed generation, clear obsolete prepared references and leave unrelated Live media untouched.
- Independent Main/clip channel gain/mute and Programme master controls. Listener state stays local and must never be broadcast as an audience route. Recognition borrows a pre-mute Main lease; the owner releases it on device or publication-ownership loss.
- An output contract carrying authorised source/session references and scoped receive credentials, never operator device IDs, private receiver URLs or capture permission prompts.

No database migration or application-controller changes were made for this preparation. The server contract must be implemented with additive migrations and isolated test data; no reset command is permitted.

## Production topology review — still open

| Candidate | Benefit | Remaining proof / impact |
| --- | --- | --- |
| Relay source tracks; render graphics at each output, extending today's output model | Local-device track delivery now has bounded provider evidence; retains current graphics rendering | A shared VDO bridge is still needed to avoid multiplying upstream subscriptions. Clip audio from cross-origin players cannot simply be added to the Studio Web Audio graph. Final Programme listening and A/V timing need an explicit authority. |
| Dedicated clean compositor per operator, receiving local captures and remote players, publishing finished Programme | Can keep player audio and picture under one output authority; existing Connect worker is relevant infrastructure | New per-operator resource/relay budget, iframe capture/autoplay proof, source-vs-final preview handling, clear output tokens and Connect contributor/self-free-return routing must be verified. Current source-track proof does not prove this topology. |

Next executable topology proof is a dedicated clean surface receiving the already-proven local tracks and a VDO picture, with a file clip, existing graphics, channel controls and one downstream receiver. This is a proposed proof, not adoption of a production topology or authority to provision a new service. Neither candidate may redefine Connect's contributor audio or bake a contributor into the supposedly self-free return.

## Pending user decision after PLAN CHANGE 1

The user asked which transition option offers practical reliability. Recommendation given: automatic reduction only on confirmed clip playback, automatic restoration on pause/end/stop/clip mute/detected failure, explicit Main mute preserved, and a visible Restore Main override. Start with directly observable file-player events; embedded-player compatibility needs separate evidence. The user has not yet accepted these detailed transitions or the proposed adjustable starting reduction of 25%. The mixer requires the caller to supply a reduction explicitly and does not implement unapproved automatic transitions.

### Accepted follow-up

The user's subsequent “proceed” in the Version 1.1 chat accepted that recommendation. `clip-audio-policy.js` now implements generation/playback-ID-scoped transitions: explicit committed take, confirmed playing, pause/end/stop/unavailable restore, clip mute/restore, Main mute preserved, adjustable starting Main reduction at 25%, and a manual Restore Main override. Preview Listen clears on take; an existing Main/Programme listening choice remains selected. Policy tests exercise stale callbacks and explicit mutes. These transitions are not yet wired to the production player/worker.

## Checkpoint 1c — VDO receiver proof closed at receiver level

The first VDO runs decoded hundreds of video frames but remained Waiting because the proof adapter expected raw RTCStats `framesDecoded`. Actual iframe statistics expose receiving-peer `_decodeFrames` in collections that can be named `outbound_stats`. The adapter now reads only decode counters across the origin/frame/callback-scoped statistics response; it does not use encoded/sent frames as readiness evidence. The final isolated VDO run passed: no sender → Waiting; generated sender connected → Ready with 60 decoded frames reported; sender closed → Interrupted. Receiver-side `getUserMedia` count remained zero. The view URL forced `noaudio`; no permission to capture camera/microphone was granted to the embedded receiver.

The combined LiveKit+VDO diagnostic exceeded its overall 90-second proof budget during the VDO phase. It preserved successful LiveKit delivery/mute/spectral/source-removal results and removed its disposable LiveKit room, but the combined run is recorded as failed. The independent VDO run then passed. Do not report the combined command as passing. Frame delivery is not physical sound-card, phone-camera, sustained-sync or clean production output acceptance.

## Checkpoint 2 — source records and control-plane ownership foundation

Changed files:

- `config/live-inputs.php`: disabled by default; explicit production prepared capacity required. Development value two remains a proof target.
- `database/migrations/2026_12_13_120000_create_studio_live_inputs.php`: additive source and operator-session tables. **Applied only to isolated in-memory test databases; not the working application database.**
- `app/Models/LiveInput.php`, `StudioInputSession.php`, `app/VdoReceiver.php`, `StudioInputOwnership.php`.
- `app/Http/Controllers/LiveInputController.php`, `app/Http/Middleware/EnsureLiveInputsEnabled.php`, `routes/live-inputs.php` and one appended require in the existing `routes/web.php`.
- `tests/Feature/LiveInputsFoundationTest.php`.

Proven by six isolated SQLite feature tests / 82 assertions: source/group workspace isolation; encrypted receiver links omitted from ordinary listings; scoped no-store setup access; receiver-only provider validation; no workspace-persisted device IDs; explicit capture takeover/generation invalidation; expiry and stale renew/release rejection; configured preparation limit; inactive B deletion clears prepared references while A's simulated on-air reference remains protected; group removal preserves sources. These tests create no Community/Meeting and do not publish media.

Boundaries: `media_ready` remains false. No provider publish credentials, real take or output path is exposed. The control-plane lease is not a provider-revocation implementation. An existing on-air reference blocks owner replacement until a future verified off-air/revocation path has completed, rather than pretending a database update stops media. The feature flag protects all routes before source lookup. Existing Media entitlement is required while the feature remains disabled for release; no new pricing/plan entitlement was introduced.

Next step: finish the clean compositor candidate proof, then settle its production resource/output/Connect contract before UI wiring. Preserve current Connect contributor/self-free-return behaviour. No material topology departure is adopted by adding proof code.

## Checkpoint 1d — clean composed-Programme candidate proof

Files: `tests/Proof/live-inputs/compositor.js` and `compositor-run.mjs`. The probe compiles the **existing** `Graphic.vue` component without modifying it, uses the existing styles, receives generated local capture/Main audio through LiveKit, captures only its dedicated clean tab, and publishes finished picture/audio to one receive-only browser context.

Final probe passed in Chrome 158.0.8127.109:

- Receiver got 1280×720 video and the 440 Hz Main tone. Receiver and compositor both made zero raw device-capture calls.
- The transmitted video contained the existing lower-third colour: sampled pixel `[22,54,84,255]` versus expected `[18,52,86,255]`, within compression tolerance. This checks the encoded picture rather than only inspecting compositor DOM.
- Changing the existing graphic text preserved moving video and Main audio.
- VDO preparation reached Ready while the local source remained selected. An explicit take selected VDO; Main remained audible through the finished stream.
- Closing the generated VDO sender produced Interrupted while Main audio continued.
- Two disposable rooms held two participants each; both rooms were removed at completion.

Earlier candidate attempts failed in the standalone compiler/startup harness (library build result shape, a browser-incompatible library environment reference and a covered Start button). Those attempts were not accepted media evidence. A cleanup diagnostic initially reported a room-removal error; a scoped provider check subsequently found zero remaining proof rooms. The final runner verifies deletion and retains a task-owned cleanup manifest if removal cannot be verified. The final passing run verified removal.

Run deliberately against the existing configured provider:

```sh
node --use-system-ca --env-file=.env tests/Proof/live-inputs/compositor-run.mjs
```

This proves a **candidate**, not the production architecture, all graphics/content kinds, native clip transitions, YouTube mixing, physical hardware, actual OBS/projector output, sustained sync, worker capacity/cost or Connect self-free return. It uses test autoplay flags, fake capture devices and multiple contexts on one physical machine. No recurring service was provisioned and no existing Connect worker was edited by this work.

## PLAN CHANGE 2 — production output architecture proposal, pending

- Previous state: the handover deliberately left source-track/local composition versus finished Programme transport unresolved. The proof tested a dedicated finished-stream candidate; no production topology was adopted.
- Proposed direction for Version 1.1: preserve the existing graphics/output composition and Connect return architecture; add a shared live-picture normalisation bridge and independent Main-audio delivery. Preview sources must remain private and outputs receive only the intended committed source.
- Evidence/reason: both basic provider delivery and a clean compositor candidate work with generated media. A finished stream bakes contributor audio/graphics into one result; blindly feeding it into today's Connect renderers could duplicate contributor audio or undermine the self-free return. Preserving current composition reduces that integration change.
- User impact: retain current graphics, output links and Connect behaviour while adding Live Inputs and central Audio. The alternative is a finished Programme transport with deliberate Connect return rework.
- Cost/compatibility: either route adds active-worker and existing LiveKit relay/egress use. No new service/account is proposed. Production worker/output limits, budgets and actual browser/hardware support still require evidence; the proof's two-participant room cap is not a commercial or production capacity.
- **Product decision required before dependent UI/output wiring:** choose preserving existing output composition (recommended) or adopting a finished Programme stream and Connect rework. An explicit question is pending in the Version 1.1 chat. Do not treat the earlier audio-policy “proceed” as approval for this separate architecture choice.

The next implementation checkpoint is UI/output integration after this choice, followed by the handover's real-media acceptance matrix. Work remains local and the release flag remains off.

## Independent audio checkpoint — native media events

After Product reserved the existing output/playback files for the separate OBS/tunnel investigation, work here was confined to `tests/Proof/live-inputs/client.js`, `run.mjs` and this log. No production playback source, Programme state, proxy or tunnel was changed.

The new optional proof connects a generated 660 Hz WAV through a native HTML media element, routes its real `playing`, `pause`, `ended` and `error` events through `clip-audio-policy.js`, and measures actual Programme audio samples against generated 440 Hz Main input. It does not invoke policy events as substitutes for those native browser events.

Final isolated Chrome 158.0.8127.109 run passed:

- Confirmed play/resume reduces Main to the chosen 25% while clip sound enters Programme.
- Native pause, end and file failure restore normal Main; muting the clip also restores Main.
- Independent Main mute removes Main while retaining clip sound; muting both produces measured silence. Pausing a clip does not override an explicit Main mute.
- Manual Restore Main returns Main to its normal level while clip sound continues.
- The borrowed pre-mute transcription branch retains Main signal and a live track; no extra Main capture or fallback device is opened.
- Preview Listen clears on the committed take, and a stale playback ID is rejected.

The first native-event attempts reached the end-event step but failed because the standalone WAV fixture server did not support byte-range seeking. Adding byte-range responses **only to the generated local fixture** allowed a seek near EOF and a genuine native `ended` event. Those initial attempts were failures, not acceptance. This fixture correction is unrelated to Product's temporary proxy redirect correction and is not a fix for the user's uploaded-MP4/OBS issue.

```sh
node tests/Proof/live-inputs/run.mjs --native-audio
```

This check uses fake Main capture, generated audio, a native audio element and test autoplay flags, without a provider connection. It proves the event-to-audio policy in isolation. It does not establish production video-player wiring, R2 MP4 playback, public tunnel/OBS delivery, embedded-player behaviour, physical devices or actual recognition quality. The transcription assertion concerns its audio branch, not an actual recognition session.

## Real failure case — Mobile on the existing dev output

**Time-specific evidence, superseded as the diagnosis of the current OBS complaint.** The user subsequently clarified that the current failure concerns an uploaded MP4: Preview plays, Live is blank and displays approximately 687:19 elapsed. Product is tracing that current renderer/state/media-delivery problem. Do not generalise the earlier VDO snapshot to that uploaded-video failure. `MediaLayer.vue`, `MediaController.php` and `Output.vue` are reserved to Product for this fix until specific edit ownership is coordinated. This implementation chat continues independent audio proof and does not modify those files, Programme, proxy or tunnel.

**Later correction/resolution update:** the user clarified that the OBS issue was use of the local-only `app.cuepath.test` URL, rather than a VDO-specific defect. Product sent the selected uploaded MP4 Live and reported local Live video decoding/playing without error; Programme was then that R2 MP4. Public ngrok playback verification was still underway after a temporary `/tmp` proxy correction to forward signed-media redirects instead of buffering them. These observations are Product's reported evidence, not additional verification by this chat. No lasting edits to `MediaWorkspace.vue`, `MediaLayer.vue`, `MediaController.php` or `Output.vue` were made by Product, and source-path edit ownership was released. The temporary proxy/tunnel remains outside this implementation's edit scope.

Product also noted for later review that `MediaWorkspace.publish` uses stored video `previewPosition` while Preview playback continues, so a take may begin earlier than the visible Preview position. That observation was not changed for the clarified tunnel issue and is not a proven cause of the user's OBS complaint. Do not silently include a seek/take policy change in central-audio implementation.

Product coordination reported that an output-only proxy/ngrok tunnel returned HTTP 200 and that the public page rendered `.output-stage` without page JavaScript errors, while the user saw “unavailable”. Those tunnel/browser observations came from the Product chat; they were not repeated in this implementation chat.

A read-only local source/state check here confirmed the Programme background at that earlier receipt:

| Field | Observed value |
| --- | --- |
| Title | Mobile |
| Kind | video |
| Source | url |
| Provider | VDO.Ninja |
| Link type | receiver (`view` parameter present) |

The actual receiver URL, private stream ID, output token and public tunnel address are deliberately omitted. At the read-only check, `MediaController::store` had a YouTube-specific path but otherwise saved this as a generic URL, and `MediaLayer.vue` assigned a generic video URL to the HTML video's `src`. A VDO receiver webpage is not a directly playable video-file URL. That saved source requires a provider adapter, but this snapshot did not establish the cause of the user's OBS complaint. Public tunnel reachability is not evidence of VDO support.

No Programme state, saved source, proxy, tunnel or running process was modified by this check. Do not silently replace, stop or migrate Mobile to make the output look healthy. Keep the temporary proxy/tunnel in place unless its owner explicitly authorises a change and the change is reported.

Carry this case into adapter/acceptance work: distinguish a legacy VDO URL saved under Videos from a supported Live Input, guide the operator to the correct source type, and prove actual sender → receiver → selected dev output with the sender available. The generated VDO proofs above do not close acceptance for the user's actual Mobile feed. Actual sender availability, output playback, picture/sound and a second physical system remain unverified here.

## UI integration checkpoint — 14 December 2026

User reported that Main/Live clip controls were absent from the running Studio. This authorises implementing those controls. It does not approve replacing the complete Programme/Connect topology described in the earlier pending architecture decision.

### PLAN CHANGE — bounded local Main delivery candidate

- Previous: shared capture, routing policy and provider delivery existed only in isolated proofs; production Studio did not expose the controls.
- Local candidate: retain existing output picture/graphics composition and Connect Programme/minus renderers; publish a dedicated **post Main mute/gain/duck and Programme master** audio branch through the already configured LiveKit service. Outputs subscribe; neither outputs nor Connect renderers acquire a physical Main device. The raw Main input remains local for recognition and Main Listen.
- Reason/evidence: this supplies the requested independent Main sound without baking contributor audio into an additional finished Programme stream or duplicating the existing Connect return. No new dependency, subscription or worker is introduced; existing provider usage/capacity still applies.
- User impact: explicit Main device selection/connect, disconnect and takeover; source tab must remain running. No automatic device selection or fallback. Local Main requires configured provider credentials and a receiver allowance.
- Compatibility: Connect contribution audio remains in its existing feed; Programme master controls apply to it. The minus renderer continues excluding contributor audio and receives Main independently. No built-in audience Return Listen is added.
- Decision boundary: **production transport adoption remains pending**. `STUDIO_MAIN_AUDIO_ENABLED` defaults off outside local development, and production receiver capacity has no default. The separate full finished-Programme-stream proposal remains unadopted. This local candidate is not production rollout or hardware acceptance.

### Changed areas

- Persistent `StudioAudioPanel.vue` beneath Live: separate Main and Live clip volume/mute, visible disabled clip row when no clip is Live, local Listen Off/Main/Preview/Programme, Audio setup, explicit input connect/disconnect/takeover, adjustable reduction initially25%, manual Restore Main, Programme master volume/mute.
- `use-studio-audio.js` owns exact-device capture, post-control Main publication, lease renewals, loss/expiry cleanup and private Main recognition borrowing. Native/YouTube Live playback observations flow through `MediaLayer.vue` → `MediaBackdrop.vue` → `GraphicStage.vue`. Prepared/Preview playback does not report into Main routing. Owner observations are guarded by playback ID, generation and sequence.
- `StudioAudioController.php`, `StudioAudioSettings.php`, `StudioAudioTransport.php`, `StudioAudioSession.php`, `config/studio-audio.php`, `routes/studio-audio.php`: scoped settings and source ownership, short-lived publish/subscribe credentials, provider participant verification/revocation, safe public state with no device IDs or credentials.
- Additive migration `2026_12_14_120000_add_studio_audio_controls.php`: nullable audio settings plus independent audio ownership table. Applied selectively to local development with `migrate --path`; no fresh/reset operation, and the separate Live Inputs migration remains unapplied there.
- `MainAudioReceiver.vue`, Output/Projector, existing Connect player/renderer and signed render-audio endpoint carry Main alongside current picture/graphics. No source capture is requested by receive-only pages. Native clip mute/volume updates do not reanchor/restart media playback.
- Transcription retains the existing local recognition approach. New capture borrows connected Main before audience controls; explicit legacy device capture remains available when Main is not connected. Missing/default transcription device choices now require a specific selection. An already running capture is not hot-swapped when Main connects.
- `ReconcileStudioAudio.php` and the existing scheduler revoke expired source sessions. Failed renewals stop locally on expiry; takeover revokes the old provider participant before replacement. No tunnel/proxy changes and no modification to the user's Programme content.

### Evidence and outstanding verification

- Rendered the user's actual local Studio at 1460×808: the Main/Live clip panel is visible beneath Live, no clip correctly shows disabled controls, Audio setup opens and closes, and input devices are listed without opening capture. The user's mic was not connected and Programme was not changed during that browser check.
- Backend checks: 81 scoped feature tests / 925 assertions passed on **in-memory SQLite**; 43 existing targeted JS tests passed. These are code checks, not real device acceptance.
- Actual application/provider integration is being exercised with an isolated temporary SQLite database, disposable generated 440Hz Main and 660Hz clip, the real Studio UI, real configured LiveKit and a receive-only browser. A failure exposed a receiver watcher reconnecting on control changes; receiver connection dependencies were narrowed so mute/gain changes retain the track. Final result follows below after rerun.
- Physical sound card/mic, capture card, phone sender, actual OBS/projector, another physical system, sustained sync, actual recognition quality and full Main-plus-Connect return media acceptance remain outstanding. Earlier generated proofs do not close those checks.

### Acceptance verification result — local application/provider candidate

`node --use-system-ca --env-file=.env tests/Proof/studio-audio/run.mjs` passed against the actual application controllers, rendered Studio, native MediaLayer and configured LiveKit transport. The fixture creates an isolated temporary SQLite database and generated audio/video; it never opens a real microphone. It removes its own provider room and temporary database on completion/failure.

Proven in that run:

- Empty Studio displays Main/Live clip controls; clip controls disabled when no clip is Live.
- One explicit generated Main capture, confirmed published through the real provider, audible as samples in a separate receive-only browser.
- Main mute produces silence in the **received stream**, rather than merely muting the listening element; unmute restores transmission.
- Native production-player generated clip playback reduces received Main, clip mute restores Main, unmute reduces again, and pause restores it.
- Control changes preserve the same received Main track (regression check for the reconnect bug).
- Output makes zero capture requests; owner makes exactly one exact-device request; explicit disconnect removes the receiver track. No page JavaScript errors.

Fixture issues were corrected separately from runtime issues: isolated host/billing settings, accessible selector, private output-token fixture read, explicit polling for acknowledged Main, and an intercepted HTTPS clip URL acceptable to the existing Media validator. These do not establish real device or uploaded-R2 media acceptance.

Final code checks: **82 scoped feature tests / 938 assertions**, **43 targeted JS tests**, scoped Pint, whitespace checks and production asset build passed. The existing display-font resolution and bundle-size build warnings remain. Updated assets and the additive audio migration are on **local development only**. Source/UI/transcription hardware and full Connect media acceptance gaps listed above remain open; no deployment or production transport adoption occurred.

## Navigation / Live Inputs correction — 15 December 2026

Product/user correction: Audio is a persistent control area, not a content-menu section. Live pictures belong in a dedicated Media > Live Inputs section, separate from uploaded Videos.

Implemented locally: removed top-nav Audio; retained persistent StudioAudioPanel and its Audio setup. Added Media/rail Live Inputs navigation, left groups/search/source library, centre VDO.Ninja and camera/capture-card add forms, saved sources using the existing encrypted/scoped backend, explicit exact-device video-only capture and private shared Preview integration. Two prepared sources are the local initial scope; source controls use existing capture ownership/prepare routes and lease. VDO readiness uses the existing scoped decoded-frame adapter; iframe load is not Ready. No camera/remote audio is added to Main. No duration or seek controls are introduced for live sources.

New files: LiveInputsWorkspace.vue and LiveInputPicture.vue. Integration: Studio.vue, GraphicStage.vue, config/live-inputs.php and CustomerSecurityHeaders.php. The latter permits explicit camera capture on the Studio root; receive-only output routes remain unchanged. Applied only the existing additive Live Inputs migration locally with --path; no reset/fresh operation. The local feature flag now exposes setup/Preview by default; production defaults off.

Browser evidence: reloaded actual app.cuepath.test; observed Live Inputs entry, three-column workspace with persistent shared monitors/audio, both add-source forms, absent Audio top navigation, and explicit Live delivery unavailable message. No real source was saved, no permission granted, no device opened, and no Programme changed during this UI inspection. Build passed; this is visibility evidence, not real sender/hardware acceptance.

Remaining implementation gap, NOT merely hardware verification: backend still returns media_ready:false. No take/publish route or production committed-picture normalisation/delivery is wired for these sources, so Send Live is explicitly disabled and guarded in code for Live Inputs. Preview background pinning across graphics sections and full source-on-Live composition remain unfinished. The previous generated transport/compositor proofs do not close this gap. No new transport/compositor topology was adopted during this correction; the production architecture decision remains pending. Camera/VDO Preview wiring requires actual-source verification, and no real capture-card/phone/OBS/projector acceptance is claimed.

Correction checks: 40 scoped PHP feature tests / 549 assertions passed on in-memory SQLite; 7 capture/VDO adapter JS tests passed; final asset build and whitespace checks passed. These checks do not establish new real-media acceptance.

## Completion of source-to-output flow — 15 December 2026

User explicitly requested completing the capture-card and VDO.Ninja flow after the earlier partial implementation. The previous “Live delivery unavailable” section is superseded by the implementation and evidence here; physical/production acceptance remains separate.

### PLAN CHANGE — actual VDO video-track receiver

Previous approach: VDO.Ninja iframe decoded a private Preview but did not expose a MediaStream that could be published to shared outputs. Proposed and now proven/adopted locally: pinned `@vdoninja/sdk` 1.6.2 receives a video-only track inside Studio, using the validated receiver's view/password/salt configuration. Camera and VDO tracks then follow the same generation-scoped, video-only LiveKit publication path. Existing graphics/output composition, Main audio, native uploaded-clip policy, local transcription engine and Connect contributor/minus-return architecture remain in place; no complete finished-Programme compositor is introduced.

Reason/evidence: actual `https://vdo.ninja/` generated sender → SDK receiver → Studio Send Live → provider → separate receive-only output decoded successfully. This replaces the iframe limitation without a new capture/compositor worker or snapshot polling. New dependency: pinned open-source SDK and its lockfile dependencies; no new subscription/service provisioned. Existing provider bandwidth/participant usage applies. Local delivery defaults enabled with a four-receiver development allowance; production delivery defaults off and requires explicit measured capacity/configuration. No deployment occurred.

Provider references used for implementation: [SDK viewing/track API](https://sdk.vdo.ninja/docs/api-reference.html), [SDK and VDO compatibility](https://sdk.vdo.ninja/). The source normaliser still accepts only the supported single receiver link; private receiver URLs, device IDs and passwords are not exposed in public output state or output credentials.

### Runtime changes

- `StudioPictureTransport.php` issues camera-only publication grants and receive-only subscriber grants in source/generation-scoped rooms, verifies provider publication before a take, and revokes retired/expired source publishers.
- `LivePictureController.php` and existing `routes/live-inputs.php` add begin-publication, acknowledged take, interruption, live picture settings and scoped output/Connect renderer receive endpoints. Live A remains unchanged until B has transmitted and been verified. Source loss requires an explicit new take; recovery does not silently change Programme.
- `LiveInputsWorkspace.vue` owns exact-device camera capture and video-only VDO SDK receiving, independent of Main. It publishes only on Send Live, checks outgoing bytes, preserves inactive Preview sources, protects current Live disconnect/delete, disconnects the retired publisher, and supports two prepared sources. `vdo-live-input.js` uses real decoded-frame progress to distinguish Ready from Waiting/Interrupted. `LiveInputPicture.vue` renders the private video track.
- `Studio.vue` enables Send Live for decoded ready sources, pins a live input with the existing BG action across graphics sections, applies that background without restarting the current picture, and retains persistent Main/clip/Programme/Listen controls. No live-feed duration/seek UI is introduced.
- `GraphicStage.vue` / `LivePictureReceiver.vue` receive the committed picture under existing graphics/ticker; the common Output/Projector surface requests no source device capture. Lease updates preserve healthy receiver connections; expiry disconnects them. `PreviewComposition.php` accepts only the already committed live input when adding graphics. `MediaController::stop` now handles live-input backgrounds without requiring a MediaAsset.
- `StudioState.php` supplies only safe source metadata/expiry and clears stale live-source deletion protection when the background is stopped/replaced. `LiveInputController.php` renews output-visible source leases and revokes disconnected/deleted inactive sources. `StudioInputOwnership.php` revokes expired/pre-take generations when ownership changes. `ReconcileLivePictures.php` and the scheduler revoke expired picture sources without touching Main.
- Connect renderer receives the source through a private signed picture endpoint in its existing base stage. Contributor media remains separate; the existing minus renderer still excludes contributor audio. Connect is not required to use Live Inputs.

### Actual integration evidence

`node --use-system-ca --env-file=.env tests/Proof/live-pictures/run.mjs` passed using an isolated temporary SQLite database, generated camera devices, the real VDO.Ninja website as generated sender, actual configured provider transport, the real Studio UI and a separate receive-only output browser:

1. Camera Preview → Send Live → output decoded moving video.
2. Existing lower-third graphic rendered above the live picture; applying graphics retained the same received picture track. BG pinning also retained the local picture in the graphics Preview section.
3. Preview B left Live A and its received track unchanged; deleting inactive B preserved A.
4. Real VDO sender → SDK decoded Preview → Send Live → separate output decoded video.
5. Picture stream contained zero audio tracks; output requested zero source captures. Independent Main audio samples continued during picture changes and VDO sender loss.
6. Sender loss became Interrupted, without stopping Main. Stop BG cleared the picture while Main remained active. No page JavaScript errors.
7. Fixture closes its generated sender/browser, revokes its own provider rooms, and removes the temporary database. It does not modify the user's Programme, sources, proxy or tunnel.

The first VDO attempt exposed UMD/CJS packaging: the browser SDK constructor is the imported module default, rather than necessarily a window global. Fixed and verified against the real sender. A separate sender page load timeout was addressed by waiting for actual generated sender video rather than relying on page DOM completion. The fixture also uses its own PHP router to avoid the shared Herd/Vite hot-reload connection; production-built assets are tested. These are distinct from hardware/media acceptance.

Physical capture card/HDMI signal, the user's actual phone sender, actual OBS browser source/projector display, another physical system, sustained audio/video sync, capacity and full Connect return media checks remain unverified. A generated device is not a physical capture card; a received browser output is not an OBS/projector acceptance test. Nothing was deployed, no paid service provisioned, and no database reset/fresh operation used.

Final checks: 88 scoped PHP feature tests / 1,025 assertions on in-memory SQLite, 43 targeted JS tests, scoped Pint, whitespace checks and production asset build passed. The final application/provider proof includes graphics overlay/pinned BG and retired-source cleanup. Existing font-resolution and large-chunk build warnings remain. Local runtime inspection showed “Live picture delivery available”; saved Phone 1 was connected to private Preview and reported Waiting (no decoded sender video at that check). Send Live correctly remained disabled for that waiting source. Actual on-air background remained clear and Main unconnected; no Take/Stop or content deletion was performed against the user's workspace. The fixture's successful generated sender proof is separate from this real saved-source Waiting observation. Temporary output proxy/tunnel was not modified or verified here; actual external OBS/projector and public-proxy routing remain acceptance checks.

## Group creation/editor flow correction — 15 December 2026

User approved the proposed group-first creation flow. Changed only LiveInputsWorkspace.vue: left library retains search/group browsing and a Create group action; naming/creation moves to the centre. Create and open group saves the group, selects it, clears an old source/draft/search selection, and opens its centre editor with No inputs yet / Add input. Add input offers VDO.Ninja or Camera/capture card, visibly scoped to that group; saving opens the new source's connection settings. Back to group returns to its input list; switching groups opens that group's editor. New inputs use the selected group's ID. Existing ungrouped sources remain selectable and configurable; no existing records were migrated or deleted. Preview/Live and persistent audio controls retain their existing components/routing.

Verification: isolated temporary SQLite + actual built Studio UI (`tests/Proof/live-pictures/group-flow.mjs`) created two groups, observed automatic editor opening and empty-group state, created one input of each type, checked their persisted group IDs differ correctly, and reopened the first group's source settings after switching groups. Zero device capture requests and zero page JavaScript errors. No media/provider connection was started by this test; temporary records/database removed. Production asset build and whitespace checks passed. No backend, transport, schema, deployment or subscription change.

Actual local browser visual check: Create group displayed the naming form in the centre; Cancel returned to browsing; opening existing VDO.Ninja showed its group editor and Add input; Add input opened the group-labelled type chooser with both source types. Returned to the existing group editor afterward. No group/source record was saved/deleted, no device opened, and no Send Live action performed in the user's workspace during this visual check.

## Group-only library correction — 15 December 2026

User requested removing the redundant group dropdown and listing groups, rather than individual inputs, in the left library. LiveInputsWorkspace.vue now shows searchable group rows with input counts and selected-group state. Selecting a row opens that group's inputs in the centre, where Add input and source connection settings remain. The centre no longer repeats a group browser; its initial state directs selection from the left. The create-and-open group workflow is retained. Existing ungrouped records remain accessible through a virtual Ungrouped inputs row; no migration, reassignment or deletion was performed. New inputs still require a named group. No capture, publication, Main audio, Preview/Live or backend behavior was changed.

The isolated group-flow browser check now also verifies there is no left group dropdown, inputs do not appear in the left library, selecting a left group opens its centre editor, and group search filters the group list. Both input types still save into their respective groups, with zero captures/page errors. Production assets rebuilt locally; no deployment.

## Section-switch layout regression — 15 December 2026

User reported Live Inputs panels remaining visible after switching to Songs, displacing Songs/editor/shared monitors in the workspace grid. Cause: Studio applied v-show to LiveInputsWorkspace, which has two fragment roots. That directive did not hide the fragment's panels. Fix: pass an explicit active prop from Studio and apply v-show to each root library/editor panel. The Live Inputs component remains mounted after first use; section switches do not call its capture/publisher cleanup or replace the persistent audio/monitor area.

Regression evidence: extended the isolated group-flow UI check to leave Live Inputs for Songs, Excerpts, Lower thirds, Ticker, Video and Files, then return each time. Before the fix, the first Songs transition failed because the Live Inputs library was still visible. After the fix, both Live Inputs panels hide, their DOM/owner stays mounted, shared monitors/audio controls remain visible, and returning restores the selected source setup. The normal group creation/membership checks still run. Actual app.cuepath.test visual check repeated Live Inputs → Songs: normal three-column Songs layout, no Live Inputs panels occupying its grid, shared Preview/Live/audio on the right. No user source/device connection, Take, deletion or on-air change during that check. Build/whitespace checks passed; no backend/schema/deployment change.

## Inline input controls — 15 December 2026

User requested keeping connection controls beneath each input instead of opening a separate source page. LiveInputsWorkspace.vue now keeps the selected group's name and all its input cards in the centre. Each card has type/status, Preview and Delete source; prepared inputs also show Disconnect. Camera cards have their own exact-device selection and permission/refresh action. Preview selects the card and connects it in one action; repeating Preview on an already prepared input reuses its stream. Currently Live inputs cannot be deleted/disconnected from the card. Deleting an inactive unselected input preserves the selected Preview. Group creation, source creation and left group browsing remain in place. Main audio, provider topology and shared Send Live behavior are unchanged.

The isolated group-flow browser check passes at 1191×808 with both source types in one group, two inline Preview/Delete actions, the camera device picker, no separate source navigation, no capture requests and no page errors. Group membership/search and switching to six other sections still pass. Screenshot inspected at /tmp/cuepath-inline-inputs.png; controls fit the centre column and the monitor/audio column remains intact. Production build and whitespace checks passed. This check uses a temporary SQLite fixture and does not alter user records, Programme or hardware.

The updated application/provider proof also passed: inline camera Preview → Send Live → decoded separate output; repeated Preview caused no extra capture; Preview B and deleting inactive B preserved Live A; graphics stayed over the same received picture; inline VDO Preview connected a generated sender through the real VDO website/provider to output; picture audio stayed excluded and Main continued through source switches/loss and Stop BG; output requested zero capture and no page errors. An initial run timed out confirming Main before picture testing; retry connected successfully. The next attempt exposed a fixture selector matching camera-option text inside other cards, corrected to the deleted article's exact accessible name. The final run passed all checks. These are generated-device/provider results, not physical capture-card, actual phone, OBS/projector, sustained-sync or second-physical-system acceptance. No deployment or product-plan departure.


## Existing-branch integration and settled scope — 16 December 2026

User retained browser-based Studio Live Inputs and central audio management, media, graphics and transcription. Connect is paused and isolated on existing connect-v1; its archive commits must not enter version-1.1. CuePath recording and direct streaming are outside release scope. Main sound-card/mic selection, Programme and clip controls, Main reduction during clip playback, and independent local Listen remain active scope. This settles earlier conditional audio-removal questions; it does not introduce a new audio policy.

Existing version-1.1 integration worktree imports the scoped Studio source (8a1baa0), verification/docs (9c16f72), approved admin branch through eb5cdb0, and approved product branch through81cd608. Shared public frontend conflicts use product full files; admin CMS/controllers/schema/editor remain. Bounded reporting portability fix f03ead0 from admin was cherry-picked as53f5d70 after the full SQLite suite exposed baseline raw MySQL JSON query errors. No Connect-only controllers/models/migration/worker/route/UI are included. Audio/picture renderer adapters for Connect are archived separately; normal output/audio/picture receivers retain generic LiveKit configuration. Existing database tables are not dropped or rolled back.

Validation uses PHP8.5.3 and compatible Node22.23.5 from the installed Herd nvm directory. Private Composer package layout resolves App classes inside the integration worktree, verified with ReflectionClass; symlinking root vendor would not be reliable. Final stable integrated build passed. Group UI proof at1191×808 passed with both inline source types and six section switches, no captures/errors. Actual configured provider picture proof passed with generated cameras, a generated sender on the real VDO website, independent Main and separate output: overlay track preservation, PreviewB/deleteB isolation, repeat Preview reuse, source loss/StopBG isolation, no picture audio/output capture/errors. Central audio provider proof passed generated Main, actual clip ducking, mute/pause restoration, same receiver track, no output capture/fallback/errors. Those are generated media results, not physical capture-card/phone/OBS/projector/second-system/sustained-sync acceptance.

Full SQLite suite after reporting fix passed289tests/4336assertions; after extending only the three Studio test guards to permit dedicated MySQL*_test as well as SQLite memory, those22tests passed281assertions. New boundary assertions check absence of Connect routes/migration file/payload rather than requiring already-applied Connect tables to disappear. A first MySQL invocation retained the dev DB user and was denied access to the separate test DB; no grants changed. Correct validation uses repository phpunit.mysql.xml with its existing test-only settings. No production migrations, deployment, paid provisioning or customer-data changes performed.

Isolated in-app browser inspected the merged sign-in and /features page, including the real screenshot and accessible tab switching. Full rendering is separate from static/build checks. Root remains preserved until final push and approved handoff. See V1.1-ROOT-PATH-OWNERSHIP-20261216.tsv for every original dirty path and V1.1-INTEGRATION-OWNERSHIP-20261216.md for ownership.


Final integration follow-up: all64JS unit tests pass, including the preserved capture lifecycle tests. The MySQL full suite using phpunit.mysql.xml passed288/289; the sole failure compared PHP associative-key order with MySQL JSON key order despite identical values. The fixture now sorts only object keys before strict equality, retaining value/type/playback-anchor assertions. No runtime behavior changed. Supported-DB full rerun is recorded in the final handoff. Source test guards reject application databases and accept only SQLite memory or explicit MySQL *_test. Merged /features and sign-in were visually inspected with a disposable SQLite server; the product screenshot tab switched correctly. No customer browser login, device permission or on-air command was performed for that review.
