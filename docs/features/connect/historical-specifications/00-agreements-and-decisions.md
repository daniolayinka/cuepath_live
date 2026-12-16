> **PAUSED / HISTORICAL - 16 December 2026.** Superseded as current product direction. Connect is preserved for later reconsideration; this is not an active implementation or release plan. See ../ARCHIVE-STATUS.md.

# Connect: authoritative agreements and decisions

Reconciled 12 December 2026 after the user's nine-point consistency review. This is the sole authority for requirement and product-decision status in this pack. Architecture proposals, engineering gaps and test results do not change that status. Local implementation began after explicit user authorisation on 13 December 2026; this record is not a production-readiness or real-media acceptance claim.

## Status rules

- **Agreed / closed:** explicitly established in the conversation. Missing code or technical evidence does not reopen the product requirement.
- **Open product decision:** not settled by the user. Recommendations are labelled and must not silently become v1 requirements.
- **Engineering gap:** an agreed outcome still needs a design, implementation or validation. Track this in the gap register, not as an open product requirement.
- **Acceptance not run:** the expected behaviour is documented, but implementation evidence is absent. This does not mean the underlying outcome is unagreed.

If another document contradicts this record, correct that document. Do not use that contradiction to override the recorded agreement. Change an agreed requirement only after an explicit user decision.

## Agreed requirements and their provenance

| Requirement | Agreed outcome | Conversation evidence | Decision |
| --- | --- | --- | --- |
| R01 | The feature is CuePath Connect, using Community, Meeting and Community Feed. | User adopted the three core terms, then “Okay connect”. | D01 |
| R02 | A Premium account can create a Community. One Community per Premium account is agreed; five Participants per Meeting is only a development/testing cap (D28). Exact catalogue wiring remains engineering work. | Original brief: “A premium account can create a community.” | D02 |
| R03 | People create accounts to join Communities and participate in Meetings. Any authenticated account can join immediately; membership does not grant production or disruption powers. Anonymous access is not agreed. | Original brief describes account creation, joining and participation. | D03 |
| R04 | Community members watch the studio's finished output. | User clarification: “The studio output is what the community watches.” | D23 |
| R05 | One stable Community-level Community Feed enters the studio; its logical link/source does not change with the speaker. Individual tracks remain internal. | User clarification: “The community audience only have one output which feeds back into the studio” and “the link does not change”. | D06 |
| R06 | Microphone approval leads to a waiting state; the studio controls when the contribution becomes audible to the audience. | User clarification: approved members hear “wait to go live”; the studio manager sends the feed Live. | D07 |
| R07 | A member receives “You are live now” when the studio puts their contribution Live. Cue delivery must reflect actual Programme inclusion. | User explicitly describes the cue following the studio manager's action. Confirmed inclusion is the technical interpretation required to avoid a false cue. | D24 |
| R08 | A camera-on contributor sees themselves in the Programme, and others can hear them when Live. Removing Community Feed from the visible Programme also takes its audio off air (D16). | User clarification: the speaker with camera on “will also see himself on the screen and others can hear him”. | D25 |
| R09 | Active contributors do not hear their own microphone in the audio return; after being muted back to audience, normal audience listening resumes. | User clarification: they “do not hear them self until they are muted back”. | D08 |
| R10 | Core terminology and use cases extend beyond church communities. | User requested naming and documentation covering broader application direction and use cases. | D01 |
| R12 | V1 allows one community contributor on air at a time; several may wait privately. | User reply, 12 December: “One speaker at a time”. | D04 |
| R13 | Removing Community Feed from the visible Programme also removes its audio. | User reply, 12 December: “Always take its audio off air too”. | D16 |
| R14 | Reuse the existing account workspace and invited team members for Community management; configurable roles and permissions come later. | User clarification: the account admin invites team members; a team member can manage the account Community; role and permission settings are for future implementation. | D09 / D17 |
| R15 | Clicking Community opens a dedicated management layout within the existing account workspace, covering members, Meetings, participation requests and Community Feed management. It introduces no new permission settings. | User clarified that Community has a different layout for management, and confirmed the described distinction. | D26 |
| R11 | The feature development branch is `connect-v1`. Branch selection does not authorise implementation. | User explicitly requested `connect-v1`; the branch was created and selected. | D14 |

## Decision register

Keep these IDs stable. References elsewhere link here rather than duplicating a second register.

