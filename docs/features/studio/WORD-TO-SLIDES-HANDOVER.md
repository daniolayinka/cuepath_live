# Word to Slides: implementation handover

Prepared: 16 December 2026. Owner: **Studio Development**, existing chat `01a26c0c-da2a-7800-bd9c-e0b40c67fa02`, branch `studio`.

Status, updated 17 December 2026: **implemented on `studio`; source integrated into `version-1.1` under user authorisation; final combined validation, release and live-service acceptance remain pending**. The user explicitly requested implementation after reviewing template samples. The user confirmed the heading mapping, 10 MB DOCX / 2 MB image limits and existing account logo. Image/slide count limits and any narrower list-depth policy remain pending; the earlier proposed 50 images / 200 slides / two list levels are not adopted defaults. No new dependencies or migrations were added. The user explicitly authorised reconciling, merging and pushing the Studio work for release preparation on 17 December 2026. This does not authorise a `main` merge or deployment, or establish audio/device/provider acceptance. Release Integration owns the final combined validation and pinned release commit.

## Intended experience

Convert an uploaded DOCX into a saved CuePath presentation that users operate through Studio, the projector and the output-link screen. The earlier phrase “Word to PowerPoint” is superseded: there is **no PowerPoint download/export feature** and no need to generate a PPTX file.

Use the existing Files/Documents section rather than another top-level content section:

**Files → Create → Create slides from DOCX → choose/name the group and upload DOCX → select one of two templates → convert → review/adjust → save → Preview → Send Live.**

The implemented action is **Create slides from DOCX**, followed by the native review/editor. Show processing, ready and failed states. Saving, finishing conversion and switching templates must never automatically send anything Live. Preserve the existing document-upload/presentation flow; this new action creates structured slides rather than reproducing Word pages.

## Two templates and shared layouts

The reviewed sample approach retains two selectable visual templates: **Editorial** (serif/open composition) and **Signal** (sans/structured composition). Colours come from account branding or conversion-local choices, with independent Light/Dark appearance. They share the same content model and support these layouts:

| Layout | Content and use |
| --- | --- |
| Cover slide | Presentation title; subtitle/attribution only when present or supplied. Editorial/Signal cover treatments follow the reviewed samples. |
| Content slide | Heading and paragraph content. |
| Content and image | Text with an associated document image; review the supported arrangement while preserving source image associations. |
| Content and list | Introductory paragraph/subheading plus a related list. |
| Lists | A list-focused slide with optional heading; preserve numbering and nesting within agreed limits. |

The user subsequently requested **Cover with image**, supporting split and side-title background treatments, plus **Image background** with a centred title. These are layout choices within the same two templates, not additional templates. Switching the visual template should preserve text, ordering and image associations. It may change available space; preview and review any resulting slide splits rather than silently losing content.

## Content fidelity and breaks

- Recognise Word's actual heading styles/outline structure, ordinary paragraphs and list structure. H1/H2/H3 are conceptual labels, not a requirement that Word contain HTML tags.
- Preserve source order and wording. Do not introduce AI summarisation, rewriting or invented text.
- Preserve basic emphasis where the supported slide style allows it.
- Honour explicit Word page breaks and page-break-before paragraph properties.
- Break overflowing content into continuation slides. Do not clip, discard text or keep shrinking it below an agreed readable minimum.
- Keep headings with related content and keep list items together where practical. Explain cases that cannot fit.
- **Confirmed mapping:** first Heading 1 is the presentation title/cover; Heading 2 starts a new slide; Heading 3 stays a subheading. Later Heading 1 content is preserved in flow rather than silently becoming a new slide.

Do not equate a maximum slide count with permission to drop material. If limits are exceeded, explain the issue and let the user revise the input/settings.

## Images

Carry source images into the presentation at the corresponding position in the content flow. An image between related paragraphs stays associated with that position when arranging slides. Preserve aspect ratio, source order and captions where present; avoid automatic cropping by default.

Exact Word page coordinates are not promised. Inline images have a clear sequence; floating/wrapped images require an association/placement rule and visible review. Define what happens when an image and its related text need separate slides. Do not silently omit unsupported pictures or complex document elements.

Reuse an extracted image asset when it appears on multiple slides in the same presentation; avoid storing another copy per slide.

## Lean processing and storage

Store one saved presentation containing structured slide text, order/layout, the selected template and only the images used by those slides.

- The source DOCX is a temporary upload. Remove it after extraction/conversion succeeds and the resulting presentation content/images are durably saved. It is not a retained regeneration attachment.
- Expire failed/abandoned temporary uploads and conversion artefacts through bounded cleanup. The implemented cleanup expires abandoned processing after 24 hours.
- No regeneration service, original-document archive, automatic duplicate decks or presentation version history is requested. To use a revised Word document, the user makes a fresh conversion. Replacement semantics require explicit review.
- Do not generate PPTX, PDF, server-rendered slide screenshots or thumbnail sets as a prerequisite to this feature. Browser-render the two templates for preview and presentation.
- Parse/extract once per upload, run conversion outside latency-sensitive Studio requests and keep concurrency bounded. Processing must not interrupt Programme/audio.
- Agree limits for upload/extracted size, image size/count, text length and slide count; measure CPU, peak memory, duration and final storage before making capacity promises.
- Clean unused extracted assets after failed/cancelled conversions or deletion/replacement, respecting saved presentation and current Live references. Never delete an image still needed by an on-air snapshot.

