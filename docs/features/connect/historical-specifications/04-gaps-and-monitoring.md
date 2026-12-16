> **PAUSED / HISTORICAL - 16 December 2026.** Superseded as current product direction. Connect is preserved for later reconsideration; this is not an active implementation or release plan. See ../ARCHIVE-STATUS.md.

# Gaps, constraints and operational monitoring

Status: engineering register, reconciled 12 December 2026. Product agreement status belongs to [the authoritative decision record](00-agreements-and-decisions.md); an open engineering gap does not reopen an agreed outcome. All owners are role recommendations; individual owners remain unassigned. A target below is an initial engineering proposal, not a measured service guarantee.

## Gap register

| ID | Gap or decision | Impact | Proposed owner | Required evidence / resolution | Status |
| --- | --- | --- | --- | --- | --- |
| G01 | Programme is currently rendered state, not an encoded media service | The present output link cannot be assumed to carry an aggregate broadcast | Media lead | Demonstrate host, graphics and Community Feed in one deliverable Programme | Open: launch blocker |
| G02 | Implement agreed D06 stable return publishing and source rebinding | Changing speakers or restarting a worker could break the studio source | Media lead | Same logical source survives speaker changes, reconnect and a new Meeting generation | Open: launch blocker |
| G03 | Per-contributor self-free audio | Speakers hear themselves or lose the rest of the meeting | Audio/media lead | A07a: host, one community speaker and programme media; speaker excludes only themselves, then A-to-B replacement without overlap. A07b is future-only, not a v1 blocker | Open: launch blocker |
| G04 | Approval while Community Feed is already Live | A newly approved microphone could leak immediately | Application + media leads | Fail-closed preparation route and producer-confirmed contribution commit | Open: launch blocker |
| G05 | Cue truthfulness and delayed acknowledgements | A member is told they are Live when they are not, or after removal | Application + media leads | Generation/revision-aware acknowledgements, timeout and stale-event tests | Open: launch blocker |
| G06 | Third-party media/YouTube and source rights | Playback may work locally but fail or be unsuitable for rebroadcast | Product + media leads | Supported-source matrix and rights/terms review; no bypass extraction | Open: restricted scope |
| G07 | Provider, region, TURN, firewall and transport choice | Unreliable access, latency or unplanned relay expense | Media + operations leads | Tested network/device matrix and provider comparison | Open: launch blocker |
| G08 | Capacity and entitlement allowances | Unbounded spend or mid-event failures | Product + finance + operations | D04 fixes one on-air community contributor. D15 fixes one active Meeting; D18 fixes one Community per Premium account. D28 sets five Participants only for configurable development/testing capacity; production limits remain open. Implement and test the configured caps; resolve spending limits and D10 expiry policy | Open: launch blocker |
| G09 | Current production coordination/queue configuration | Local locks, synchronous jobs or missing workers undermine reliability | Operations | Verify actual shared state, queue workers, eviction and recovery configuration | Open: launch blocker |
| G10 | Browser audio permission, autoplay and device routing | Private cues or programme audio may be silent; desktop capture may leak Preview | Frontend + media leads | Explicit join interaction, device check, visual cue and browser/OS test evidence | Open: launch blocker |
| G11 | Mobile backgrounding and interrupted devices | A member may appear ready while their tracks stopped | Frontend + media leads | Calls, sleep, tab changes, denied permissions and reconnection tests | Open: pilot blocker |
| G12 | Membership revocation and cross-Community isolation | Removed users retain streams; another Community receives private media | Security + application leads | Phase A scoped test identities, server/media deny rules and revocation with adversarial media tests; Phase B production membership provisioning preserves these guarantees | Open: launch blocker |
| G13 | Recording, transcripts and participant privacy | Unclear consent, retention, deletion and access | Product + privacy + operations | Approved policy and enforced lifecycle before enabling recording | Open: feature blocked |
| G14 | Compositor trust and encryption claims | Misleading privacy promises or inaccessible encrypted inputs | Security + media leads | Document trusted components and encryption boundaries | Open: launch blocker |
| G15 | Producer disconnect and takeover | Meeting becomes uncontrollable or two producers conflict | Application + operations | D10 lease expiry/grace policy, authorised producer takeover and conflict tests; configurable moderator permissions are deferred under D09; operator access follows the existing workspace model | Open: launch blocker |
| G16 | Audience delay to interactive promotion | New speaker hears a delayed host or duplicate audio | Media + frontend leads | Low-latency handoff completed before take; no overlapping audio players | Open: launch blocker |
| G17 | Metrics, usage reconciliation and billing units | Costs cannot be attributed or controlled | Operations + finance | Provider reconciliation, deduplication and per-Meeting cost reporting | Open: launch blocker |
| G18 | Premium entitlement mapping | Existing paid accounts could receive unexpected creation rights | Product | D02 already agrees Premium creation rights. D18 fixes one Community per Premium account; wire that entitlement into the catalogue. D28 is a development/testing Participant limit, not a commercial plan allowance; do not reopen eligibility or adopted names. | Open: entitlement decision only |
| G19 | Programme/video inclusion and off-air feedback | Camera-on member cannot see themselves or receives stale Live status | Media + frontend leads | Prove D25 camera visibility and D16 coupled visual/audio removal, accurate off-air status, full audience return and fresh Send Live before re-entry | Open: launch blocker |
| G20 | Retention of old bindings and secrets | Next Meeting may inherit old access or routes | Security + operations | Generation turnover, token rotation, idle-source and cleanup tests | Open: launch blocker |

