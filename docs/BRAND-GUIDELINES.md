# CuePath brand colours

The shared CSS source of truth is [`resources/css/brand-tokens.css`](../resources/css/brand-tokens.css). It is imported by the frontend and embedded in the initial HTML so loading states use the same palette before JavaScript starts.

| Colour | Value | Token | Use |
| --- | --- | --- | --- |
| Navy | #0F2B6A | `--cuepath-navy` | Main brand surfaces, navigation, dark sections |
| Lime | #9BB202 | `--cuepath-lime` | Primary actions, active indicators, accents |
| Periwinkle | #8791C7 | `--cuepath-periwinkle` | Secondary brand sections, controls and focus indicators |

Use white on navy and black on lime, periwinkle and light surfaces. Black and white support legibility; they do not replace the three main brand colours. Secondary borders, muted copy, hover states and pale surfaces may use the shared token-derived tints. Error feedback may use its semantic token; provider logos retain their own colours.

Do not substitute charcoal/near-black for navy backgrounds, or add approximate alternatives such as #101216, #10204D or #A6BB16 to a page's CSS. A reference website can inform layout, but must not override this palette. New and redesigned pages must consume the shared tokens rather than defining another palette locally.

Keep existing logo artwork and working-app screenshots intact. Their original pixels are not page colour tokens. Keep CuePath Display headings and brand lettering. Preserve the studio's Light/Dark/Aurora theme and audience-output colours when changing marketing-page styling.

The current landing and authentication implementations use these tokens. Future changes should verify browser-computed colours, contrast, mobile layout and the initial loading state.


## Responsive typography

Use the shared `--cuepath-type-*` tokens in `resources/css/brand-typography.css`. The 60px display size is a large-desktop ceiling: main landing headings render at approximately 60px at 1460px, 49px at 1140px, 36px at 768px and 30px at 390px. Do not keep the large-screen size at narrower widths or add mobile overrides that enlarge it again.

Other page titles cap at 48px, section headings at 42px, form headings at 34px and card headings at 20px. Supporting introductions cap at 20px. Keep article body text at 16–17px and normal UI copy at readable sizes. Do not change screenshot pixels or audience presentation typography to adjust the public site.


## Product demonstration surface

The product-demo section and its pinned screenshot stage use the user-approved `--cuepath-surface-demo` (#F1F2F9). Keep both surfaces identical through the scroll sequence. This is a supporting surface, not a replacement for the three brand colours. Crossfade screenshots using opacity only, preserve their aspect ratio, and switch without animation for reduced-motion users.

## Public display typography

Use the locally hosted faces registered in `resources/css/brand-typography.css`. Pair `--cuepath-font-display` with `--cuepath-weight-hero` (700) for hero headlines and wordmarks, `--cuepath-weight-heading` (600) for major page and section headings, and `--cuepath-weight-secondary` (500) for short supporting headings such as workflow steps and plan names. Use normal tracking at 500 and 600 and the existing fluid size scale. Keep body copy, buttons, form labels and audience output on their established type styles.

## Studio feature glyphs

Use [the outline vectors](../resources/art/glyphs/outline) at rest and [the solid vectors](../resources/art/glyphs/solid) for selected controls and standalone marketing marks. Each standalone SVG exports the brand artwork on a 24-unit grid. Navy carries the silhouette, with lime accents on six motifs. Excerpts, Songs and Ticker use navy alone.

In Vue, use `<CuePathGlyph name="song" variant="solid" :size="24" />`. The component renders the same geometry in the surrounding text colour. Add the boolean `brand` prop for standalone solid marks on light surfaces. On dark, lime or low-contrast backgrounds, keep the default monochrome treatment. The bar, play triangle and bookmark retain their shape through negative space. It defaults to outline at 24 px. Retain a visible label or an accessible name on the parent control and keep its focus indicator. Use 16 px in demo controls and 17 px in the Studio rail.

| Studio feature | Glyph key |
| --- | --- |
| Lower thirds | `lower_third` |
| Excerpts | `excerpt` |
| Songs | `song` |
| Bible | `bible` |
| Transcription | `transcribe` |
| Incoming live video | `live_input` |
| Ticker | `ticker` |
| Saved video | `video` |
| Documents and slides | `file` |

Use dedicated action symbols for playback, microphone setup, mute and camera pairing. Use the CuePath logo for the product itself.
