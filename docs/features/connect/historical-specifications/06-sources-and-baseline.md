> **PAUSED / HISTORICAL - 16 December 2026.** Superseded as current product direction. Connect is preserved for later reconsideration; this is not an active implementation or release plan. See ../ARCHIVE-STATUS.md.

# Sources and inspected baseline

Prepared 11 December 2026. External references were consulted during the discussion and refreshed where noted below. Provider APIs, limits and prices may change; validate them again before implementation. This pack contains no vendor quotation or purchased service commitment.

Terminology revision: 12 December 2026. CuePath Connect, Community, Meeting and Community Feed are adopted product names. The baseline inspection and external-reference dates below remain historical evidence; this naming update did not repeat those implementation or provider reviews.

Agreement reconciliation: 12 December 2026. The [authoritative record](00-agreements-and-decisions.md) preserves user agreements separately from implementation proposals. The latest replies close D04 as one community speaker at a time and D16 as coupled visible-feed/audio removal. No provider review or application implementation was repeated for this reconciliation.

Workspace clarification, 12 December 2026: the user confirmed that account admins already invite team members and a team member can manage the account Community. D17 adopts that model; D09 defers role/permission settings. This records the product direction, not a new code audit of workspace capabilities.

Dedicated-layout clarification, 12 December 2026: the user confirmed that clicking Community should open a different layout suited to management. D26 records this alongside the existing workspace model; it does not approve a visual mockup or claim a new interface has been implemented.

## Existing-product review after latest clarification

On 12 December 2026, reread [the feature catalogue](../features/FEATURE-CATALOGUE.md), including Studio/Preview, layered content, Outputs and Workspace. A scoped read of `Studio.vue` confirmed `compositionPayload()` and `publish()` use the existing Send Live path for content and composition; `PreviewComposition.php` handles media/document background selection, text/ticker state and playback preservation. This corrects the earlier image-only description. No application code was changed. The catalogue establishes separate member outputs, not one workspace-wide Live state; Connect binding must respect that. It does not establish working Connect media transport or host-camera capture.

## Repository observations

The historical baseline checkout was `admin-v1`, HEAD `c4b07a5` during initial preparation. The feature branch is now `connect-v1` (D14); this is not a new source inspection. The working tree contained pre-existing edits, generated assets and document moves/deletions. They were not restored, committed or deployed by this documentation task.

| Path | Observation relevant to Connect |
| --- | --- |
| [Studio state](../../app/Models/StudioState.php) | Per-user state and output payloads; media URLs may be resolved for output access. Not an aggregate community media service. |
| [Output page](../../resources/js/Pages/Output.vue) | GraphicStage renders state received from the output feed. |
| [Feed client](../../resources/js/lib/feed.js) | Reverb/Echo and HTTP state synchronisation; not transport for live camera/microphone media. |
| [Live event](../../app/Events/LiveStateChanged.php) | Existing studio state broadcast boundary; private Connect events need their own authorisation. |
| [Studio UI](../../resources/js/Pages/Studio.vue) | Preview/Live controls and media-source integration point. |
| [Programme renderer](../../resources/js/Components/GraphicStage.vue) | Shared graphic/media composition surface with operator controls outside output. |
| [Preview composition](../../app/PreviewComposition.php) | Existing controlled composition updates; currently not a Connect source contract. |
| [Media controller](../../app/Http/Controllers/MediaController.php) | Asset preparation and live controls; existing behaviour does not prove remote contribution routing. |
| [Plan catalogue](../../app/PlanCatalog.php) | Current feature list has no Connect entitlement. Premium creation eligibility is agreed under D02; D18 fixes one Community per Premium account; D28 clarifies five Participants is development/testing only. Production capacity is undecided; catalogue mapping/enforcement remain engineering work. |
| [Workspace access](../../app/WorkspaceAccess.php) | Existing entitlement and workspace scope; community membership must remain distinct. |
| [Staff access](../../app/StaffAccess.php) | Platform staff permissions remain separate from existing workspace team access and Community audience membership. Configurable Community roles are deferred under D09. |
| [Cache strategy](../cache/CACHE-STRATEGY.md) | Earlier, dated cache/queue/Cloudflare review. Read its environment caveats; do not assume current production settings. |

The inspected route/model scan did not identify a Connect/Community meeting implementation. This is a scoped source observation, not a full security audit or production inventory. Existing admin work and plan catalogue additions may evolve independently.

The project manifests identify Laravel 13, Inertia 3 and Vue 3 major-version ranges. Consult installed lockfile/package versions before choosing implementation APIs. This documentation task installed no packages and changed no application code or database schema.

## External references