Implementation reuses PHP ZIP/DOM, existing Laravel queues, MediaAsset and R2 storage. No new dependency, service, model or migration was added.

## Confirmed design and remaining choices

- Two reviewed sample approaches: Editorial and Signal, with seven shared layout options; Cover with image includes split and side-title-background treatments.
- User colours come from existing workspace branding, or conversion-local Primary/Accent choices. Light/Dark is independent of Studio's screen theme.
- The user clarified **existing account default logo, not profile DP**. Conversion freezes that logo; manual Refresh logo re-reads owner branding during review and affects Live only after another explicit Send Live.
- Review supports text/title edits, template/appearance/colour/layout changes, image selection from extracted document assets, slide splitting and fit checking. It is not a full slide-design application.
- Overflow is measured in the browser at the native 1920×1080 stage, then split into continuations while preserving runs/wording and Unicode graphemes. It does not shrink the presentation text. Fit checking yields between slides and can be cancelled; saving is disabled until the check succeeds.
- Unsupported tables, charts, embedded/active objects, linked images, tracked changes, foot/endnotes and headers/footers currently stop conversion with an explanation; they are not silently omitted. Wider document support requires a separate scope decision.
- Separate image/slide counts and narrower list-depth policy remain open. Existing technical package/text/pixel and media-page bounds are safety/compatibility ceilings, not adoption of the earlier proposed product limits.

## Acceptance boundary

- Both templates support the agreed layouts on projector/output and Studio previews.
- Text, lists and images preserve ordering and agreed associations; no overflow/clipping or silent loss.
- Explicit breaks and continuation behaviour match the agreed rules.
- The saved presentation is available in its document group and changes Live only through the existing explicit action.
- No PPTX/PDF/export artefacts or permanent source DOCX remain; temporary cleanup is verified.
- Repeated slide/image use avoids unnecessary storage copies; deleting unused material cannot break Live output.
- Conversion resource measurements and concurrent-job behaviour are recorded separately from visual acceptance.

Product Direction & Engineering Coordination retains scope and cross-area engineering oversight. Studio Development owns the feature and template tuning; Release Integration reviews the user-authorised Studio handoff for `version-1.1`. Final acceptance, `main` and deployment remain separate decisions.

## Historical implementation checkpoint — 16 December 2026

The following evidence describes the original checkpoint. The status above supersedes its earlier release exclusion; later Studio changes and combined release checks are recorded separately.

Implemented on Studio's existing branch/worktree:

- Files → **Create → Create slides from DOCX** → template/colour choices → asynchronous conversion → review and fit → save → existing Preview/Send Live. The same menu exposes **Upload files** for the existing upload flow and **Create group** for organisation. Existing PDF/PPTX/plain DOCX upload paths remain available.
- `WordSlideDocument` extracts source order, wording, direct emphasis, heading/list structure, captions and inline/floating image associations. Repeated images share a content-hash asset within the presentation. Floating placement is visibly marked for review. Text following an image continues on a later slide so the picture is not moved past that text.
- `WordPresentation` composes the agreed heading structure and freezes owner branding. The native `presentation` / `native` MediaAsset contains structured JSON and image references; no source DOCX, PDF, PPTX or server-generated slide-image set is persisted.
- GD/WebP optimisation scales supported images to a 1920 px longest edge where it reduces bytes; smaller originals and EXIF-oriented JPEGs are preserved to avoid enlarging files or changing orientation. Source embedded-image limit is 2 MB, independently of compressed DOCX size. GD/WebP availability must be checked on deployment.
- The feature-specific `word-slides.queue_connection` (environment override `WORD_SLIDES_QUEUE_CONNECTION`, default `database`) dispatches explicitly to the existing asynchronous connection while the application default may stay `sync`. The `documents` queue runs conversion under its own global conversion lock, separate from live/audio command locks; timeout is 60 seconds and the lock expires after 75 seconds. The lock explicitly uses the existing shared database cache store, so an operator/worker configured with process-local array cache cannot accidentally bypass the global conversion bound. At most one pending conversion per workspace is accepted. `sync`/deferred/background/null connections are rejected for this endpoint.
- **Worker requirement:** a supported asynchronous queue driver and a dedicated documents worker, for example `php -d memory_limit=256M artisan queue:work database --queue=documents --timeout=60 --memory=192`. The worker needs the same private temporary filesystem as the upload request, existing database/cache/R2 configuration (including the existing cache-lock table) and a retry/visibility timeout above the worker timeout. No running-app environment or worker configuration has been changed.
- Successful conversion removes the temporary DOCX only after durable review metadata and used images are stored. Failure/cancellation removes temporary material and partial image objects. Scheduled `word-slides:cleanup` expires abandoned processing after 24 hours and retries failed/deleting image cleanup; the deployment scheduler must run.
- Native JSON plus image bytes count against the existing workspace storage allowance. The library returns small native summaries and hydrates the selected deck, using a replacement revision marker rather than version history.
- Authenticated image access is workspace-scoped. Public-output image access requires the token's committed/prepared native snapshot and matching workspace. No account email or profile data enters output. Saved edits/manual logo refresh cannot rewrite an existing on-air snapshot. Deletion is blocked while on air; deletion status prevents a concurrent Take from reviving a removed deck.

