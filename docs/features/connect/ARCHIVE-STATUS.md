# Connect preservation checkpoint - 16 December 2026

**Paused. Historical source archive; not an independently runnable Connect branch or a release candidate. Do not merge this preservation branch into Studio/admin/product work.**

Product direction from 16 December supersedes the implementation plans in `historical-specifications/`: browser-based CuePath remains; Community/Meeting/contributor expansion is paused for reconsideration. CuePath recording and direct streaming are outside the active scope. Live Inputs, central audio management, Main input, clip controls, local listening and transcription remain active Studio scope.

## What this checkpoint preserves

The branch starts at `c4b07a57db93efe1599ab3e040d1854af63f394b`. It adds only this archive directory: 31 dedicated Connect source files, eight historical specification documents, this status record and a SHA-256 manifest. Original source paths and exact source hashes are recorded in `preservation-manifest.json`. Source bytes are preserved unchanged under `preserved-source/`; they are deliberately outside application autoload, route registration and migration discovery.

Included: Community/membership/Meeting/participation/production-command models; Connect authentication and production controllers; access/media/production services; reconciliation command; Connect-only notifications, config, migration, UI components/pages, CSS, worker, compositor view and two feature-test files. The migration is preserved as source, not run or rolled back. Existing accounts and all database contents remain in the original environment.

Excluded: `.env`, credentials, database contents/backups, generated builds, dependency directories, all unrelated dirty changes, and whole copies of mixed shared files. No shared file's new Studio/admin/marketing implementation was committed into this archive.

## Shared ownership boundary and outstanding handoff

The source checkout remains `/Users/dataphytefoundation/Herd/cuepath`, on occupied branch `connect-v1`. That branch name currently covers a mixed dirty checkout; it does not represent completed isolation. It has not been switched, reset, stashed, cleaned or committed by this preservation operation. The separate worktree is `/Users/dataphytefoundation/.codex/worktrees/connect-archive/cuepath`, branch `codex/connect-v1-preserved-20261216`.

The original manifest inventories 21 shared files by path and hash without copying them. The additional `mixed-hooks/connect-integration.patch` preserves reviewed Connect-specific changes for 19 shared paths; `mixed-hooks/manifest.json` records both sides by hash. It is an archive-only forward patch and has not been applied. A reverse-apply check against the original checkout passed. Generic PreviewComposition changes and the dependency lockfile remain Studio-owned/external. A runnable Connect branch still requires owner-coordinated reconstruction:

| Shared surface | Connect-specific handoff | Studio-owned portion to retain |
| --- | --- | --- |
| `routes/web.php`, `routes/console.php`, `bootstrap/app.php` | Connect auth/member/management/render/feed/event routes, reconciliation scheduling and callback CSRF exception | Studio, Live Inputs, audio, other application routes and schedulers |
| `Studio.vue`, `GraphicStage.vue`, `Output.vue`, `Projector.vue` | Community navigation, source preparation, staged take, Community Feed rendering/props | Existing Preview/Send Live, graphics, Live Inputs, audio and outputs |
| `StudioState.php`, `WorkspaceAccess.php`, `PlanCatalog.php` | `community_feed` state/visibility guard/payload and Connect entitlement checks | Main/clip audio state, input leases, billing and all other entitlements |
| `PreviewComposition.php` | Review and assign any Connect composition coupling before extraction | Live Input background validation, media and graphics composition |
| `CustomerSecurityHeaders.php`, `HandleInertiaRequests.php` | Connect-specific permissions, private caching and member-page props | Studio camera access, authentication and normal app security |
| `routes/live-inputs.php`, `LivePictureController.php` | Meeting adapter `/connect/render-picture/{meeting}` and `ConnectMeeting` dependency | Studio Live Input routes, picture publication/receivers, independent output delivery |
| `routes/studio-audio.php`, `StudioAudioController.php` | Meeting adapter `/connect/render-audio/{meeting}` and `ConnectMeeting` dependency | Central audio, Main input, clip controls and independent output audio |
| `package.json`, `package-lock.json`, `.env.example`, `phpunit.xml` | Connect worker script/settings and test-isolation settings | Shared SDK/runtime dependencies and Studio/provider settings |

Live Inputs and central audio transport must not acquire a Meeting dependency. Keep `StudioPictureTransport`, `StudioAudioTransport`, their configs/controllers/models/migrations, browser capture/VDO receiver/mixer helpers, LiveKit project configuration and credentials, SDKs and test/browser tooling. A shared package is not Connect-owned merely because Connect initially introduced it.

Safe next handoff: the active Studio owner first identifies and preserves their changes in shared files. Agree a brief no-edit window for the 21 inventoried paths; then extract only reviewed Connect-specific hunks into a separate integration commit. Hash comparison must catch edits since this checkpoint. Keep source changes in place until the Studio owner has reviewed a removal/isolation patch. `CONNECT_ENABLED=false` alone is not a complete boundary because some auth, signed renderer and media adapters sit outside that gate.

Do not check out `connect-v1` in a second worktree or use force options to bypass its occupancy. Moving original branch ownership requires the owner of the shared checkout to complete their separate handoff; this operation does not authorise that move. Until then, future archive review belongs in this worktree. No feature expansion is authorised.

## Evidence and limitations

Historical local evidence from this chat: 23 Connect/Auth tests (161 assertions), a production build, Community-page browser checks and generated-media LiveKit Programme/contributor/self-free-return/off-air checks passed. They were not rerun as acceptance of this archive. Existing specification statements that still say LiveKit credentials or media proof are missing are historical and stale. No deployed/shipped Connect behaviour or global capacity is established.

This operation verifies source hashes, archive contents, syntax and scoped Git staging only. A functional application build/test is not claimed: shared runtime integration was intentionally not copied. No runtime service was stopped, no database command was run, and no deployment, merge or push was performed.

## Consolidation onto the existing Connect branch

The user rejected the extra preservation branch as unnecessary and required prior permission before any future branch creation. The extra branch was an implementation choice to work around an occupied checkout, not a requirement imposed on the user. No further branch or tag is created for consolidation.

The useful preservation history is to be fast-forwarded onto existing `connect-v1` using only the archive paths. The mixed-hook patch adds no Main audio, Live Inputs, generic transport or shared dependency implementation as Connect-owned work. The original checkpoint commit `26524c3` remains in that history. The existing archive worktree is detached at the consolidated commit; the redundant preservation branch can then be deleted non-forcibly once its tip is an ancestor of `connect-v1`. The earlier archive tag remains unchanged.

`connect-v1` is paused preservation work and must never be merged/cherry-picked into `version-1.1`. The latter is the existing integration branch for accepted Studio/admin/product features. Shared-root source files remain unchanged by this archive operation; their ongoing separation belongs to the integration owner. No runtime removal, shutdown, deployment, data change or database reset is part of this consolidation.

### Studio-owner supplementary handoff

`mixed-hooks/studio-owner-restoration.patch` preserves the integration owner's supplied restoration diff from `/tmp/cuepath-integration-connect-hooks-20261216.patch`. It includes the LiveInputsFoundation test's former Connect-table assertions as well as their Studio picture/graphics/UI isolation changes. It is an additional historical diff against that owner's temporary integration state, not an independently applicable replacement for `connect-integration.patch`; do not stack the patches blindly. Main audio, picture delivery and source ownership remain external Studio dependencies. Only blank context-line prefixes were normalised for archival whitespace checks; the original file SHA-256 was b9358607b4f24b369ba9025be869a35de1df474b1301b8777bafb9c5e815b698.
