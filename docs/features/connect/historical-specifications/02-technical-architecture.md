> **PAUSED / HISTORICAL - 16 December 2026.** Superseded as current product direction. Connect is preserved for later reconsideration; this is not an active implementation or release plan. See ../ARCHIVE-STATUS.md.

# Technical architecture

Status: proposed design. Provider choice, media topology and latency have not been proven. This is not evidence that the current studio output is already a broadcast stream.

Product status is controlled by [the authoritative agreements](00-agreements-and-decisions.md). The invariants below distinguish closed outcomes from the technical safeguards proposed to deliver them. D04 fixes one community contributor on air; D16 couples visible-feed removal with audio removal. D17 reuses existing account workspace/team access; D09 defers configurable roles and permissions. D15/D18/D19 now fix one active Meeting, one Community per Premium account, a configurable five-Participant development/testing cap and immediate authenticated membership. D12/D21 inherit the existing studio content and Preview/Live baseline. D22 remains open.

## Core invariants

1. Members watch the studio Programme; they do not watch the raw Community Feed.
2. The studio has one stable Community Feed source per Community. Individual participant tracks remain internal implementation details.
3. Community Feed contains selected contributions only. It never ingests the studio Programme, backstage conversation, test audio or private cues.
4. Microphone approval does not imply Programme inclusion, even while the return source is already Live.
5. The private on-air cue follows an acknowledged Programme commit, not a client click, timer or track-publication event.
6. A contributor cannot hear their own delayed microphone through the audience player or another return path.
7. Subscription and publishing permissions are enforced by the server/media system, not by CSS or a muted player.
8. Unknown, revoked, stale or disconnected participation fails closed. Reconnection does not automatically restore on-air status.
9. V1 admits at most one community contributor to Programme at a time, including during replacements. This does not exclude the studio host or other studio sources.
10. Removing Community Feed from visible Programme also removes its audio; restoring visibility cannot bypass a fresh confirmed Send Live.

## Components and media flow

```mermaid
flowchart LR
    MEMBER[Member browser] -->|Permitted microphone and camera| BACK[Private contribution transport]
    BACK -->|Only producer-selected contributions| RETURN[Community Feed compositor]
    RETURN -->|One stable studio source| PROGRAM[Programme compositor]
    STUDIO[Studio browser and cue controls] --> PROGRAM
    HOST[Host cameras and authorised media] --> PROGRAM
    PROGRAM --> DELIVERY[Programme delivery]
    DELIVERY --> VIEWERS[Audience browsers]
    PROGRAM --> MINUS[Self-free contributor audio returns]
    MINUS --> MEMBER
    PROGRAM --> DEST[Supported OBS projector and recording destinations]
    API[Laravel membership permissions and orchestration] -.-> BACK
    API -.-> RETURN
    API -.-> PROGRAM
```

The architecture has two composition responsibilities: form a community contribution feed, then include that source within the studio Programme. A provider may combine those responsibilities efficiently, but must preserve the boundaries and stable-source contract.

Laravel controls identity, access, meetings, moderation, state transitions, entitlements and usage. Vue supplies the user experience. A managed media service handles WebRTC connections, relay/TURN support and track access. Dedicated composition/mixing services produce Community Feed and Programme outputs. Do not relay video through PHP, database jobs or Reverb events.

Reverb/Echo may carry authorised control and presence events; events must never become authority for media permissions. A trusted media worker reconciles intended state against actual provider/compositor state.

## Member authentication and access boundary

D29 requires dedicated Connect sign-in/up and member navigation, independent of studio workspace setup. The current `CustomerAuthController` registration/onboarding flow creates a studio workspace; do not apply that requirement to members joining a Community. Preserve the intended Community/Meeting destination through authentication and applicable verification.

Agreed and locally implemented backend: reuse the existing User identity with separate Community membership records; retain existing studio/team authorization and entitlement checks. Member attendance must not inherit studio onboarding or producer-subscription requirements. Joining does not change `account_owner_id`, reserve a team seat or authorize production. Scope Community removal to membership and media credentials. Identity/session reuse and cross-surface navigation must be reviewed during implementation, not assumed proven by separate login pages.

## Management, studio and audience surfaces

D26 requires a dedicated Community management layout, separate from the studio and audience Meeting view. All three use authoritative Community/Meeting/Programme state; the management layout does not create a second production authority. Existing workspace/team access protects management and studio operations, while Community audience membership protects attendance. No configurable role-settings system is required for v1.

Keep the media lifecycle independent of management-page component lifecycles. Navigation is not an off-air or Send Live command. If local media capture cannot survive navigation, explicitly preserve the owning browser context or perform a visible controlled disconnect; never silently lose capture while claiming readiness. A newly loaded view reads confirmed state and cannot infer publication rights from cached UI state. Operator controls are excluded from Programme rendering.

## Stable identity, renewable transport

