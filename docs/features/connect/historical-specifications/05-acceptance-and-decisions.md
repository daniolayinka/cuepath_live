> **PAUSED / HISTORICAL - 16 December 2026.** Superseded as current product direction. Connect is preserved for later reconsideration; this is not an active implementation or release plan. See ../ARCHIVE-STATUS.md.

# Acceptance, decisions and handover gates

Status updated 13 December 2026: application tests and isolated browser workflows now exercise parts of Connect. Real-media end-to-end scenarios below remain unverified until LiveKit configuration and measured testing. Existing studio passes alone remain insufficient.

## Requirement and decision authority

The sole [decision register](00-agreements-and-decisions.md#decision-register) records agreed outcomes, source statements and remaining choices. This document tracks verification, not a second set of decisions. Application evidence is recorded in `tests/Feature/ConnectAuthTest.php` and `tests/Feature/ConnectWorkflowTest.php`; the local browser workflow exercised organiser/member access, requests and waiting without a configured media service. These do not constitute real-media acceptance.

D06 (stable feed), D08 (self-free audio) and the other closed requirements remain agreed while implementation evidence is absent. D04 and D16 are closed: one community contributor at a time, and visible-feed removal also takes audio off air. D09 defers configurable permissions and D17 reuses workspace/team access. D15/D18/D19 are closed: one active Meeting, one Community per Premium account, a configurable five-Participant development/testing cap and immediate authenticated membership. D12/D21 inherit existing content and Preview/Live behaviour; recurrence under D22 remains open.

## End-to-end acceptance scenarios

| ID | Scenario | Required result |
| --- | --- | --- |
| A01 (R04/D23) | Member watches Programme | Same selected studio composition is delivered; no operator controls, private Preview or backstage content is visible/audible. |
| A02 (R05/D06) | Stable return source | The studio adds Community Feed once; switching A to B and starting a subsequent Meeting does not require changing its logical link/source. |
| A03 | Approval before take | Member consents/connects; receives waiting state. Audience cannot obtain their tracks or hear them, including through manipulated clients. |
| A04 | Take return source Live | Source and contribution are ready; acknowledged Programme commit precedes private cue and persistent Live indicator. |
| A05 (D07/D21) | Approve B while A is Live | B stays private. Approval/selection does not change A. The existing Send Live workflow commits the prepared replacement A off/B on atomically, without a separate mandatory Replace button; No Add-alongside action or overlapping community microphone routes are permitted in v1. No new source/link. |
| A06 | Speaker sees themselves | Selected camera appears in the finished Programme; muted local self-preview is labelled separately; microphone-only requests are labelled and represented in the visible feed. |
| A07a (R09/D08) | Mandatory self-free baseline | Host plus A plus programme media: A hears the allowed Programme except A; audience hears A. After returning A to audience, normal full-mix listening resumes without duplicate playback. |
| A07b (future only; outside v1) | Simultaneous self-free conversation | Host plus A plus B plus programme media: A hears all allowed inputs except A; B hears all except B; audience hears the intended full mix. Future architecture validation only. D04 excludes this scenario from v1; its absence or deferral does not fail v1 acceptance. |
| A08 | Stop speaking / take off air | Routing ends, member sees off-air state, and full audience audio replaces the self-free return without duplicate playback. |
| A09 | Loop prevention | Community Feed never re-ingests Programme audio/video. Deliberately opening audience playback on a contributor device does not create a second audible return path through the app. |
| A10 | Device consent/revocation | Camera/mic are not requested for viewing; denial and withdrawal are handled; staff cannot force devices on. |
| A11 | Reconnect | Network loss removes unsafe contribution routes; reconnect requires readiness and a new take, not automatic restoration. |
| A12 | Stale commands | Duplicate takes, delayed provider events, off-air racing a take and previous Meeting generations cannot reopen a route or issue a false cue. |
| A13 | Membership isolation | Pending, suspended, removed and foreign-Community users cannot join or subscribe; active revoked connections are disconnected. |
| A14 (D09/D10) | Producer takeover and role boundaries | Accepted lease/grace policy prevents conflicting managers. Verify existing workspace operator access and reject audience attempts to perform production actions. Separate role settings and moderator permission tiers are outside v1. |
| A15 | Programme/compositor failure | Accurate unavailable/off-air states, holding fallback and controlled generation recovery; no frozen false Live claim. |
| A16 | Cue accessibility | Audible cue stays private; visual equivalent persists; autoplay-blocked audio does not prevent accurate status. |
| A17 | Output compatibility | Existing OBS/projector behaviour remains usable; required Connect sources appear on supported destinations with synchronised state. |
| A18 | Limits and usage | Admission/capacity/expiry policies are enforced, usage is deduplicated and actual provider totals reconcile within an accepted tolerance. |
| A19 | Recording disabled/enabled | Disabled means no recording jobs. Enabled mode requires accepted consent/access/retention and verified private-audio exclusions. |
| A20 | Rollback | Disable new Connect activity safely without removing studio libraries, resetting databases or stranding open publication permissions. |

## Management layout acceptance

- **A24 / R15 / D26:** clicking Community opens a dedicated management layout within the selected account workspace. An invited team member can use it under existing workspace access; an audience-only member cannot access it through navigation, direct URLs or API calls.
- **A25 / D07 / D26:** management supports members, Meetings, requests/readiness and feed status; the related studio controls Programme composition and final Send Live. Approval from management leaves the contributor waiting. No role/permission settings page is required.
- **A26 / D26:** moving between management and studio retains the correct Community/Meeting/feed context and confirmed on-air state. Test active and waiting contributors, page reloads, stale data and local capture continuity; no silent republishing, reset or false readiness. Management and private controls never appear in audience/OBS/projector output.

## Mandatory agreed-scope acceptance

- **A27 / D15 / D18 / D28:** one Premium account cannot create a second Community; a Community cannot start a second active Meeting; under the development/testing configuration, five Participants can attend and a sixth admission is rejected clearly. Repeat with another configured test capacity to demonstrate that five is not hard-coded. Concurrent requests cannot bypass the configured limits. These tests do not cap Community membership or establish a production Participant allowance (D28).
- **A28 / D19:** any authenticated account can join immediately, without membership approval. Membership alone cannot publish tracks, change Programme, end a Meeting or invoke workspace management actions. Contribution approval remains separate.
- **A29 / D12 / D21:** existing Preview preparation does not change Live; Send Live publishes the prepared composition to the bound operator’s output. Verify existing text/background/ticker, media and document compositions against the feature catalogue; retain explicit Live controls and prevent another workspace member’s separate output from changing the Meeting binding. Source-delivery failures must be surfaced, not silently excluded from coverage.
- **A21 / D16:** removing Community Feed from visible Programme removes its audio in the same commit. Confirm off-air status, normal audience listening and no automatic republishing on layout restore. Repeat through every removal path; microphone-only contributions obey the same rule.
- **A22 / D17:** the account admin can use existing workspace invitations, and an invited team member can manage the account Community under existing workspace access. Management does not transfer ownership/billing; audience membership never grants workspace access. No new role-assignment/settings flow is required.

- **A30 / D27:** the Community directory uses **Members** and the active Meeting list uses **Participants**. Verify that membership persists after leaving a Meeting, the Participant list reflects current attendance, Contributor requires approval to prepare devices, and On-air contributor requires confirmed studio inclusion. Team member remains the workspace term. These labels grant no additional permissions.

- **A31 / D29:** a new member follows a Community/Meeting link through dedicated Connect sign-up and applicable verification to the intended destination, without studio workspace creation or producer billing. Existing members sign in through Connect; recovery preserves the intended destination. Studio onboarding remains available for studio use. Joining a Community does not grant team access, change workspace ownership or consume a team seat.

## Scope-dependent acceptance

- **A23 / D22:** recurring-series tests are v1 gates only if recurrence is explicitly included. Manually creating a later Meeting in the same Community is not proof of recurrence automation.
- Recording tests A19 apply only to an accepted recording release. Recording-disabled behaviour remains required if recording is excluded.

## Test layers

- **Application feature tests:** existing workspace/team, Community membership and tenant checks, entitlement and quotas, state transitions, revisions/idempotency, signed webhook handling and generation turnover. Use isolated test data; never reset the working application database.
- **Media integration tests:** real provider rooms/workers, private subscription enforcement, track routing, stable binding, two distinct contributor identities, Programme acknowledgement and revocation. Prove alternating community speakers without overlap. A07b is future-only and excluded from v1. Mock tests alone cannot prove isolation.
- **Browser tests:** supported desktop Chrome/Edge, Safari, Android Chrome and iOS Safari candidates; permissions, autoplay, waiting/live/off-air transitions, keyboard/screen-reader operation and local/programme view distinction. Final support matrix is a measured release decision.
- **Network tests:** measured baseline plus constrained bandwidth, jitter, packet loss, TURN-only connections, interrupted Wi-Fi/mobile handoff and offline/reconnect. Define exact profiles and record results rather than claiming universal 4G support.
- **Load and failure tests:** capped audience tiers, contributor counts, simultaneous Meetings, worker loss, provider disruption, queue backlog, Redis/presence loss and delayed/duplicate callbacks.
- **Audio verification:** identifiable synthetic tones per source and private cue; assert inclusion/exclusion at Programme, return and recording outputs. Do not rely only on a human listening to one browser.

For evidence capture record build/commit, environment, provider/API version, devices, network profile, audience/contributor counts, durations, measured percentiles, failures and responsible reviewer. Screenshots show interface state; they do not prove a private media route is inaccessible.

## Release gates

1. **Architecture gate:** Phase A scoped credentials, server-side private-track denial and revocation are demonstrated with stable source, provider/compositor topology, self-free audio and confirmed cue. G01–G05/G12/G16 have proof-level evidence; full production hardening follows Phase B.
2. **Private pilot gate:** adopted vocabulary implemented consistently, accepted limits and existing workspace access, membership isolation, operational ownership, browser checks and rehearsed off-air controls. No unresolved privacy or unapproved-routing defect.
3. **Paid launch gate:** measured capacity and cost, quota/expiry policy, usage reconciliation, support/on-call coverage, recovery drills and documented source restrictions.
4. **Expansion gate:** retention/demand evidence, acceptable unit economics, tested panel topology and recording/privacy approval where applicable.

Do not equate an application build, an existing studio test suite, a mocked provider response or a successful single-person demo with acceptance of these gates.

## Review handover

Read the authoritative register first. Do not reopen closed D01–D04/D06–D09/D14/D16–D17/D23–D26. D04 and D16 now fix the v1 contribution and layout/audio contract. D17 reuses account workspace/team management; D09 defers configurable permissions. D15/D18/D19 close concurrency, admission and initial allowances. Reuse existing content and production workflows under D12/D21. Resolve recurrence scope separately; remaining delivery and capacity proof is engineering work. Appoint leads, approve the proof environment/spend, and obtain production release approval separately; local implementation was already authorised on 13 December 2026.