## Member onboarding and capacity validation

D29 requires a dedicated member sign-in/up experience that preserves Community/Meeting destination and avoids studio workspace setup. Verify existing and new accounts, applicable verification and recovery, membership isolation and workspace privilege separation. Global account reuse is proposed; it is not verified by the current studio tests.

Capacity validation must cover both configured Participants per Meeting and simultaneous Meetings across Communities. Five Participants is a development/testing setting (D28), not evidence of production capacity. Record total connections, active contributors, compositor workload, bandwidth, regional latency and costs before choosing production limits.

## Management and studio continuity

D26 is agreed; exact visual design is pending. During implementation, verify that management navigation, studio handoff and reconnect preserve the correct workspace, Community, Meeting and feed binding. Detect stale readiness, mismatched on-air indicators and disconnected local capture. Page navigation must not itself take a member Live or end a Meeting. Validate this in Phase C alongside media routing; a management screenshot alone cannot prove continuity.

## Monitoring plan

Use Meeting ID, Community ID, Programme generation, command ID, compositor instance and correlation ID across application and provider logs. Avoid logging raw tokens, ingest URLs, private conversation content or unnecessary personal data.

| Signal | Measurement | Proposed response |
| --- | --- | --- |
| Join success | Completed joins / attempted joins, segmented by browser/network and denial reason | Investigate platform failures separately from valid access/capacity rejection. |
| Programme startup | Join interaction to first rendered frame and audible playback readiness | Alert on sustained regression; separate media startup from browser permission failure. |
| Contribution readiness | Invitation to device-ready; permission failure, track absence and relay dependency | Surface actionable device guidance and moderator health state. |
| Production commit | Take request to acknowledged inclusion; p50/p95/p99 and timeout rate | Keep member waiting until confirmed; reconcile or remove provisional routes on timeout. |
| Revocation | Off-air request to mixer/transport acknowledgement | Treat route survival after revocation as a safety incident; block further admission. |
| Audio integrity | Selected route graph, mute changes, duplicate outputs and self-exclusion checks | Stop affected contribution if a route violates policy. Use synthetic audio tests to detect leakage. |
| Playback quality | Packet loss, jitter, round-trip time, bitrate, freezes and reconnects | Downgrade quality, offer audio-only audience listening and flag poor contributor readiness; never hide Community Feed while leaving its microphone on air (D16). |
| Programme health | Output heartbeat, frame/audio progress, compositor queue/CPU/memory and restart count | Move to holding/unavailable state, notify producer and trigger controlled recovery. |
| Attendance | Current connections, unique authenticated members and peak concurrency | Paginate staff views; distinguish multiple devices from unique people. |
| Usage and cost | Viewer-minutes, stage participant-minutes, relay transfer, composition time, recordings/storage | Warn owners before limits; reconcile with provider usage before charging. |
| Control integrity | Stale/duplicate command count, webhook verification failures and lease conflicts | Reject stale events; investigate provider lag or replay attempts. |
| Queue/presence health | Pending command age, outbox backlog, worker heartbeat, Redis latency/eviction | Stop unsafe new transitions; retain last confirmed state and reconcile. |

