> Historical integration record: product-v1 is now website and admin-v1 is now admin. Commit IDs below remain unchanged. Current ownership: [Website & Marketing](../features/website/README.md).

# Marketing integration handoff — 16 December 2026

Existing branch: product-v1. No new branch, root-index changes, production publication or deployment.

## Dependencies and ownership

Integrate accepted admin source c4b07a5 and 095e2ec, plus schema URL changes from eb5cdb0, with this marketing source. PublicSite/Auth/Billing/Blog/EmailPreferences/Blade consume admin content and SEO contracts. Admin owns LandingContent.php, LandingSectionEditor.vue, landing-sections.json, PublicSiteController and all admin content controllers/validation. Product owns the public frontend, shared brand/typography tokens and initial HTML loading frame. PublicInitialRenderTest is the extracted loading-frame regression; the admin ContentManagementTest intentionally excludes it.

Rebuild generated public/build after integrating Studio/admin/product. This branch deliberately leaves the old baseline build untouched; its old manifest is not release-ready. Do not copy the shared root build, which contains unrelated runtime changes. No package, route, migration, Studio, Connect or Live Inputs implementation is included in these marketing commits.

## Positioning and screenshots

Active copy covers Studio, content/graphics/media/transcription and clean projector/OBS browser-source outputs. No built-in recording, direct streaming or native Connect/Community/Meeting promises. Central audio and Live Inputs remain accepted Studio scope; absence of new marketing claims is not removal of those features. Physical capture-card, phone, OBS/projector, cross-device and sustained audio/video synchronisation acceptance must be established before expanding Live Inputs claims.

Three historical WebPs showing Community controls are retained under archive/2026-12-16, outside public assets. Active JPG replacements are unmodified real-app feature-catalogue captures: bible/overview-dark.jpg, lower-thirds/names-dark.jpg and media/overview-aurora.jpg. Auth uses the clean Bible capture. The companion output-pairing workflow is retained. Existing CMS editorial overrides are not rewritten by this source change; review any published custom images/copy separately.

## Verification

A disposable validation tree layered admin source onto c4b07a5, then this product source (including final JPG defaults). Its vendor is copied and autoload regenerated locally; no shared-root App classes, environment file or database is used. SQLite in-memory PublicInitialRender, ContentManagement, ArticleBody, CustomerAuth and GoogleAuth suites passed: 38 tests, 568 assertions. A non-secret test-only encryption key was supplied. Vite production build passed with the existing large-chunk warning. Generated files remain validation evidence only, not final integration build artifacts.

Prior desktop/tablet/mobile checks of the implemented layouts established fluid headings, correct project fonts/brand tokens, native scroll/keyboard demo progression, reduced-motion handling, crossfades and loading/no-JavaScript behavior. Screenshot replacements were visually inspected during this handoff; the final merged build still needs rendered integration review. No production claim is made.