| ID | Subject | Decision / recommendation | Status |
| --- | --- | --- | --- |
| D01 | Name and vocabulary | CuePath Connect; Community; Meeting; Community Feed. | Agreed / closed |
| D02 | Creator eligibility | Premium accounts can create Communities. | Agreed / closed; catalogue mapping is D18 |
| D03 | Member account journey | Users can create accounts, join Communities and attend Meetings. | Agreed / closed; admission modes are D19 |
| D04 | V1 contribution mode | One community contributor on air at a time in v1. Other approved members wait privately; simultaneous community conversation is future scope. | Agreed / closed on 12 December 2026 |
| D05 | Provider and hosting | Evaluate managed media transport and controlled composition. | Open engineering selection; G01–G07 |
| D06 | Stable Community Feed | One Community-level logical source/link, unchanged when speakers change. | Agreed / closed; transport implementation is G02 |
| D07 | Approval and final take | Approved members wait; the studio controls entry into the Programme, including when the Community Feed is already Live. | Agreed outcome / closed; reuse existing controls under D21 |
| D08 | Self-free audio return | Exclude the contributor's own mic while contributing; restore normal audience listening when muted back. | Agreed / closed; engineering proof is G03 |
| D09 | Moderator powers | Reuse existing workspace access for v1. Configurable Community roles and permission settings, including separate moderator powers, are deferred; no new role matrix is required for v1. | Agreed / closed scope decision; permissions feature deferred |
| D10 | Expiry, overage, producer loss | Define grace, admission and takeover policies. | Open product/operations decision |
| D11 | Recording and replay | Recommendation: disabled initially; separate consent, access and retention gate before enabling. | Recommendation, not agreed scope |
| D12 | Existing studio Programme | Members watch the finished output of the bound studio using its existing content and composition workflow; use the feature catalogue as the baseline, rather than asking for a new subset of content types. Do not assume host-camera capture is already available. | Existing-product baseline clarified by user; delivery compatibility remains engineering work (G01/G06) |
| D13 | Timing and support targets | Provisional targets become commitments only after measurement and acceptance. | Open operations decision |
| D14 | Feature branch | `connect-v1`. | Agreed / closed; named leads are D20 |
| D15 | Active Meetings per Community | One active Meeting per Community. | Agreed / closed, 12 December 2026 |
| D16 | Feed hidden from visible layout | Removing Community Feed from the visible Programme also takes its audio off air. Contributor becomes off air and resumes normal audience listening; a fresh Send Live is required to return. | Agreed / closed on 12 December 2026 |
| D17 | Ownership and billing relationship | Community belongs to the account workspace context. The account admin invites team members through existing workspace functionality; a team member can manage the account Community without transferring ownership or billing responsibility. No new role/delegation settings in v1. | Agreed / closed; reuse existing workspace model |
| D18 | Premium Community allowance | One Community per Premium account. Five Participants is a development/testing cap under D28, not a Premium attendance allowance. Wire the entitlement into the existing catalogue; do not silently equate every paid account with Premium. | One-Community allowance agreed / closed; clarified 13 December 2026. Production Participant allowances remain undecided |
| D19 | Immediate membership | Anyone with an account can join a Community immediately. Membership grants audience access, not studio controls, automatic microphone/camera publication or the ability to disrupt a Meeting. Contribution approval and final studio take still apply. | Agreed / closed, 12 December 2026; anonymous access is not agreed |
| D20 | Delivery ownership | Appoint application, media, operations and product leads. | Open assignment |
| D21 | Existing Preview/Live workflow | Reuse CuePath’s existing Preview → Send Live composition workflow and explicit Live controls. Community Feed is one stable studio source. Preparing a different contributor must not publish them; one-speaker replacement follows D04/D07. Do not introduce a separate mandatory Replace button or a second take workflow. | Existing-product baseline; Connect adapter and exact visual design remain engineering/design work |
| D22 | Recurring Meetings | V1 inclusion is not agreed. Recommendation: defer recurrence automation to Phase E; manually creating later Meetings in the same Community is a different capability. | Open v1 scope; no conflicting early-growth commitment |
| D23 | Audience Programme | Members watch the finished studio output, not raw Community Feed. | Agreed / closed |
| D24 | On-air cue | Private “You are live now” cue follows actual studio Programme inclusion. | Agreed / closed; acknowledgement design is G05 |
| D25 | Camera-on on-air experience | The contributor sees their included camera in Programme while others hear them. | Agreed / closed; visual removal follows closed D16 |
| D26 | Community management layout | Clicking Community opens its dedicated management layout within the existing workspace/team access model. Members, Meetings, requests and feed management have an appropriate management view; studio Programme production remains in the studio. | Agreed / closed; exact visual design remains to be designed |
| D27 | Membership and participation terminology | Team member: invited workspace user. Community member: user belonging to a Community. Participant: Community member currently attending a Meeting. Contributor: participant approved to prepare microphone/camera. On-air contributor: contributor whose feed the studio has sent Live. Use Members for the Community directory and Participants for the active Meeting list. These are states, not new permission roles. | Agreed / closed, 12 December 2026 |
| D28 | Development/testing Participant cap | Five Participants per Meeting is only for development and testing. Make capacity configurable; do not hard-code five as a production or commercial allowance. Production limits require measured capacity, costs and plan decisions. | User clarification recorded 13 December 2026; development/testing scope closed, production capacity open |
| D29 | Separate member sign-in/up journey | Community members need a dedicated Connect sign-in/up and onboarding experience, separate from studio/workspace setup. Joining must return to the intended Community/Meeting without requiring workspace creation or a producer subscription. | Separate journey and shared underlying account identity agreed; local implementation added, real-service verification remains open |

The browser-based design and optional OBS integration remain the proposed architecture from the review, not evidence of completed implementation. Do not reopen the stable-feed or audio outcomes while evaluating how to deliver them.

