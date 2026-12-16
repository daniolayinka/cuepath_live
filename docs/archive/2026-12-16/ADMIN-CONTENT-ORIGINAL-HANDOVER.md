> Historical reference preserved on 16 December 2026. Current product and ownership rules are in [the documentation index](../../README.md). Statements about missing features or branch state describe an earlier baseline.

# CuePath: admin and public content handover

Prepared 8 December 2026; branch handover updated 11 December 2026. This is a development handover and proposed implementation scope, not a declaration that these management features are built or deployed.

## Working baseline

- Repository: `daniolayinka/cuepath_live`. The updated `product-v1` release is the shared starting point for `admin-v1` (admin and management development) and `version-1.1` (the next product version). Do not revert to the old brand.
- Both development branches start with the approved branding, themes, centralised Preview controls, media workflow fixes and editor improvements. Inspect `git status` before starting, preserve unrelated changes, and include the required built assets when preparing a release. A Git push alone does not establish production deployment.
- Laravel 13 / Inertia 3 / Vue 3 / Vite. Runtime and package versions must be checked from the lockfiles and environment before adding dependencies.
- Public production host: `https://cuepathlive.com`; customer application: `https://app.cuepathlive.com`. Local equivalents: `https://cuepath.test` and `https://app.cuepath.test`.
- Domain separation is controlled by `config/customer.php` and `SeparatePublicSite`. Keep public content on the public host and customer operations on the app host.
- For all page styling, use the shared [brand tokens](../../../resources/css/brand-tokens.css) and [brand guidelines](../../BRAND-GUIDELINES.md); do not invent substitute palettes.
- Preserve the approved CP/play logo, CuePath Display headings, navy/lime/periwinkle palette, Light/Dark/Aurora themes, existing studio column widths, and separate Preview/Live workflow.
- Never run `migrate:fresh`. Use reviewed, additive migrations with a backup and a rollback plan.

## Existing functionality and source map

| Area | Current source of truth | Implication for the next phase |
| --- | --- | --- |
| Public homepage and features | `PublicSiteController.php`, `Pages/PublicSite.vue`, `routes/web.php` | Presentation and copy are currently maintained in source; there is no general page CMS. |
| Public metadata | `resources/views/app.blade.php` and the Inertia `Head` in `PublicSite.vue` | Basic title/description exist. There is no per-page SEO management workflow. |
| FAQs | `faqs` array in `PublicSite.vue` | Existing accordion is the visual starting point. Replace its source with published, ordered records when FAQ management is built. |
| Authentication and onboarding | `AuthController`, `CustomerAuthController`, `GoogleAuthController` | Reuse existing authentication. A customer owner is not a platform administrator. |
| Workspaces and team | `User::workspaceId()`, `TeamController`, `WorkspaceAccess` | Shared library scope is `account_owner_id` or the owner's user ID. Team members retain their own live output. |
| Plans and payments | `config/billing.php`, `SquadPayments`, `BillingController`, billing migration | Extend existing entitlement and transaction records; do not create a competing billing source of truth. |
| Media and documents | `MediaController`, `DocumentController`, `MediaAsset`, `MediaGroup`, `R2MediaStorage` | Customer media is workspace-scoped. Keep platform marketing/blog media separate from customer media. |
| Companion | `CompanionController`, `Pages/Companion.vue`, companion pairing migration | Keep paired-device permissions, expiry and independent output behavior intact. |
| Bible | `BibleApi`, `BibleController`, `BibleWorkspace.vue` | AO Lab public-domain editions are integrated. NIV/NKJV/NLT permissions remain a separate dependency; do not advertise them as available. |

Current plan configuration: Free owners can use Songs. Paid is ₦5,000 monthly or ₦50,000 annually, with 2,000,000,000 bytes of storage and an owner plus two additional team members. Paid access is checked server-side. Bible availability also depends on the configured feature flag. Prices in configuration are in kobo.

Real Squad payment/provider verification is a separate acceptance step. The private ₦500 test checkout is restricted by configuration and an email allowlist; it must not become a public plan. Passing mocked payment tests does not establish production payment readiness.

No dedicated platform admin dashboard, blog publishing system, SEO editor or FAQ CRUD was found in the current route/model inspection. Do not describe existing customer billing/team screens as platform administration.

## 1. Admin and management component

### Access and roles