### Evidence and limitations

- PHP feature coverage includes the new extraction/conversion lifecycle, real database-queue worker command, approved size limits, quota accounting, cancellation/expiry cleanup, owner branding/manual refresh, immutable Live snapshots, public-image authorization and legacy media/document/entitlement regressions. Test storage is fake R2; this is not provider-delivery proof.
- Headless Chromium tests build and mount the actual Vue components: both templates × seven layout options × Light/Dark (including both image-cover treatments), overflow preservation, Unicode/emphasis, safe text rendering, review/save gating, Files creation controls and shared output-layer page changes. Files HTTP responses are mocked in these component tests; this is not an authenticated full-app or actual OBS/projector acceptance run.
- Representative screenshots were inspected locally. The test harness uses existing installed browsers via `PLAYWRIGHT_CHROMIUM_EXECUTABLE` when the system Chrome launcher is unavailable. No browser/dependency installation was performed.
- Small resource fixture: one synthetic 3000×1500 PNG, 2,165-byte compressed DOCX. Image reduced from 63,046 to 15,970 bytes; total saved deck/images 16,949 bytes. Local conversion ~272 ms / ~0.263 CPU seconds. Whole test PHP peak allocation ~64.5 MB; whole-process maximum RSS ~162 MB. These include synthetic/fake-storage constraints and do not establish worst-case capacity or sustained Programme/audio performance.
- Outstanding release checks: real authenticated creation flow using the final release build, actual R2 signed-image delivery and logo serving, deployed worker/scheduler configuration, projector/OBS reception and representative complex/max-bound documents while live audio/video runs. Existing user content and running Programme were not changed to perform these checks.
- This feature stays outside pending v1/audio acceptance until separately reviewed and accepted. No merge into `version-1.1`/`main` or deployment is implied.

Validation commands use PHP 8.5 and installed Node 22.23.5. The focused PHP run covers `WordSlidesTest`, `WordPresentationWorkflowTest`, `DocumentPagesTest`, `MediaWorkflowTest` and `PlanAccessTest`; JavaScript/browser component coverage is `native-presentation.test.js` and `word-slide-style.test.js`. The production Vite compilation targets a temporary directory for this area check; Release Integration must rebuild its own final assets after acceptance.

Focused final source verification: **53 PHP tests / 1,585 assertions**, **10 JavaScript/browser component tests**, Pint and Vite production compilation passed. Browser tests use mocked Files HTTP responses and PHP tests use fake R2; real provider/hardware/deployed acceptance remains pending as listed above.

### Readiness correction for same-app testing

The original implementation required the global default queue to be asynchronous. The served application actually uses `sync`; changing it would affect unrelated jobs. Product directed a bounded correction: Word conversion selects its own existing database connection, rejects invalid/synchronous feature connections and uses only the dedicated `documents` worker. The global `QUEUE_CONNECTION` stays unchanged. This requires no new dependency, service, migration or default-queue worker. Before starting a documents worker, inventory its existing pending/failed/reserved jobs so unrelated or stale jobs are not processed unknowingly.

Same-app review preparation: accepted `version-1.1` baseline `d77558c` was merged into `studio` at `a8abd8c`, and combined frontend assets rebuilt at `a902c7a`. After the feature-specific queue correction, the combined PHP suite passed **84 tests / 2,257 assertions**; the unchanged frontend passed **10 JavaScript/Chromium component tests** and its production build. Unfinished group-cascade work is deliberately excluded from this Word-to-Slides test checkpoint and preserved separately. This prepares the existing-app branch switch; it does not merge the feature into the release branch or establish user/provider/hardware acceptance.

### Creation entrypoint correction requested by the user

The Files library's **Create** control now exposes **Create slides from DOCX**, **Upload files**, and the existing **Create group** action. The redundant centre-panel creation button is removed; reviewing an existing presentation remains contextual. DOCX setup opens even with no saved group or from Ungrouped. A named group is saved as part of Convert, after basic DOCX extension/size and group-name checks; cancelling before Convert writes no group. If group creation succeeds but the conversion request fails, the group can remain empty: the form reports that it was saved, preserves the file/settings and reuses its UUID on retry rather than creating another group. This does not add transactional rollback or idempotency guarantees for an ambiguous/lost group-creation response; no existing group is automatically deleted for cleanup.

Focused mocked component coverage verifies keyboard/Enter/Tab/Escape and outside dismissal, both creation choices, cancellation before Convert, wrong-file rejection before group writes and conversion-failure retry using one saved group. Actual same-app inspection verified the dark Create menu and direct DOCX setup form without creating customer content or changing Programme. Real R2 conversion remains a separate user acceptance check.
