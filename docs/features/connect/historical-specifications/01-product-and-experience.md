> **PAUSED / HISTORICAL - 16 December 2026.** Superseded as current product direction. Connect is preserved for later reconsideration; this is not an active implementation or release plan. See ../ARCHIVE-STATUS.md.

# Product direction and experience

Prepared 11 December 2026; terminology adopted 12 December 2026. Product naming is agreed. Implementation and scope recommendations remain proposals. Read the [authoritative agreements](00-agreements-and-decisions.md) first.

## Naming

**Adopted feature name: CuePath Connect.** It connects the studio and its audience through Communities, Meetings and a Community Feed. These names apply across event types and are the canonical terms for navigation, copy and the implementation specification.

| Term | Meaning |
| --- | --- |
| CuePath Connect | The umbrella feature enabling Communities, Meetings and the Community Feed. |
| Community | A persistent membership group with branding, access rules and administrators. |
| Meeting | A scheduled or immediate event belonging to a Community. Use `ConnectMeeting` internally to avoid confusion with authentication or transcription sessions. |
| Programme | The finished studio output that participants watch and hear. |
| Community Feed | The one stable studio source containing selected audience contributions only. |
| Team member | An invited user who works in the account’s studio workspace. |
| Community member | A user who belongs to a Community. |
| Participant | A Community member currently attending a Meeting. |
| Contributor | A participant approved to prepare their microphone or camera. |
| On-air contributor | The contributor whose feed the studio has sent Live. |
| Backstage | A private preparation area, separate from the Programme and Community Feed. |
| Take Live | A studio-controlled action admitting prepared content to the Programme. |

Use **Community**, **Meeting** and **Community Feed** consistently in shared interfaces. Avoid church-specific labels such as “congregation”, “parish” and “sermon room” for the core product. Commercial trademark/domain clearance has not been assessed; it does not reopen the user's adopted product terminology.

These terms describe membership and participation states, not new permission roles. In the interface, use **Members** for the Community directory and **Participants** for the active Meeting list. A contributor waiting privately is not an on-air contributor. During development/testing, a full Meeting may show **Participants · 5/5**. The denominator must come from configured capacity; five is not a production allowance or a limit on Community membership.

## Use cases

| Setting | Produced content | Audience participation |
| --- | --- | --- |
| Business conference | Presentations, host camera, speaker titles, sponsor material | Moderated questions and individual remote contributions; simultaneous community panels are future scope. |
| Skills workshop | Demonstrations, documents, exercises, timed instructions | Learner questions and selected demonstrations. |
| Association or town hall | Agenda, reports, motions, notices | Moderated member contributions. Formal voting is outside the initial scope. |
| Awards or cultural event | Nominations, video packages, titles, stage camera | Remote acceptance speeches and invited reactions. |
| Worship gathering | Songs, Scripture, excerpts, cameras and announcements | Moderated testimonies, readings and discussion. |

The shared value is continuity: the audience stays with the produced Programme while participation becomes part of that Programme.

## Existing workspace ownership and team management

D02 fixes creator eligibility: a Premium account can create a Community. D17 is now agreed: the Community belongs to the account's existing workspace context. The account administrator invites team members through CuePath's existing workspace feature, and an invited team member can be responsible for managing that account's Community. Managing the Community does not transfer account ownership, subscription responsibility or billing rights.

V1 reuses existing workspace access and invitation behaviour. It does not introduce a separate Community-owner hierarchy, a producer-role assignment system, a new delegation screen or configurable roles and permissions. Responsibility for managing a Community is an operational team arrangement, not a new permission tier. Existing workspace access must be inspected during implementation; do not invent restrictions or grants that the current system does not provide.

Community audience membership remains separate from workspace team membership. Joining a Community does not invite a viewer into the account's workspace or grant studio, account or billing access. D18 fixes one Community per Premium account. D28 sets five Participants per Meeting only during development/testing; production capacity remains undecided. D19 allows immediate joining by anyone with an account; joining grants no production controls or unapproved contribution routing.

## Roles and permissions: deferred

D09 is closed as a scope decision: configurable Community roles and permissions are deferred to future implementation. The earlier candidate owner/admin/producer/moderator permission matrix is withdrawn from v1 requirements. “Manager”, “producer” and “moderator” describe operating duties in this pack, not new assignable application roles with distinct powers.