## Reconciliation of the nine reported conflicts

| User point | Correction | Remaining dependency |
| --- | --- | --- |
| 1. Stable feed both agreed and proposed | D06 is closed; D15 separately covers active-Meeting concurrency. | G02 proves transport; D15 now closes concurrency at one active Meeting. |
| 2. One versus simultaneous contributors | D04 now explicitly closes v1 as one community speaker at a time. A07a is mandatory; A07b is future-only validation. | No simultaneous community conversation in v1. |
| 3. Send Live versus Take contributor Live | D21 reuses the existing Preview/Send Live workflow. B replaces A under D04; preparation does not publish. | No separate mandatory Replace control; Add alongside A is outside v1. |
| 4. Hidden video versus audible contribution | D16 closes the rule: removing the feed from visible Programme also removes its audio and returns the speaker off air. | Verify atomic route removal and correct member status. |
| 5. Owner versus workspace owner | D02 fixes eligibility; D17 reuses account workspace ownership and existing invited team access. Management responsibility does not transfer ownership or billing. | Verify existing workspace implementation when coding; no new ownership hierarchy. |
| 6. Moderator removal powers | D09 defers configurable roles and permissions. The candidate matrix is withdrawn from v1; operating duties are not assignable permission tiers. | Existing workspace and media-isolation checks remain mandatory. |
| 7. Recurring Meetings timing | All documents use D22 and the same proposed Phase E placement; no claim of v1 inclusion. | User may choose to bring recurrence into v1. |
| 8. Agreed versus open | This record lists all closed outcomes and maps them to tests; no blanket statement reopens them. | Engineering and product choices remain individually labelled. |
| 9. Phase A access boundary | Phase A requires isolated identities, scoped credentials, server-side deny rules and revocation before media testing. Phase B productises them. | Real-media isolation tests are part of Phase A, not postponed. |

## Membership and participation terminology

D27 adopts the user’s explicit terminology. Community membership persists beyond a Meeting; Participant describes current Meeting attendance, Contributor describes approval to prepare devices, and On-air contributor describes confirmed studio inclusion. Team member refers to the separate account studio workspace. Interface labels are **Members** for the Community directory and **Participants** for the active Meeting list. The five-Participant cap applies only to development/testing (D28); production capacity is undecided. These terms introduce no new permission roles.

## Latest clarification and existing-product baseline

On 12 December 2026 the user confirmed one active Meeting, immediate joining by anyone with an account, one Community per Premium account and support for five participants for now, subsequently clarified as development/testing only (D28). The user directed the review to [the feature catalogue](../features/FEATURE-CATALOGUE.md) for producer controls and Programme content. That reference documents staged Preview, Send Live, explicit Live controls, layered text/background/ticker composition, songs, Scripture, excerpts, lower thirds, media, documents and reviewed transcription. It also documents shared workspace libraries with separate member outputs. Connect must bind the intended operator’s studio output, not assume one workspace-wide Live state. Provider/compositor compatibility is a technical proof obligation, not a reason to ask the user to choose the existing content catalogue again.

## Member access journey

D29 requires a separate member-facing flow: Community/Meeting link → Connect sign-in/up when needed → immediate Community membership → Meeting entry subject to its configured capacity. Preserve the intended destination through authentication, applicable verification and password recovery. Studio users retain their existing workspace onboarding.

Agreed and locally implemented backend design: reuse a global account identity with independent workspace/team and Community membership relationships, allowing the same person to use both experiences and belong to multiple Communities. Separate screens do not require separate user databases. The user accepted shared underlying account identity, then explicitly authorised implementation on 13 December 2026. Community membership must not set `account_owner_id`, consume a workspace team seat or confer studio/billing access. Community removal revokes scoped membership/media access rather than globally disabling the user.

## Implementation readiness

D04 and D16 are now closed. The user subsequently authorised implementation on 13 December 2026; that authorisation supersedes the earlier planning-only boundary. D09 and D17 are closed: reuse the workspace model and defer configurable permissions. D15, D18 and D19 are now closed: one active Meeting, one Community per Premium account, a configurable five-Participant development/testing cap and immediate authenticated membership. D12/D21 follow the existing studio baseline; do not reopen the content catalogue or Preview/Live workflow as new product questions. D22 remains open for recurrence automation. Catalogue wiring, delivery compatibility and exact visual design remain implementation work. Phase A can investigate technical mechanisms using isolated test identities and labelled experimental scenarios; such experiments cannot silently decide v1 scope.

An engineering gap means “how this will be delivered or proven”, not “whether the agreed outcome is still wanted”. Closing a product decision is not a test pass. Closing a gap requires evidence.

## Implementation authorisation and provider choice — 13 December 2026

The user explicitly requested coding and implementation, accepted shared account identity for the two experiences, and selected LiveKit with credentials to follow. The local application and media integration are implemented; provider provisioning, production deployment and real-media acceptance have not been performed. See the README for configuration and verified boundaries. An implemented media contract is not evidence that the pending LiveKit project is configured or that G01–G07 are closed.
