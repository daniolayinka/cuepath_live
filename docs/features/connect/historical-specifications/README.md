> **PAUSED / HISTORICAL - 16 December 2026.** Superseded as current product direction. Connect is preserved for later reconsideration; this is not an active implementation or release plan. See ../ARCHIVE-STATUS.md.

# CuePath Connect: feature specification and implementation handover

Prepared: 11 December 2026. Terminology updated and adopted: 12 December 2026. Status updated 13 December 2026: local application implementation and LiveKit integration added on `connect-v1`; real LiveKit media acceptance and production readiness remain unverified.

CuePath Connect is the adopted feature name for browser-based, produced meetings with audience participation. Its core terms are **Community**, **Meeting** and **Community Feed**. It supports professional associations, conferences, training, town halls, worship gatherings and other recurring or one-off events. Product naming is settled; this is not a trademark or domain-clearance claim.

## Local implementation and configuration

Implementation was explicitly authorised by the user on 13 December 2026. Local routes now include:

| Surface | Route |
| --- | --- |
| Member sign-in / registration | `/connect/login`, `/connect/register` |
| My Communities | `/connect` |
| Community membership and Meetings | `/connect/communities/{slug}` |
| Meeting participation | `/connect/meetings/{meeting}` |
| Workspace Community management | `/studio/connect` |
| Studio source preparation | Community opens management; Community Feed above Preview opens source preparation. The existing Send Live button commits a prepared contribution. |

The same User identity serves Studio and Connect. Member registration verifies email without creating a StudioState or requiring workspace setup. Studio onboarding remains available when that person explicitly enters Studio. Community membership never sets `account_owner_id`.

The additive Connect migration has been applied to the local development database. No database reset was run. Existing unrelated working-tree changes remain present. These changes have not been committed or deployed.

### Premium entitlement and development capacity

The plan catalogue now supports the explicit `connect` entitlement. Administrators can add it to a Premium plan through the existing plan administration; the fallback Paid plan does not receive it automatically. `CONNECT_PREMIUM_PLAN_SLUGS` defaults to `premium`; matching plans must exist in the catalogue. One Community per account workspace is enforced in both application logic and a unique database constraint.

`CONNECT_PARTICIPANT_LIMIT` defaults to five only outside production. Production has no implicit capacity and must configure a tested value. This is not a commercial five-Participant allowance. Each Community permits one active Meeting, bound to the starting operator’s separate studio output.

### LiveKit media worker

The browser uses `livekit-client`; the dedicated [media worker](../../connect-media.mjs) uses `livekit-server-sdk`, the production `playwright-core` runtime and installed Chromium/Chrome. It maintains separate backstage, stable aggregate feed, Programme and self-free return rooms. The worker renders only dedicated signed application surfaces, never an organiser’s desktop or control UI. Full Programme and self-free return surfaces retain existing graphics/media composition; the return excludes the contributor’s microphone. Recording is not started.

Set these privately in the local environment before starting the worker:

| Setting | Purpose |
| --- | --- |
| `LIVEKIT_URL`, `LIVEKIT_API_KEY`, `LIVEKIT_API_SECRET` | The user’s LiveKit project credentials; never sent to browser clients. |
| `CONNECT_MEDIA_URL` | Laravel-to-worker address, for example `http://127.0.0.1:9009`. |
| `CONNECT_MEDIA_SECRET` | Random secret of at least 32 characters shared by Laravel and the worker for signed requests/events. |
| `CONNECT_APP_URL` | The application origin the worker can reach, such as `https://app.cuepath.test`. |
| `CONNECT_COMPOSITOR_MEETING_LIMIT` | Explicit worker resource cap; development default is two Meetings per worker. This is not platform capacity evidence. |
| `CONNECT_CHROMIUM_CHANNEL` | Installed browser channel; defaults to `chrome`. |

Start the worker with `npm run connect:media`. Run the normal Laravel scheduler for `connect:reconcile`. The worker defaults to listening on loopback, signs all control requests and callbacks, issues capability/Meeting-scoped tokens, checks source tracks and expires its browser publication lease if coordination stops. Cloud token revocation support and all browser/provider behaviour still require live-service verification.

Approval never publishes to Programme. Readiness is checked against provider tracks. A take records pending intent, then requires a signed matching generation/revision acknowledgement before the member is on air or receives the private cue. Source removal is an explicit off-air commit. Opaque full-screen text that would hide the Community Feed is rejected until a visible layout is selected or the feed is taken off air. New takes enforce the creation entitlement again.

### Verification boundary

Application feature tests and isolated organiser/member browser checks cover access, membership, capacity, requests, approval, waiting, withdrawal, leaving, composition commit and stale commands. A dedicated headless Chromium check captured audio/video from its own browser tab. Neither check proves actual LiveKit delivery, audio isolation, reconnection quality or global load capacity. Those gates remain open until the user supplies LiveKit credentials and the real-media proof runs.

## Agreed operating model