V1 must still enforce existing workspace access, Community/Meeting audience access, device consent, private preparation, producer-controlled Send Live and revocation. These are required access and media-routing boundaries, not a configurable permissions feature. Scoped media credentials must distinguish a trusted workspace operator, an audience member and an approved private contributor without requiring a role-settings UI.

A future permissions design can distinguish queue handling, mute, off-air, Meeting removal, membership suspension and billing actions. No particular future matrix or extra moderator power is approved by this deferral. Existing account and billing access rules continue to apply.

## Dedicated Community management layout

D26 is agreed: selecting **Community** opens a dedicated management layout suited to the work, within the current account workspace. Reusing workspace access does not mean reusing the studio presentation layout. This is an organiser/team management surface, distinct from the audience Meeting view.

The management layout covers Community members, Meetings, attendance, raised hands and participation requests, private readiness and Community Feed status. The studio remains the place to compose the finished Programme and perform the final Send Live. Approving or preparing a member in management never bypasses the waiting state or automatically publishes them.

Recommended organisation, pending visual design:

| Area | Purpose |
| --- | --- |
| Community overview | Identify the current account/workspace and Community; show Meeting and feed status. |
| Members | Manage the Community audience using the accepted admission behaviour; keep workspace invitations in the existing account team feature. |
| Meetings | Prepare and manage Meetings in this Community, without implying recurring-series automation is included. |
| Participants | List Community members currently attending the active Meeting, with requests, preparation/readiness and the current on-air contributor. |
| Community Feed | See stable source identity, binding and health; open the related studio for Programme production. |

These areas describe tasks, not a commitment to a particular tab/sidebar design. No roles/permissions page or new delegation interface is included in v1. Navigation must retain Community/Meeting identity and use authoritative shared state: changing pages must not end an active Meeting, republish a microphone, reset a prepared contribution or change the studio output. If the browser also hosts media capture, preserve that connection or explicitly handle its interruption rather than assuming route navigation is safe.

A small studio source/readiness drawer can support production without replacing this management layout. Neither management controls nor private preparation may appear in the audience Programme, projector or OBS output.

## Separate member sign-in/up

D29 separates the member experience from studio/workspace onboarding. A Community or Meeting link leads to member sign-in/up when necessary and returns to its intended destination afterward. Returning members access their Communities and Meetings. Studio registration and workspace setup remain the studio journey.

Agreed implementation: reuse account identity with separate Community memberships and workspace/team relationships. A person can participate in several Communities and also use a studio account without Community joining granting workspace access. Preserve the joining destination through verification and recovery; avoid routing a member into the current workspace-name onboarding form. Exact routes and screens remain to be designed.

## Member journey

1. Open the dedicated Connect sign-in/up journey, preserving the intended Community/Meeting. Satisfy applicable account verification and Meeting access requirements without creating a studio workspace or buying a producer subscription.
2. Join the Community immediately with an account, then enter its Meeting subject to configured capacity (five Participants only during development/testing). Membership does not enable microphone/camera publishing or Meeting controls.
3. Select “Join and enable sound” where browser playback requires interaction. Camera and microphone are not requested for ordinary viewing.
4. Watch the Programme and raise a hand, choosing microphone only or microphone plus camera.
5. After approval, explicitly consent to device access and check devices privately. Show who can hear backstage audio.
6. Receive **“Please wait. You are not live yet.”** A ready state is not an on-air state.
7. After confirmed inclusion, hear a private cue and see **“You are live now.”** Use an accessible visual equivalent if the cue cannot play.
8. While speaking, see the Programme and hear its self-free audio return. Provide a separately labelled muted local camera preview if useful.
9. On removal or withdrawal, stop contribution routing, show **“You are no longer live”**, and resume the full audience audio without playing both returns together.

Device consent remains under the participant's control. Approval must not force their microphone or camera on. Losing device permission changes readiness and must be visible to the moderator.

## Single-source studio journey

D06 is agreed: the manager adds one Community Feed source per Community, and changing speakers does not change its identity/link. A source drawer exposes production readiness and selection without creating a new media-library source for each person; it complements the dedicated Community management layout.