Telemetry does not itself prove private audio is safe. Combine permission/route assertions, synthetic isolation tests, labelled operational states and incident drills. Do not record backstage conversation just to monitor for leaks.

## Provisional engineering targets

These targets require product acceptance and measurements on named devices, regions and networks before being published:

- Treat any reproducible backstage/Preview/private-cue leakage as a stop-release defect, regardless of average latency.
- Initial take acknowledgement target: p95 within 2 seconds once devices and media paths are ready. After 5 seconds without confirmation, keep waiting state and investigate/reconcile; do not claim success.
- Initial off-air routing acknowledgement target: p95 within 1 second. Any unconfirmed removal should immediately trigger a safety indicator and fallback action; this is not a promise of zero buffered sound on every viewer.
- Initial interactive one-way audio target: p95 below 500 ms in the defined pilot network matrix. Programme picture delay is measured separately; do not substitute provider marketing latency.
- At 70% and 90% of an accepted usage/capacity allowance, notify the owner/operations. A 100% limit needs an agreed admission/grace policy before activation.
- Compare quality/error rates to a recorded baseline. Set sustained alert windows after the proof rather than paging on every transient packet loss event.

## Efficiency and unit economics

Deliver the Programme to ordinary viewers, not every participant track. Restrict camera upload to invited contributors; introduce adaptive quality and audio-only attendance. Keep presence updates batched and authorised, avoid database work on every frame/heartbeat, and run one shared Programme pipeline per Meeting with bounded renditions.

Illustrative arithmetic, not a provider quotation: 1,000 viewers for 90 minutes equals 90,000 viewer-minutes. At an average 2 Mbps, delivery is approximately 1.35 TB in decimal units before overhead. Recording and individual return/interactive paths add separate costs.

Track provider delivery, interactive participants, TURN relay, composition/transcoding, recordings, storage, retrieval and support costs. A room subscription fee or domain-level Cloudflare setup does not cover all of these. Avoid unlimited hosting promises until pilot measurements establish margins.

Treat bandwidth/CPU savings as constrained by isolation and quality. Do not combine private buses to save money, lower admission checks, or cache private media credentials at a public edge.

## Incident response expectations

1. **Unapproved audio or cue leakage:** take the contribution/return off air, preserve other Programme sources, revoke affected routes and mark states off air. Record event metadata; notify the responsible operator. Re-entry requires a fresh ready/take sequence.
2. **Compositor outage:** show Programme unavailable/holding; do not keep false Live indicators. Recover with a new generation and confirmed bindings.
3. **Control-plane outage:** freeze new takes, permit an independently authenticated route stop by an authorised producer using existing workspace operator access; no separate moderator permission tier in v1, and reconcile before resuming. The exact emergency mechanism is a Phase A requirement.
4. **Capacity/cost spike:** stop new admissions according to policy, offer lower quality where appropriate, preserve current speakers within the accepted grace window, and investigate duplicates/abandoned Meetings.
5. **Suspected credential exposure:** revoke affected credentials and active connections, rotate the binding's underlying secrets, retain the stable studio source identity and audit access.

Runbooks need named owners, escalation channels and exercises before general release. Creating this register does not establish on-call coverage.