| Reference | What it supports / what it does not establish |
| --- | --- |
| [LiveKit tokens and grants](https://docs.livekit.io/frontends/reference/tokens-grants/) | Explicit publish/subscribe permission design. Refreshed 11 December 2026. Unspecified grants can permit capabilities; deny unneeded rights explicitly. Does not implement CuePath membership. |
| [LiveKit participant management](https://docs.livekit.io/intro/basics/rooms-participants-tracks/participants/) | Server-side participant control and publishing revocation. Does not prove Connect's own route/cue implementation. |
| [LiveKit subscriptions](https://docs.livekit.io/transport/media/subscribe/) | Track subscription behaviour and management. Provider configuration must prevent backstage access, not just disable auto-subscribe in a viewer UI. |
| [LiveKit egress overview](https://docs.livekit.io/transport/media/ingress-egress/egress/) | Room/web/media export capabilities. Refreshed 11 December 2026. Does not prove the complete stable-return and self-free audio topology. |
| [LiveKit egress API](https://docs.livekit.io/reference/other/egress/api/) | Current API shapes and output-source selection. Recheck deprecations; do not copy an old web-egress example without validation. |
| [LiveKit composite recording](https://docs.livekit.io/transport/media/ingress-egress/egress/composite-recording/) | Browser-rendered composition capabilities, not a guarantee that every CuePath third-party embed can be rebroadcast. |
| [LiveKit noise and echo cancellation](https://docs.livekit.io/transport/media/noise-cancellation/) | WebRTC echo/noise options. Echo cancellation does not replace a correct self-free return. |
| [LiveKit quotas](https://docs.livekit.io/deploy/admin/quotas-and-limits/) | Separate participant, transfer and transcode resource categories. Current paid allowances and charges require a dated provider quote/check. |
| [Cloudflare Realtime SFU API](https://developers.cloudflare.com/realtime/sfu/api/) | Managed WebRTC transport alternative; existing DNS/CDN use does not provision it. |
| [Cloudflare Stream WebRTC](https://developers.cloudflare.com/stream/webrtc/) | WHIP/WHEP programme delivery and current documented limitations. Refreshed 11 December 2026; check recording/output compatibility before provider selection. |
| [Browser microphone/camera permissions](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getUserMedia) | Secure-context and member-consent requirements. Refreshed 11 December 2026. Moderator approval cannot silently enable devices. |
| [Browser display capture](https://developer.mozilla.org/en-US/docs/Web/API/MediaDevices/getDisplayMedia) | Capture permissions and differing audio-source support; reason to avoid relying on raw screen-sharing for the core Programme. |
| [YouTube developer policies](https://developers.google.com/youtube/terms/developer-policies) | Restrictions relevant to copying or manipulating embedded audiovisual content. Do not infer rebroadcast rights from successful iframe playback. |

## Subsequent code review and scope correction

The scoped `connect-v1` review covered identity/workspace access, studio publishing, output delivery/rendering, plans, companion controls and related tests. It identified per-user studio outputs, prepared-media preloading in output payloads, visibility/audio separation for ordinary backgrounds and studio-specific registration onboarding. The focused run passed 71 PHP feature tests (864 assertions) against an in-memory database and nine JavaScript tests; these are existing-feature checks, not Connect acceptance or load evidence. No Connect media implementation or production infrastructure was validated.

On 13 December 2026 the documentation records the user’s correction that five Participants is for development/testing only (D28), and the requirement for a separate member sign-in/up journey (D29). The user subsequently accepted shared account identity and authorised implementation. Separate member authentication and shared User identity are now implemented locally; see the current README.

## Evidence still required

No provider load test, compositor prototype, audio-isolation proof, cloud configuration audit, legal/name clearance, pricing commitment or production Connect deployment was completed for this pack. All performance numbers in the monitoring document are explicitly provisional targets or illustrative calculations.

Maintain evidence alongside the acceptance scenarios when implementation begins. Cite actual provider versions and measurements; do not replace unresolved gaps with optimistic narrative.

## Local implementation verification — 13 December 2026

The final relevant PHP run passed 92 tests with 978 assertions, including 21 Connect tests and the existing studio/media/team/plan/companion/auth suites. Nine JavaScript media/background tests passed. Production asset build and PHP formatting passed. Isolated browser checks passed member sign-in, organiser management, Meeting start/join, requests, private approval, withdrawal, leaving, mobile overflow and the studio Community Feed drawer. Signed worker checks rejected unsigned requests, stale signatures and unknown Meeting credentials. A dedicated Chromium tab capture produced audio and video with browser-only display surface.

A broader run included platform administration: one unchanged admin marketing report failed under SQLite because `CustomerFunnel.php` uses MySQL `JSON_UNQUOTE`. The local database account could not create a separate MySQL verification database, so no MySQL test database was created or reused. No claim of a clean full-repository test suite is made.

The local additive migration ran after an initial database export failed because the shell continued; a later export succeeded. No reset or existing-row rewrite was performed by the migration. LiveKit credentials have not been supplied, no external service was provisioned, and the actual audio-routing, compositor integration and load/recovery gates remain unverified. Nothing was deployed or committed.