D21 inherits the existing [Studio and Preview workflow](../features/FEATURE-CATALOGUE.md#studio-and-preview): preparation stays in Preview, Send Live publishes the prepared composition, and explicit Live controls affect current output. Connect extends that workflow; it does not require a separate Replace button. The following describes routing semantics, not a new approval flow:

1. Selecting a member opens their private preview and never changes the Programme.
2. The producer edits a **single prepared contributor**, separate from the current on-air contributor. Multiple approved members can wait privately.
3. Preparing B in place of A stages removal of A and inclusion of B in one commit. A stays on air and B waits until the commit succeeds.
4. **Add B alongside A is excluded from v1.** The community contribution slot contains at most one person. This does not exclude the studio host or other studio Programme sources.
5. One **Send Live** action commits the prepared contributor and layout/audio routing. If Community Feed is off air, the action also includes the feed in Programme. If it is already Live, the action updates its composition without changing the source/link. There is no second, undefined “Take contributor Live” mechanism.
6. After confirmed commit, removed contributors receive off-air status and the included contributor receives accurate audio/video status and the private cue. Failure leaves the last confirmed set in place; no false success cue.
7. **Take off air** is an immediate explicit removal operation. **Stop speaking** ends the member's own contribution. Approval/device readiness alone never performs a replacement or publication.

The implementation can use the internal term “take” for a production commit, but user-facing action behaviour is the contract above. Do not implement automatic active-speaker selection until explicitly agreed.

## Visible layout and audio state

D16 is agreed: removing Community Feed from the visible Programme also removes its audio in the same commit. The contributor becomes off air, sees “You are no longer live” and resumes normal audience listening. Restoring a layout alone must not republish their mic; a fresh Send Live is required. Hiding a studio preview tile is not a Programme change.

The proposed member status contract is unambiguous under these agreed rules:

| Effective Programme routing | Member indicator | Listening return |
| --- | --- | --- |
| Approved/ready, not included | Waiting — not live | Private preparation/normal Programme monitoring, never own mic |
| Mic included, camera included | Live — audio and video | Self-free Programme audio |
| Mic included, camera excluded | Live — audio only, for an explicitly approved microphone-only contributor represented in the visible feed | Self-free Programme audio; never claim camera is visible |
| Neither included after an off-air action | You are no longer live | Normal audience audio after removing duplicate/delayed paths |

Temporarily muting one's own mic while remaining a selected camera contributor is different from being returned to audience. The Connect interface must distinguish those actions using the existing Preview/Live model. On-air state derives from actual routes, not whether a tile is visible in the studio UI.

## Initial scope

D04 is agreed: **one community contributor on air at a time in v1**. B replaces A through a confirmed production commit; B is not added alongside A. Multiple approved members may prepare privately. A studio host may still converse with that one contributor; simultaneous conversation between community contributors is future scope.

D15 fixes one active Meeting per Community. D18 fixes one Community per Premium account; D28 sets five Participants only for development/testing, with production capacity undecided. Community membership totals are separate from concurrent attendance. Bind the intended operator’s output, since workspace members have separate outputs. One Programme binding per Meeting remains the proposed technical contract. Workspace ownership/team management is settled under D17; configurable permissions are deferred under D09. D19 fixes immediate authenticated membership; recording defaults retain their individual status in the authoritative register.

Recommended pilot scope, not a new agreement: include account access, membership, Meeting access, presence, raised hands, device readiness, one stable return source, take/off-air controls, audio isolation and operational visibility. Exclude breakout rooms, payments to speakers, formal voting, unrestricted screen sharing, open direct messaging and automatic recording from the initial pilot.

## Existing Programme content baseline

Use [the feature catalogue](../features/FEATURE-CATALOGUE.md) as the existing-product reference: songs, Scripture, excerpts, lower thirds, ticker, images, slideshows, supported video/links, documents and reviewed transcription can form the studio composition using existing layering and playback controls. Members watch the resulting bound Live output, not a separate selection of those libraries. The media proof must establish delivery compatibility and accurately document source-specific limitations, including third-party embeds; it must not silently reduce product scope. Host-camera input is not established as an existing feature by this catalogue.

## Growth and product measures

Track organiser activation, first successful Meeting, repeat Meetings per Community, returning participants, watch failures, participation requests, invitation-to-ready time, ready-to-live completion and cost per viewer-minute. Keep membership totals, connected users, peak attendance and viewing duration separate.

Recurrence automation is unresolved under D22. The consistent recommendation is Phase E after operational readiness; it is not a v1 commitment. Manually scheduling another Meeting in the same Community does not imply recurring-series automation. Other proposed growth work includes invitations, reminders, discovery and consented replay. Validate with both a worship organiser and a non-religious organiser before general release. Recording, transcripts and accessibility enhancements require their own consent, retention and cost decisions.