Proposed logical source: `community-feed:{community_id}`. The manager selects an authenticated application resource once. This is a proposed internal identifier, not an implemented URL.

Resolve it to the current Meeting and generation through a server-side binding. Provider room IDs, track IDs, reconnect URLs, signed credentials and worker instances may change without changing the library source. A stable identity does not mean an immortal public bearer token.

D06 fixes source identity. D15 fixes one active Meeting per Community. D18 caps Community creation at one per Premium account. D28 sets a configurable five-Participant cap for development/testing only; production Meeting capacity is not yet set. Enforce attendance atomically across concurrent joins; membership itself is immediate under D19 and grants no production capabilities. The binding must resolve one selected Meeting generation unambiguously. On Meeting end, the source remains in the library but resolves to an explicit idle state. Starting the next Meeting must not replay old media or inherit old on-air approvals. Ownership transfer, account suspension and credential rotation must retain source identity while revoking old access.

The same stable return source can support changing speakers and later a panel. Do not store provider playback URLs as permanent user-facing links.

The workspace shares libraries but not a single Live output: each team member has a separate output. The Programme binding must identify the intended operator’s studio state/output. Community management navigation or another member’s Send Live must not silently switch that binding. See the [feature catalogue](../features/FEATURE-CATALOGUE.md#workspace-and-phone-companion).

## Participant and production state

```text
watching -> hand_raised -> invited -> connecting -> ready
ready -> take_pending -> on_air -> returning -> watching
any active state -> withdrawn / denied / expired / disconnected / removed
```

Keep member consent, requested device types, moderator approval, track readiness, selected-return inclusion and Programme inclusion as separate facts. Audio and camera may have different readiness and permissions.

Proposed commit sequence:

1. Producer submits the single prepared contributor and explicit replacement intent, expected Meeting revision and idempotency key. D21 reuses the existing Preview/Send Live controls; D04 excludes Add alongside the current contributor in v1.
2. Laravel checks existing workspace access, Community membership, entitlement, binding, generation, consent and track readiness. It creates a pending production command transactionally.
3. A media worker applies the selection and audio routes. The Programme either takes Community Feed or commits an update to an already-live return.
4. The compositor acknowledges the exact Meeting generation, source selection and Programme revision. A process-accepted response alone is insufficient; define an output/readiness acknowledgement in the proof.
5. Laravel records on-air status and emits private/member and authorised operator events. The member receives the spoken cue and persistent indicator.
6. If acknowledgement times out, show “Still waiting”, remove provisional routes and reconcile. Never issue a success cue to hide an uncertain result.

Use one producer lease per Meeting, revision checks, idempotent commands and deduplicated/signed provider webhooks. A delayed acknowledgement for a removed member or previous Meeting must not reopen a route. An authorised producer off-air command overrides an outstanding take. Separate moderator permissions are deferred under D09. Operator actions use existing workspace access; operational titles do not grant additional authority.

### Return source already Live

This is a required scenario, not an edge to defer. An approved newcomer publishes only to the private preparation path. The existing return remains unchanged until Send Live commits the prepared set. Replace removes A and includes B atomically, without overlapping community microphones. Add alongside A is excluded from v1. Selection and approval do neither. Maintain one source, with an internal contribution-selection gate. The audience must not subscribe directly to newly published backstage tracks.

## Audio routing

| Destination | Allowed inputs | Excluded inputs |
| --- | --- | --- |
| Community Feed | On-air community microphones selected for the return | Studio Programme, backstage talk, cues, unapproved microphones |
| Audience Programme | Host/programme sources plus selected Community Feed | Private monitoring and backstage audio |
| Contributor A headphones | Host/programme audio plus other on-air contributors | A's microphone, delayed full audience audio, duplicate programme return |
| Moderator backstage | Explicitly invited backstage contributors | Automatic publication to Programme |
| Operator monitoring | Explicitly selected Preview or Live monitor | Automatic insertion into Programme |
| Private “You are live now” cue | Local cue bus for the intended member | Recording, Community Feed and audience Programme |

The studio receives only one aggregate return, but internal per-member tracks or pre-mix audio buses must remain available to generate self-free returns. A finished mixed waveform alone cannot reliably recover all required isolated sources. This is a provider/compositor selection gate.

D08 is agreed even while G03 remains unproven. Do not simply mute all Programme audio for a speaker; they still need the host and allowed Programme media. Other community contributors remain private in v1. When speaking ends, atomically switch from the self-free return to the normal audience mix. Stop or silence the delayed player audio first. Headphones are recommended; echo cancellation supplements routing and does not replace it.

Exclude local operator desktop audio from the broadcast pipeline. The current Preview listening controls do not prove isolated OS-device routing, especially for third-party embedded players.

## Video and timing

A speaking member should see the composed Programme containing their selected camera. Also allow a labelled, muted local self-preview for device confidence. The local preview is not proof of being on air. Production acknowledgement proves insertion into the output pipeline; it cannot prove every viewer has already rendered that frame.

Track video visibility and audio inclusion independently. Enforce a layout containing the selected camera when camera-on participation is promised. Microphone-only requests must be labelled and represented in the feed layout; removing that feed from Programme takes its audio off air too.

Do not drive spoken conversation through a delayed HLS audience player. Before participation, migrate the member to the low-latency path, silence the old player, validate readiness and then permit a take. Low-latency delivery and recording options need provider-specific validation; one protocol may not support every destination or recording requirement.

## Feed visibility, audio and status: agreed D16

Removing Community Feed from the visible Programme also removes its audio in the same production commit. The contributor receives off-air status and resumes normal audience listening after the self-free path is stopped. A subsequent contribution requires a fresh producer Send Live and confirmed cue; merely restoring a layout must not reopen a microphone route.

Track video and audio routes separately internally so the system can verify that both changed. Apply this coupled rule to layout changes, keyboard actions, source replacement, API calls and recovery. A studio preview tile being hidden or scrolled off screen changes nothing in Programme.

An approved microphone-only contribution is distinct from hiding Community Feed: it has no camera track, but remains represented in the visible feed layout. It follows the same removal rule. Camera-on contributors must see their included camera (R08); hiding their feed cannot leave their audio on air.

## Phase A minimum access boundary

The media proof must enforce private preparation from its first test. Full Community onboarding can wait for Phase B; access enforcement cannot.

Required Phase A boundary: isolated test tenant/Meeting; distinct authenticated workspace operator, member A, member B and outsider identities; server-issued short-lived credentials scoped to that Meeting and required media capability; audience publishing explicitly denied; backstage subscriptions restricted to test staff/trusted workers; signed/deduplicated callbacks; generation-aware production commits; and effective publication/subscription revocation.

Never use a public room, shared administrator token, client-only muted tracks or “we trust the test participant” as evidence of isolation. Real-media tests must attempt outsider subscription, publish-before-approval, approval-while-feed-live and re-entry after revocation. Phase B replaces test provisioning with production workspace access, Community membership and entitlements and hardens it without weakening these guarantees.

## Media-service approach

Recommended first evaluation: managed LiveKit for interactive contribution transport and control, with a dedicated custom compositor/mixer. Evaluate Cloudflare Realtime as an alternative and programme distribution options separately. Source documentation is listed in [the references](06-sources-and-baseline.md#external-references).

LiveKit egress can export a room or web source, but that does not by itself prove a continuous low-latency, stable return publisher with individual self-free audio returns. The proof must establish the compositor's inputs, output transport, route isolation and recovery. Do not assume a single egress API call completes the architecture.

Avoid raw screen-sharing as the production foundation: permissions, accidental UI capture, browser lifecycle and audio-source support differ. Render a controlled Programme surface. An OBS ingest bridge can be evaluated for a pilot, but must not become a mandatory installed client without an explicit product decision.

## Security and privacy

- Authenticate application requests and issue short-lived Meeting-scoped media credentials only after current workspace/operator or Community audience/contributor checks, as appropriate.
- Audience clients receive Programme-only access and explicit publishing denial. Backstage subscribers are restricted to the needed staff and trusted workers.
- Never provide browser clients with provider administrator credentials, raw ingest secrets or the current studio's reusable output token as membership access.
- Account workspace, team access, Community membership, Meeting, studio binding and provider identities must be checked together to prevent cross-Community leakage.
- Suspension/removal disconnects current media connections and revokes publishing/subscription access; token expiry alone is insufficient.
- Device approval is not device consent. A member can withdraw immediately. Record consent state without storing raw camera/microphone content unnecessarily.
- Define recording consent, retention, deletion, participant-list visibility and minor-account policies before enabling those features.
- Composition services need access to clear media to mix it. Do not advertise end-to-end encryption that excludes the compositor; document actual encryption and trust boundaries.

## Failure behaviour

| Failure | Required behaviour |
| --- | --- |
| Member loses connection | Remove route, mark disconnected, keep Programme running; require renewed readiness before re-entry. |
| Producer loses connection | Retain last confirmed composition for a defined lease/grace period; offer authorised takeover; no new automatic takes. |
| Return compositor fails | Switch to a deliberate unavailable/holding source; preserve other studio content; mark affected contributions off air. |
| Programme compositor fails | Show Programme unavailable and attempt controlled recovery; never show a stale “you are live” claim. |
| Control event or webhook delayed | Reconcile against authoritative state; reject stale revisions and generations. |
| Redis/presence unavailable | Attendance becomes uncertain; production permission remains server-authorised; disable unconfirmable transitions. |
| Plan expires during a Meeting | Apply the accepted grace policy; do not invent an automatic mid-speech cutoff. |

Numeric timeouts and grace periods remain provisional until the proof and product decisions establish acceptable behaviour.
