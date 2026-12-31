# Branches and chat ownership

Adopted 16 December 2026. Branch creation and the admin/website renames were explicitly authorised by the user. Permission is required before creating further branches or changing this model.

## Assigned roles

| Chat | Branch | Responsibility |
| --- | --- | --- |
| Product Direction & Engineering Coordination | No routine feature branch | Product ideation, scope, shared engineering decisions, acceptance and cross-chat coordination. This is the existing Product chat. |
| Product Design | No branch | Signed-in workflows and interface design across Studio, Companion, Admin, CMS, account settings and billing. Reviews interaction, copy, accessibility and theme consistency. |
| Studio Development | studio | Graphics/media, Live Inputs, Main and clip audio, local Listen, transcription and clean output. Existing version 1.1 chat, retained and renamed. |
| Admin Development | admin | Accounts, billing/entitlements, staff controls, CMS editing/publication and reporting. Existing admin-v1 chat. |
| Website & Marketing | website | Public frontend, brand/typography, screenshots, authentication presentation, accessibility and public loading behaviour. Existing marketing-screen chat. |
| QA & Usage Testing | No branch | Owns independent hands-on regression testing when requested by the user, for a feature, batch of changes or release candidate. |
| Release Integration | version-1.1 | Review accepted changes, resolve cross-owner integration, validate the complete build and prepare release acceptance. Separate chat created with user approval. |
| Connect — Paused | connect-v1 | Preserve Connect-only source, historical specifications and restoration patches. No active development or release merge. Existing connect-v1 chat. |
| Approved release history | main | Receives an accepted final release. Merging a release and deploying it are separate actions. |

Branch scope describes changes relative to the agreed baseline, not the entire inherited repository tree. Shared transport can remain in Studio without importing Connect membership or Meeting logic.

## Development to release

1. Product establishes the intended change and acceptance boundary.
2. The area owner works in its assigned branch/worktree, groups related commits, runs its normal technical checks and provides the results in the Release handoff. The user decides when to involve QA.
3. Release Integration reviews source commits and ownership handoffs from studio, admin and website. Avoid bulk-copying dirty working trees or overwriting another owner's shared changes.
4. Accepted changes are merged into version-1.1. Rebuild final assets from integrated source; independent branch manifests are not the release build.
5. Record tests, browser/provider/hardware checks, migrations/configuration requirements, unresolved risks and the exact release commit.

   Approved features must work in production on deployment once their required credentials and dependencies are in place. A development-only guard, separate activation list or default-off override requires the product owner's explicit approval. Before shipping, the area owner identifies any missing credential, provider permission or other dependency, the feature or output it affects, and who can resolve it. Reference credentials by configuration name only.

   Include the agreed production settings in the handoff. Before disabling or restricting approved behaviour, or overriding an agreed production setting, Release must obtain the user's explicit approval. If verification is incomplete, report what remains unverified and its impact. For Studio Live, keep production streaming enabled and leave the decision to start each broadcast to the operator. After deployment, verify the effective setting and exercise the approved entry point in production using a check that preserves the operator's Live output.
