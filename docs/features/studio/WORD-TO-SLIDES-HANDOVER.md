# Word to Slides: product handover and template ideation

Prepared: 16 December 2026. Owner: **Studio Development**, existing chat `01a26c0c-da2a-7800-bd9c-e0b40c67fa02`, branch `studio`.

Status: **design and template ideation only**. The user will refine visual details and conversion rules with the implementation agent. Do not begin application code, install dependencies, run migrations or create a branch until implementation is explicitly authorised. This feature is separate from the pending audio acceptance and final v1 release.

## Intended experience

Convert an uploaded DOCX into a saved CuePath presentation that users operate through Studio, the projector and the output-link screen. The earlier phrase “Word to PowerPoint” is superseded: there is **no PowerPoint download/export feature** and no need to generate a PPTX file.

Use the existing Files/Documents section rather than another top-level content section:

**Create slides from Word → upload DOCX → select one of two templates → convert → review/adjust → save in the selected document group → Preview → Send Live.**

The action label and exact review/editor arrangement remain design decisions. Show processing, ready and failed states. Saving, finishing conversion and switching templates must never automatically send anything Live. Preserve the existing document-upload/presentation flow; this new action creates structured slides rather than reproducing Word pages.

## Two templates, five layouts

The user wants two selectable visual templates. Their names, colours, fonts and detailed appearance are not settled. They share the same content model and support these layouts:

| Layout | Content and use |
| --- | --- |
| Cover slide | Presentation title; subtitle/attribution only when present or supplied. Exact visual treatment is pending. |
| Content slide | Heading and paragraph content. |
| Content and image | Text with an associated document image; choose the supported beside/above/below arrangement during ideation. |
| Content and list | Introductory paragraph/subheading plus a related list. |
| Lists | A list-focused slide with optional heading; preserve numbering and nesting within agreed limits. |

These are five layout types inside each of the two templates, not five separate templates. Switching the visual template should preserve text, ordering and image associations. It may change available space; preview and review any resulting slide splits rather than silently losing content.

## Content fidelity and breaks

- Recognise Word's actual heading styles/outline structure, ordinary paragraphs and list structure. H1/H2/H3 are conceptual labels, not a requirement that Word contain HTML tags.
- Preserve source order and wording. Do not introduce AI summarisation, rewriting or invented text.
- Preserve basic emphasis where the supported slide style allows it.
- Honour explicit author-controlled slide breaks using a mechanism to be agreed with the user.
- Break overflowing content into continuation slides. Do not clip, discard text or keep shrinking it below an agreed readable minimum.
- Keep headings with related content and keep list items together where practical. Explain cases that cannot fit.
- Heading-to-slide rules are still pending. Earlier suggestions such as H1 section/H2 slide/H3 subheading or H1 new slide were proposals, not adopted requirements.

Do not equate a maximum slide count with permission to drop material. If limits are exceeded, explain the issue and let the user revise the input/settings.

## Images

Carry source images into the presentation at the corresponding position in the content flow. An image between related paragraphs stays associated with that position when arranging slides. Preserve aspect ratio, source order and captions where present; avoid automatic cropping by default.

Exact Word page coordinates are not promised. Inline images have a clear sequence; floating/wrapped images require an association/placement rule and visible review. Define what happens when an image and its related text need separate slides. Do not silently omit unsupported pictures or complex document elements.

Reuse an extracted image asset when it appears on multiple slides in the same presentation; avoid storing another copy per slide.

## Lean processing and storage

Store one saved presentation containing structured slide text, order/layout, the selected template and only the images used by those slides.

- The source DOCX is a temporary upload. Remove it after extraction/conversion succeeds and the resulting presentation content/images are durably saved. It is not a retained regeneration attachment.
- Expire failed/abandoned temporary uploads and conversion artefacts through bounded cleanup. Choose the expiry during implementation planning.
- No regeneration service, original-document archive, automatic duplicate decks or presentation version history is requested. To use a revised Word document, the user makes a fresh conversion. Replacement semantics require explicit review.
- Do not generate PPTX, PDF, server-rendered slide screenshots or thumbnail sets as a prerequisite to this feature. Browser-render the two templates for preview and presentation.
- Parse/extract once per upload, run conversion outside latency-sensitive Studio requests and keep concurrency bounded. Processing must not interrupt Programme/audio.
- Agree limits for upload/extracted size, image size/count, text length and slide count; measure CPU, peak memory, duration and final storage before making capacity promises.
- Clean unused extracted assets after failed/cancelled conversions or deletion/replacement, respecting saved presentation and current Live references. Never delete an image still needed by an on-air snapshot.

This handover does not select a conversion library, queue implementation or storage migration. Inspect existing facilities and reuse appropriate ones after implementation approval; no new service is assumed.

## Next discussion with the user

Studio Development should refine these decisions with the user before coding:

1. The two visual templates, showing the five layouts in each.
2. H1/H2/H3 mapping, paragraph/list grouping and explicit break mechanism.
3. Readable text sizes, overflow/continuation rules and supported list nesting.
4. Image placement, captions and floating-image limitations.
5. What the user can adjust during review and after saving; avoid expanding into a full PowerPoint editor.
6. Initial treatment of tables, headers/footers and other unsupported elements, with clear warnings and no silent omission.

Use representative DOCX examples to evaluate designs after rules are agreed. Do not ask the user to repeat the already settled scope, add an export button, retain the source for regeneration or create another top-level section.

## Acceptance boundary for later implementation

- Both templates support the agreed layouts on projector/output and Studio previews.
- Text, lists and images preserve ordering and agreed associations; no overflow/clipping or silent loss.
- Explicit breaks and continuation behaviour match the agreed rules.
- The saved presentation is available in its document group and changes Live only through the existing explicit action.
- No PPTX/PDF/export artefacts or permanent source DOCX remain; temporary cleanup is verified.
- Repeated slide/image use avoids unnecessary storage copies; deleting unused material cannot break Live output.
- Conversion resource measurements and concurrent-job behaviour are recorded separately from visual acceptance.

Product Direction & Engineering Coordination retains scope and cross-area engineering oversight. Studio Development owns the feature and template tuning; Release Integration receives only accepted implementation commits. No merge into the pending v1 release is implied by this design handover.