Build a staff-only area, for example `/admin` on the app host. This route is proposed, not present today. Establish the initial administrator through a controlled server-side operation; never accept a role or admin flag from a customer signup/profile request.

Proposed roles to confirm before implementation:

| Role | Intended permissions |
| --- | --- |
| Platform administrator | Staff access, account/workspace status, approved entitlement changes, operational oversight and publishing administration. |
| Support | Limited account/workspace inspection and approved support actions; no role management or unrestricted exports. |
| Content editor | Draft/edit pages, SEO, blog posts and FAQs. No customer billing or private library access. |
| Publisher | Review and publish editorial content. May be combined with administrator initially. |

Enforce every permission through server-side middleware/policies, including JSON endpoints, search, exports and media retrieval. Hiding buttons is insufficient. Add staff MFA/session controls and an audit trail before enabling sensitive administrative writes.

### Management screens

- Dashboard: workspace/customer counts, active Paid access, recorded payment totals with a defined reporting period, storage consumption and document-processing failures. Label pending or failed payments separately; do not treat a checkout attempt as revenue.
- Accounts/workspaces: search, owner/member relationship, verification and activation status, plan expiry, storage and seats. Provide pagination and scoped queries.
- Account actions: suspend/reactivate with a recorded reason, revoke sessions/pairings when appropriate, and issue normal recovery/invitation flows. Never reveal passwords, reset tokens, output tokens or provider keys.
- Entitlements: grant/extend/revoke access using the existing entitlement mechanism, with reason, expiry, staff actor and before/after values. Keep complimentary access distinguishable from payment receipts.
- Billing: inspect existing transaction references and verification/webhook outcomes. Provider-confirmed state must remain authoritative; a browser control must not mark an unpaid transaction successful.
- Operations: conversion status, queue failures and email delivery outcomes with redacted logs. Do not expose raw `.env` or executable shell input through an admin settings form.
- Audit: record staff actor, target, action, timestamp, reason and result. Apply server-side authorization to audit reads as well as writes.

Customer library access or impersonation is not part of the default support role. If required later, define explicit, time-limited, audited access rather than silently crossing workspace boundaries.

## 2. SEO management for public project pages

Introduce a managed page record or equivalent source for the homepage, features and any future public pages. Preserve the approved layouts while moving editable copy and metadata into explicit fields.

Fields should include page key/slug, page title, meta title, meta description, canonical URL override, index/follow controls, social title/description/image, image alternative text, publication status and timestamps. Validate URL schemes and restrict canonical overrides to approved destinations. Give editors a preview and useful length guidance without silently truncating their copy.

Implementation requirements:

- Render the correct metadata in the initial HTML response. Verify raw HTML and a crawler-style response; a successful browser render alone is insufficient. Choose server rendering or a server-rendered public template deliberately.
- Define a public sitemap containing canonical published pages/posts only. Drafts, private previews, admin, app, companion, output and projector links must not appear.
- Keep customer/private surfaces out of indexing through response metadata/headers as appropriate. Robots directives supplement authentication and authorization; they do not replace them.
- Provide canonical handling for root/www, trailing slash policy and changed blog slugs. Record reviewed redirects when published URLs change.
- Generate social images from approved public assets, not private customer uploads or expiring signed URLs.
- Add structured data only for content actually rendered and supported by its fields. Avoid promising search-result enhancements.
- Test titles, description escaping, canonical URLs, social previews, sitemap filtering, redirects, status codes and publication state on the correct host.

## 3. Blog creation and publishing

Proposed public routes: `/blog` and `/blog/{slug}` on `cuepathlive.com`. Add staff CRUD to the admin area, not to the live presentation workspace.

Minimum record: title, unique slug, excerpt, sanitized body, author, cover image/alt text, SEO fields, status (`draft`, `scheduled`, `published`, `archived`), publication time and revision history. Categories can be added where editorial navigation needs them; do not introduce taxonomy solely for decoration.

Workflow:

1. Editor creates a draft and uploads approved editorial media.
2. Editor previews using an authenticated or expiring preview route that remains non-indexable.
3. An authorized publisher publishes immediately or schedules publication. Store times consistently and show the configured editorial timezone in the UI.
4. The publication job invalidates affected public caches and updates sitemap/social metadata.
5. Edits retain history. Unpublishing removes public access, listings and sitemap entries. Slug changes follow the redirect policy.