6. After explicit release acceptance, merge the approved version-1.1 commit into main and verify the remote. Deploy the approved main commit through the agreed deployment process; a merge or push does not prove deployment. Release Integration owns [production pull checks and incident response](../releases/README.md#production-pull-checks-and-incident-response).
7. After user acceptance and Release integration, publish the exact accepted baseline commit. Coordinate non-force merges of that baseline into clean active owner branches before further work. Dirty branches require owner coordination and preservation of unfinished work before updating. Keep Connect excluded and do not distribute other unaccepted feature work. Future release branch names require approval.

## On-demand usage testing

When the user requests QA, the owner supplies the candidate and scope. QA runs the requested journeys in the served app and records **Pass**, **Fail** or **Blocked** against the commit and build tested. For review before commit, identify the exact diff and confirm it matches the committed candidate. Reuse the receipt for the identical tree and build. Retest changed behaviour and affected integrations when the candidate changes.

QA maintains the journey inventory as features ship. Cover public pages, registration, sign-in, trials, billing and team access; Bible, songs, graphics, transcription, documents and media; live inputs, audio, projector, output link and Companion; and staff/CMS workflows. Exercise create, edit, save, reload, use and remove where supported. Check Preview and Live independently, plus failure, recovery, permissions and cross-feature continuity. Automated browser journeys can exercise these paths. Record what required physical equipment or a provider and what was simulated.

Use a dedicated local premium workspace with Studio Live enabled and disposable records. Use separate member, Free and staff roles for their respective journeys. Record expected and actual results, evidence and the owner of each failure. Owners fix defects and QA retests. Release includes requested QA results in its handoff and retains responsibility for production verification.

Owners may flag a concrete risk and recommend QA once. The user chooses whether and when to commission it. Routine changes can go directly to Release after owner checks without a bypass or a per-change QA question. A request to send work to Release does not itself authorise deployment.

## Testing in the existing app

A feature being ready for review does not mean the user has accepted it. Tell the user which existing branch contains the feature so they can test it until stable before accepting integration into the product release branch.

When the user requests feature-branch testing in the existing app, coordinate an exclusive checkout handoff. Preserve unfinished changes, environment files, uploads, stashes and untracked references. If the requested branch is occupied in another worktree, its owner must preserve unfinished work, publish a clean checkpoint and detach that worktree before the existing app checkout switches to the branch. Never force the switch or silently overwrite files. Report the actual branch, commit and runtime requirements after switching.

Do not create another review app, server or database without user permission. A dedicated feature queue worker required by the existing app is a separate runtime prerequisite; coordinate its scope and lifecycle. Testing a feature branch does not merge it into version-1.1 or main and does not authorise deployment. After explicit user acceptance, Release reviews and integrates the accepted commits, then publishes the pinned accepted baseline for coordinated owner-branch refresh. This is acceptance-driven coordination, not automatic synchronisation on every push.

Connect commits must never enter version-1.1 or main ancestry. Do not merge connect-v1 just to obtain a generic transport change. Extract/review shared Studio-owned changes separately.

## Shared file ownership

| Shared surface | Owner and review |
| --- | --- |
| Content fields, validation, draft/preview/publish and storage | Admin owns contracts; Website reviews frontend consumption. |
| Public templates, styling and screenshots | Website owns presentation; Admin reviews contract compatibility. |
| Studio state, media composition, audio and source delivery | Studio owns; Release reviews output and regression evidence. |
| Routes, middleware, package/config changes and entitlements | Named primary owner per change; Release integrates, Product resolves scope disputes. |
| Final asset build and release manifests | Release Integration after all accepted source is combined. |

Only one agent may write a given checkout's index at a time. Do not share staging areas, run concurrent branch switches or reuse another chat's uncommitted files. Dependencies installed in an isolated checkout must resolve that checkout's application classes. Never run migrate:fresh or tests against the customer/development database.

## Branch migration and checkout map

- admin-v1 was renamed to admin at f03ead0; no commit history was rewritten.
- product-v1 was renamed to website at 81cd608; no commit history was rewritten.
- studio was created from accepted integration e91b09e, not from paused Connect.
- version-1.1 and connect-v1 retain their names. main remains unchanged pending release acceptance.
- Historical logs keep the old names because they describe the original operations.

| Branch | Current checkout |
| --- | --- |
| version-1.1 | /Users/dataphytefoundation/Herd/cuepath, returned to Release Integration on 17 December 2026 for user-authorised reconciliation and release validation. |
| studio | Published feature branch; /Users/dataphytefoundation/.codex/worktrees/studio-development/cuepath remains detached after the shared-app handoff. Coordinate before reattaching or switching for further testing. |
| admin | /Users/dataphytefoundation/.codex/worktrees/admin-release/cuepath |
| website | /Users/dataphytefoundation/.codex/worktrees/marketing-release/cuepath |
| connect-v1 | Preserved remote/local branch; archive checkout is detached. Do not resume without a product decision. |

Worktree folder names can retain historical labels; the checked-out Git branch is authoritative. Switch the shared app checkout to an area branch only through the user-requested testing handoff above. Renames do not change deployment settings or branch-protection rules automatically; verify host automation separately before release.

## Chat routing

Product Design joined the existing project chats on 22 December 2026.

Send signed-in design requests to Product Design with the original request, screen or URL, user task and any existing constraints. The receiving agent forwards the context so the user can continue in the right chat. Public pages and sign-in presentation go to Website & Marketing. Consult Website & Marketing when a signed-in change needs shared brand tokens.

For new or redesigned signed-in flows, follow this order.

1. Product Direction defines the user task, business rules and scope. During ideation, implementation owners may check feasibility and existing contracts read-only.
2. Product Design consolidates the flow, wording, role and entitlement states, and recovery behaviour into one handoff. Include a mockup when it clarifies the decision and observable checks for keyboard use, focus, responsive layout and supported themes. Identify which owner implements each part.
3. Product Direction confirms the handoff with the user’s decisions before commissioning implementation. Owners work from the same accepted design. Route conflicts that affect behaviour, pricing or scope back to Product before changing the affected flow. Collect cosmetic feedback for one review.
4. Product Design reviews the combined result against the handoff. Release Integration verifies the accepted flow in the served app and reports any remaining gaps.

Studio implements operator and Companion changes. Admin owns account, billing and CMS contracts; coordinate signed-in billing presentation with its existing frontend owner. Route functional defects directly to the implementation owner and involve Product Design when recovery or feedback needs redesign. Product Direction resolves scope and ownership questions. Release Integration verifies accepted changes in the combined app.

### Product Design practice

The current glyph commission covers nine Studio concepts across the product and its marketing surfaces. Website & Marketing owns the shared vectors, Studio and Admin use them where the feature meaning matches, Release combines the changes locally, and Product Design reviews the result. Use outline for resting navigation and solid for the selected state and standalone marketing marks as the Design default. The broader Studio redesign remains separate.

- **Editor workflows and usability.** Use `product-design:audit` to follow a real task in the existing app. Record the editor's goal, actions, points of hesitation or error, and recovery path. Distinguish observed behaviour from assumptions. For example, can an editor prepare the next cue, identify what the audience sees, and recover from a lost camera while another source is on air?
- **Interaction design and prototyping.** Use `product-design:ideate` to compare approaches where a workflow needs to change. Prototype the critical interaction at the editor's actual screen size. Test whether an editor can complete it without coaching. Capture errors, unnecessary steps and accidental Live actions. Preserve useful keyboard paths and familiar controls when refining the design.
- **Glyphs and the design system.** Start from the custom CuePath glyphs already in development. Identify their source and approval status with the brand owner. Map each existing icon by meaning, action and context. Reuse one glyph for the same meaning across surfaces and distinguish similar actions such as Preview, monitor audio and Send Live. Document optical size, stroke, alignment, variants and accessible names. Check recognisability at the smallest rendered size, visible focus, touch targets and contrast across supported themes. Keep a visible text label for unfamiliar or consequential actions.
- **Cross-project adoption.** Coordinate the shared glyph vocabulary with Website & Marketing and the implementing owners. When rollout is commissioned, validate a representative set in context before replacing icons across the project. Use Figma component libraries or interactive prototypes when they help reviewers test a decision. Hand off the approved source assets, semantic mapping, interaction states and acceptance checks.

| Chat | Chat ID |
| --- | --- |
| Product Direction & Engineering Coordination | 01a1f87a-b56d-71c3-b91f-013291dbce2d |
| Product Design | 01a29b44-171c-7922-bbdb-f2d6db222f87 |
| Studio Development | 01a26c0c-da2a-7800-bd9c-e0b40c67fa02 |
| Admin Development | 01a257aa-59fc-7d63-9e3c-3c14db45b31d |
| Website & Marketing | 01a268e3-3ebb-7a51-aca0-4ccdfdfcb4fb |
| QA & Usage Testing | 01a29bf1-3aa2-74d1-ba1a-c485aa075ad4 |
| Release Integration | 01a27da0-162f-7ec0-abd1-d28fe1fd56c6 |
| Connect — Paused | 01a26817-c1c8-7113-88b8-180601758949 |

The user authorised coordination among these project chats. Messages to unrelated services or people still require the applicable authorisation. Use the current chat titles and inspect current state before assuming a task is running.
