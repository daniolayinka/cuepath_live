# Branches and chat ownership

Adopted 16 December 2026. Branch creation and the admin/website renames were explicitly authorised by the user. Permission is required before creating further branches or changing this model.

## Assigned roles

| Chat | Branch | Responsibility |
| --- | --- | --- |
| Product Direction & Engineering Coordination | No routine feature branch | Product ideation, scope, shared engineering decisions, acceptance and cross-chat coordination. This is the existing Product chat. |
| Studio Development | studio | Graphics/media, Live Inputs, Main and clip audio, local Listen, transcription and clean output. Existing version 1.1 chat, retained and renamed. |
| Admin Development | admin | Accounts, billing/entitlements, staff controls, CMS editing/publication and reporting. Existing admin-v1 chat. |
| Website & Marketing | website | Public frontend, brand/typography, screenshots, authentication presentation, accessibility and public loading behaviour. Existing marketing-screen chat. |
| Release Integration | version-1.1 | Review accepted changes, resolve cross-owner integration, validate the complete build and prepare release acceptance. Separate chat created with user approval. |
| Connect — Paused | connect-v1 | Preserve Connect-only source, historical specifications and restoration patches. No active development or release merge. Existing connect-v1 chat. |
| Approved release history | main | Receives an accepted final release. Merging a release and deploying it are separate actions. |

Branch scope describes changes relative to the agreed baseline, not the entire inherited repository tree. Shared transport can remain in Studio without importing Connect membership or Meeting logic.

## Development to release

1. Product establishes the intended change and acceptance boundary.
2. The area owner works in its assigned branch/worktree, groups related commits, validates them and pushes its branch.
3. Release Integration reviews source commits and ownership handoffs from studio, admin and website. Avoid bulk-copying dirty working trees or overwriting another owner's shared changes.
4. Accepted changes are merged into version-1.1. Rebuild final assets from integrated source; independent branch manifests are not the release build.
5. Record tests, browser/provider/hardware checks, migrations/configuration requirements, unresolved risks and the exact release commit.
6. After explicit release acceptance, merge the approved version-1.1 commit into main and verify the remote. Deploy the approved main commit through the agreed deployment process; a merge or push does not prove deployment. Release Integration owns [production pull checks and incident response](../releases/README.md#production-pull-checks-and-incident-response).
7. After user acceptance and Release integration, publish the exact accepted baseline commit. Coordinate non-force merges of that baseline into clean active owner branches before further work. Dirty branches require owner coordination and preservation of unfinished work before updating. Keep Connect excluded and do not distribute other unaccepted feature work. Future release branch names require approval.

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

Existing chats were retained and renamed; only Release Integration was newly created with explicit user approval.

| Chat | Chat ID |
| --- | --- |
| Product Direction & Engineering Coordination | 01a1f87a-b56d-71c3-b91f-013291dbce2d |
| Studio Development | 01a26c0c-da2a-7800-bd9c-e0b40c67fa02 |
| Admin Development | 01a257aa-59fc-7d63-9e3c-3c14db45b31d |
| Website & Marketing | 01a268e3-3ebb-7a51-aca0-4ccdfdfcb4fb |
| Release Integration | 01a27da0-162f-7ec0-abd1-d28fe1fd56c6 |
| Connect — Paused | 01a26817-c1c8-7113-88b8-180601758949 |

The user authorised coordination among these project chats. Messages to unrelated services or people still require the applicable authorisation. Use the current chat titles and inspect current state before assuming a task is running.