Do not allow arbitrary executable HTML or scripts in article bodies. Validate media type/size, sanitize content server-side and escape metadata. Public editorial assets need a dedicated storage/access policy; do not reuse workspace-only signed media links.

Acceptance: a draft is unavailable to unauthenticated visitors; scheduling respects timezones; duplicate slugs are rejected; content and metadata survive an edit; published posts appear in pagination, category views if implemented, and the sitemap; unpublishing invalidates caches.

## 4. FAQ creation, editing and placement

Replace the hardcoded FAQ array with managed records containing question, answer, placement/category, sort order, publication status and optional applicable page. Retain accessible disclosure behavior on public pages.

Required admin flow: create, edit, preview, reorder, publish/unpublish and select which public page(s) show the FAQ. Enforce publisher permissions and sanitize any formatted answers. A draft or unpublished FAQ must not leak through public JSON or cached pages.

Initial content migration should copy the existing questions rather than silently discarding them. Review every answer against current behavior and billing configuration. One known stale answer currently says Bible integration is deferred; update it to distinguish the integrated AO public-domain editions from the still-unlicensed NIV/NKJV/NLT editions. Check document conversion wording, companion capabilities, pricing, storage and team limits before publishing.

Acceptance: changes appear in the selected placement and order; unpublishing removes the FAQ and invalidates caches; keyboard interaction works; metadata/structured data, if used, matches visible answers.

## Recommended delivery order

1. Staff authentication, roles, policies, audit records and safe initial provisioning.
2. Read-only customer/workspace/billing overview; then reviewed support and entitlement actions.
3. Public page/SEO management and FAQ migration, preserving the existing design.
4. Blog editorial workflow, preview, publishing/scheduling, public listing/detail pages and media policy.
5. Production validation, cache invalidation, operational monitoring and an administrator walkthrough.

Use the existing session/auth and workspace services. New schema changes must be additive. Do not invent a new repository or switch branches as part of this phase.

## Current theme and media UI handover

`ThemePicker.vue` exposes Light, Dark and Aurora from the studio sidebar and profile menus. The choice is stored under `cuepath-theme` and also read by billing. Aurora uses a solid #9BB202 lime navigation rail and accents, a neutral workspace background, #0F2B6A navy actions/text, subtle periwinkle secondary accents, and white operator panels; it must not modify item design, live snapshots or projector/OBS output colours.

`MediaWorkspace.vue` now uses a native dialog for workspace-image selection, with search and 12 choices per page. Pagination is client-side over the existing workspace-scoped media response; it is not a new paginated server endpoint. Large-library server pagination is a later optimization and must preserve authorization and selected slideshow IDs.

The slideshow editor has one name field, shared with its library group; saving the slideshow synchronizes the asset title. Thumbnail clicks select Preview; the redundant Slide number toolbar field is removed. File names support double-click/F2 inline rename, Enter/blur save, and Escape cancel. Image media is a background by default. Hide BG retains the live media and playback identity; Stop BG removes it. Neither renaming a library item nor editing a slideshow should overwrite its live snapshot automatically.

Library refreshes must not close active name/item/slideshow edits. Preserve this behavior while adding admin capabilities or shared content refreshes.

## Release and verification boundaries

- Local checks do not establish production deployment. Record the exact pushed/deployed commit, public/app host checks, asset checks and any remaining provider dependencies in the release handover.
- Relevant current checks: `npm run build`, `herd php vendor/bin/phpunit -c phpunit.mysql.xml tests/Feature/MediaWorkflowTest.php`, formatting, and browser verification of the affected workflow. The media tests include workspace isolation, rename authorization, live-copy preservation and reversible background hiding.
- Add feature tests for staff authorization and each new publishing state. Test unauthorized direct requests as well as the UI. Keep customer output/pairing tokens out of public content and logs.
- Verify actual production PHP, database, storage, email, queue/scheduler and conversion dependencies before deployment; do not assume local configuration proves server readiness.
- Take a database/storage backup and use normal reviewed migrations. Never use destructive reset commands to deploy CMS/admin tables.
- Keep secrets out of commits and this note. Draft external messages for the user's approval before sending them.

Open decisions for the next phase: initial staff accounts and role assignments; final admin URL; whether editor and publisher are separate; permitted editorial body format; approval requirements for entitlement changes; scheduled publishing timezone; public pages to make editable first; and audit/content retention rules. These decisions do not block the completed media UI changes.