1. A Premium account can create a **Community**, a persistent membership group. It uses the existing account workspace: the account admin can invite team members, and a team member can manage the account Community. Configurable roles and permissions are deferred; the allowance is one Community per Premium account. Five Participants per Meeting is a configurable development/testing limit only; production capacity is undecided.
2. Anyone with an account can join a Community immediately and attend its **Meetings**, subject to the configured Meeting capacity (five only during development/testing). Each Community has one active Meeting. Membership gives no studio control or automatic publishing rights.
3. Members watch the bound operator’s finished studio **Programme**, using CuePath’s existing Preview/Send Live workflow and content catalogue. Workspace team members retain separate outputs.
4. **One community contributor is on air at a time in v1**, through one stable Community Feed source. Changing from A to B replaces A; it does not add a second speaker or change the source/link.
5. Approval permits preparation. A member receives “Please wait. You are not live yet.”
6. A studio-controlled take puts the contribution into the Programme. Only a confirmed take triggers the private “You are live now” cue.
7. An active contributor sees the Programme, including their camera when selected, but does not hear their own microphone in the audio return. On removal from speaking, they resume normal audience listening.
8. Removing Community Feed from the visible Programme also takes its audio off air. The member receives off-air status; restoring the layout alone does not make them Live again.

Clicking **Community** opens a dedicated management layout for members, Meetings, participation requests and Community Feed management. It uses the existing workspace/team access model; Programme composition and final Send Live remain in the studio. Configurable role/permission settings are deferred.

Individual member tracks exist internally for routing and moderation. They are not separate media-library sources that the studio manager must switch between.

Use **Team member** for an invited studio workspace user, **Community member** for Community membership, **Participant** for a Community member attending a Meeting, **Contributor** for a participant approved to prepare microphone/camera, and **On-air contributor** once the studio sends their feed Live. These are membership and participation states, not new permission roles. The Community directory is labelled **Members**; the active Meeting list is labelled **Participants**.

## Read this pack in order

| Document | Purpose |
| --- | --- |
| [Agreements and decisions](00-agreements-and-decisions.md) | Authoritative closed requirements, provenance, open choices and resolution of the nine reported conflicts. |
| [Product and naming](01-product-and-experience.md) | Vocabulary, use cases, roles, scope and user journeys. |
| [Technical architecture](02-technical-architecture.md) | Stable source binding, two-way media flow, audio isolation, permissions and failure handling. |
| [Implementation plan](03-implementation-plan.md) | Existing code integration, proposed records/APIs, delivery phases and release controls. |
| [Gaps and monitoring](04-gaps-and-monitoring.md) | Open engineering gaps, metrics, provisional alerts, cost controls and incident responses. |
| [Acceptance and release gates](05-acceptance-and-decisions.md) | Requirement-linked tests, conditional scenarios and implementation evidence. |
| [Sources and baseline](06-sources-and-baseline.md) | Inspected repository paths, external references and limits of the review. |

The [authoritative agreement record](00-agreements-and-decisions.md) controls all decision status. This README is a summary. The document status “planning” does not make agreed outcomes provisional.

## How to interpret this specification

- **Agreed:** CuePath Connect and the terms Community, Meeting and Community Feed, alongside the clarified operating model and single stable feed.
- **Recommended:** an implementation or product choice proposed in this pack; it still needs acceptance.
- **Open:** a decision or technical gap that must be resolved and evidenced.
- Proposed routes, records and feature flags are design contracts. They do not exist merely because they appear here.
- References to Premium mean the requested entitlement. Mapping it to CuePath's current plan catalogue remains open; do not silently grant it to every existing paid account.

## Separate member access

Community members use a dedicated Connect sign-in/up journey, without studio workspace creation or producer billing. Preserve the Community/Meeting destination through authentication and return members to that destination. The agreed shared account identity is implemented with separate memberships; the existing studio onboarding remains specific to studio use. See D29 in the authoritative record.

## Delivery boundary

Keep the experience browser-based for organisers and members. Media transport, composition and audio routing run on dedicated services behind the browser. OBS remains an optional input/output integration, not a required client application.

The first milestone is an access-controlled media proof: one studio, one stable Community Feed source, private waiting, confirmed on-air cues and a self-free audio return. D04 fixes v1 at one community contributor on air at a time; test A-to-B replacement without overlap. D16 requires visual removal of Community Feed to remove its audio too. Phase A includes scoped credentials, private-track access denial and revocation. Membership screens alone do not prove this media loop works.

The user separately authorised implementation on 13 December 2026. The original planning pack did not itself authorise provider purchases, account provisioning or deployment, and none has been performed. Never use `migrate:fresh`.

## Ownership and maintenance

Product, application, media, operations and security responsibilities are described by role. Individual owners are unassigned. Record decisions in [the decision register](00-agreements-and-decisions.md#decision-register), attach measured evidence to release gates, and revisit provider documentation before implementation.

The repository currently ignores `docs` through its existing Git ignore policy. These documents are local unless explicitly staged. Do not change the repository's ignore policy as part of this handover.
