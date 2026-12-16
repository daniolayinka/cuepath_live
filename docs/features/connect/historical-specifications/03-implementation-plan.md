> **PAUSED / HISTORICAL - 16 December 2026.** Superseded as current product direction. Connect is preserved for later reconsideration; this is not an active implementation or release plan. See ../ARCHIVE-STATUS.md.

# Implementation plan

Historical implementation plan, updated 13 December 2026: core application routes, tables and LiveKit integration are now implemented locally. Read the README for actual routes and configuration. Media verification and production release gates remain open.

See [the authoritative decision register](00-agreements-and-decisions.md#decision-register). Architecture records do not reopen agreed product outcomes.

## Verified starting point

At review on 11 December 2026, the checkout was `admin-v1`, HEAD `c4b07a5`, with unrelated local changes. The current source has Laravel/Inertia/Vue, studio state, media controls, Reverb/Echo state delivery, a plan catalogue and staff access. No Connect implementation was found in the inspected model/routes scan. Production configuration and deployed behaviour were not audited for this feature.

The current output page renders a shared graphic/media state in each browser. It is not already a single encoded Programme transport. Camera capture, aggregate return composition, contributor audio returns and authorised audience delivery are new capabilities.

## Existing feature baseline

Read [the feature catalogue](../features/FEATURE-CATALOGUE.md) before designing Connect integration. Preview stages composition; Send Live publishes; explicit Live controls affect current output. Reuse the existing text/background/ticker, media and document workflows. Workspace libraries are shared but each member has a separate output, so bind the intended studio state explicitly. Existing content types are not a new product-choice checklist. The proof must verify composition/delivery compatibility, including documented embedded-source limitations.

## Existing integration points

| Existing code | Proposed extension or reuse |
| --- | --- |
| `app/Models/StudioState.php` | Preserve studio revisions; add an explicit Connect source/binding contract without putting provider secrets in public payloads. |
| `app/PreviewComposition.php` | Extend only after defining Connect source validation and atomic take semantics. Existing media/document composition and playback preservation are not yet a Connect remote-source contract; extend the existing Preview/Send Live model rather than creating a parallel workflow. |
| `app/Http/Controllers/MediaController.php` | Reuse authorisation patterns; do not pretend Community Feed is an uploaded file or long-lived public URL. |
| `resources/js/Pages/Studio.vue` | One Community Feed source, readiness drawer, source health, take/off-air controls and accurate output indicators. |
| `resources/js/Components/GraphicStage.vue` | Reuse graphics/layout rendering for a controlled compositor view; keep operator UI outside audience output. |
| `MediaLayer.vue`, `MediaBackdrop.vue` | Introduce a deliberate live-source adapter with reconnect and idle behaviour; do not infer compatibility from an MP4/YouTube player. |
| `resources/js/lib/feed.js`, `app/Events/LiveStateChanged.php` | Preserve studio feed behaviour; use separately authorised Connect channels and do not expose membership data through existing output channels. |
| `app/PlanCatalog.php`, `app/WorkspaceAccess.php` | Add explicit Connect feature and quota checks through the current entitlement system. |
| `app/StaffAccess.php` | Keep platform support/oversight distinct from existing workspace operators and Community audience membership; no new configurable role hierarchy in v1. |
| `app/R2MediaStorage.php` | Potential recording storage destination after consent, lifecycle and provider compatibility are resolved. |

Use installed package versions and current provider APIs when implementation begins. No dependency or provider choice is approved by this pack. Read applicable repository rules before editing application code.

## Proposed data model

Names below are illustrative, with a `connect_` prefix to avoid collisions.

| Record | Important fields and constraints |
| --- | --- |
| `connect_communities` | Existing account workspace association (D17), optional creator attribution, name/slug, membership mode, status and stable feed source ID; enforce one Community per Premium account (D18). Reuse existing ownership/team/billing relationships; no separate Community-owner hierarchy. |
| `connect_memberships` | Community, user, membership state; immediate authenticated joining (D19); unique Community/user pair; no workspace-team privilege inheritance. |
| `connect_meetings` | Community, schedule, lifecycle, generation, capacity settings, recording policy; one active Meeting per Community (D15), configurable capacity: five Participants during development/testing only (D28); production limit unresolved. |
| `connect_attendances` | Meeting/user/device identity, joins/leaves and duration aggregation; distinguish a device connection from a unique person. |
| `connect_participation_requests` | Requested audio/video, queue order, decision, expiry and moderator; enforce one current request per member/Meeting. |
| `connect_contributions` | Member, Meeting generation, device/track references, consent, readiness, selected/on-air status and revocation. |
| `connect_programme_bindings` | Meeting, stable source, studio state/controller, lease and Programme generation. |
| `connect_production_commands` | Idempotency key, expected revision, prepared contributor in the existing Preview/Send Live workflow (D04/D21), coupled visual/audio removal (D16), acknowledgement, timeout and compensating result. |
| `connect_usage_events` | Provider event ID, billable unit, amount, Meeting and timestamp; deduplicate before charging/aggregation. |
| Audit events | Actor, scoped action, target, before/after state, generation, request ID and time; redact credentials and sensitive media metadata. |

Store durable membership and moderation decisions in the database. Use TTL-based shared presence for short-lived connections. Do not write every media heartbeat as a full attendance row. Use additive migrations, explicit indexes and reviewed retention jobs; never `migrate:fresh`.

## Proposed application contracts

| Capability | Suggested route family / action |
| --- | --- |
| Community creation and settings | `/connect/communities`, protected by creation entitlement and ownership. |
| Join/request membership | `/connect/communities/{community}/membership`; moderation actions separately authorised. |
| Meeting scheduling and lifecycle | `/connect/communities/{community}/meetings`; start/end operations are idempotent. |
| Meeting access | `/connect/meetings/{meeting}/join`; server resolves current access and capacity before issuing credentials. |
| Participation request | `/connect/meetings/{meeting}/hands`; raise, withdraw, approve, deny and expire. |
| Device/readiness status | `/connect/meetings/{meeting}/contributions/{contribution}`; client readiness is evidence to validate, not authority to go Live. |
| Studio binding | Resolve `community-feed:{community_id}` through an authenticated endpoint; preserve its stable source identity. |
| Production take/off-air | `/connect/meetings/{meeting}/production`; require existing workspace operator access, revision, generation and idempotency key. |
| Provider callbacks | Dedicated signed webhook endpoint; replay protection, deduplication, sequence handling and reconciliation. |

The table above preserves the initial proposed contracts; consult `routes/web.php` and the README for the implemented routes. Preserve the adopted product vocabulary while following current named-route and API conventions; technical signatures remain provisional. Avoid reusing a public studio output URL as a member credential. Establish error contracts for pending membership, expired invitations, full capacity, lost readiness and revoked access.

## Media orchestration

Define a provider adapter boundary for room creation, scoped credentials, participant permissions, disconnect, track health and signed events. Define a compositor boundary for stable source resolution, intended route selection, Programme commit acknowledgement, health and rollback.

Use transactionally recorded intent plus an outbox/reconciliation worker. Do not hold database transactions open across provider calls. A successful database write followed by a failed provider call must remain visibly pending/failed, with compensating route removal where needed. Provider retries must be idempotent.

Use independent worker queues for media orchestration, usage ingestion and recording processing. Keep billing and authentication work responsive. Verify actual queue/cache drivers and shared coordination before deployment; a previous local cache review does not establish current production settings. See [the cache strategy](../cache/CACHE-STRATEGY.md).

## Dedicated member authentication and onboarding

Deliver D29 in Phase B: member sign-in/up, destination preservation and member navigation, without forcing studio workspace creation or producer billing. Studio onboarding remains available for studio use. The agreed identity design reuses User accounts with independent Community memberships, without changing workspace ownership on joining. Exact routes, session handling and components remain implementation design work. Cover existing accounts, new member registration, applicable verification, password recovery and safe return to the intended Community/Meeting.

## Community management interface

Implement the dedicated D26 management layout in the existing application/workspace context. Its member, Meeting, attendance/request and feed-management views share domain services and authoritative state with the studio. Do not put all Community administration inside the studio source drawer, and do not introduce a separate permissions/delegation settings feature.

The Community entry opens management; the related studio link opens Programme production with the intended Community/Meeting binding. Audience join routes open the member experience, not management. Reuse existing workspace access checks for every management request, including direct URLs and asynchronous actions. Exact components and route names remain design proposals.

Include the management shell and workspace scoping in Phase B, then active-Meeting requests/readiness, studio handoff and continuity checks in Phase C. Test navigation with a live contribution and private preparation in progress; component unmounting must not silently reset or publish media state.

## Delivery phases and exit gates

| Phase | Work | Exit evidence |
| --- | --- | --- |
| A: access-controlled media proof | Isolated identities, capability/Meeting-scoped credentials, server-side publish/subscribe denial, revocation, managed transport, stable aggregate return, composition, self-free audio and confirmed cue. | Outsider/unapproved access denied in real media; same source survives speaker changes; single-contributor baseline proven. A-to-B replacement has no overlapping community microphones; visual-feed removal also removes audio (D16). |
| B: production access foundation | Productise Phase A access controls with existing workspace/team access, Community audience membership, dedicated member sign-in/up without studio onboarding, dedicated management shell, Meeting lifecycle and plan checks. | Tenant-isolation and entitlement tests; membership removal terminates current access; no regression from Phase A isolation. |
| C: integrated pilot | Dedicated Community management views, studio source drawer, raised hands, private preparation, take/off-air controls, attendance, management/studio continuity and browser support. | Full rehearsal with two independent organisers, one non-religious; supported mobile/desktop scenarios pass. |
| D: operational readiness | Quotas, usage ledger, alerts, capacity tests, failure recovery, support procedures and optional recording gate. | Cost envelope, approved limits and incident drills; all launch blockers closed. |
| E: proposed expansion | Discovery, recurrence automation (D22), reminders and consented replays. Simultaneous community conversation is future scope beyond the agreed one-speaker v1 mode (D04). | Accepted expansion scope, demand/retention evidence and measured unit economics; recording requires its own gate. |

Do not assign a fixed delivery date before Phase A resolves the media topology. Estimate separately for application work, media/compositor work and operational hardening. Record provider lead times and engineering capacity as dependencies.

## Phase A access implementation

Implement the [minimum proof boundary](02-technical-architecture.md#phase-a-minimum-access-boundary) before interpreting waiting-room or routing tests as isolation evidence. Provision isolated identities, scoped server-generated credentials and effective revocation even when production membership screens are absent. Test helpers must not grant broad provider administrator access to browsers.

D09 defers configurable roles and permissions beyond v1. The proof still uses least-privilege operator/audience/contributor media credentials; Phase B connects these to existing workspace access and Community membership. No role-settings feature or new moderator hierarchy is a production launch dependency. Record the test access policy with evidence.

## Evaluation proof

Compare at least two viable approaches: managed interactive transport plus custom controlled compositor, and an OBS-ingest bridge for a limited pilot. Browser-only user access is required; OBS must remain optional unless the product direction is explicitly revised.

For each approach record: aggregate return output transport, Programme ingest/output support, per-contributor audio routing, latency distribution, mobile compatibility, reconnection, provider limits, recording path, engineering effort and measured cost. Do not select on subscription headline price alone.

## Release and rollback

- D14 records `connect-v1` as the chosen feature branch. Named leads and implementation authorisation remain separate; do not merge unrelated admin work.
- Use a disabled-by-default Connect entitlement/feature flag, followed by an organiser allowlist and capacity-capped pilot.
- Keep existing studio, OBS and projector workflows working without Connect enabled.
- Review incremental schema changes and back up applicable data before migrations. Never reset a live database.
- Rollback must stop new Connect admission and production takes, revoke contribution access, preserve membership/audit records, and leave ordinary studio operation usable.
- Deploy workers/media services and application changes in a compatible sequence; version credentials, event schemas and Meeting generations.
- No automatic provider purchase, production configuration change or deployment is authorised by this pack.
