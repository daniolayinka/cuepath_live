# CuePath frontend requirements

- Do not code while a request is still in the ideation stage.
- Never run `migrate:fresh`.
- Before styling a page, read `css/brand-tokens.css` and `../docs/BRAND-GUIDELINES.md`.
- Use the shared brand tokens: navy `--cuepath-navy` (#0F2B6A), lime `--cuepath-lime` (#9BB202), and periwinkle `--cuepath-periwinkle` (#8791C7). Use white or black for primary text with sufficient contrast.
- Navy, lime and periwinkle must remain the prominent brand colours. Do not make black/charcoal the dominant marketing background or introduce approximate replacement colours. Reuse token-derived secondary tints; do not create a competing local palette.
- Keep CuePath Display for brand lettering and major headings. Preserve original brand assets and actual working-app screenshots; do not recolour them to simulate a theme.
- Apply the same tokens to public pages, authentication screens and loading states. Verify rendered colours and fonts in the browser, including mobile layouts, before reporting completion.
- The product-demo section and its sticky stage use the explicitly approved pale surface `--cuepath-surface-demo` (#F1F2F9), rather than a solid periwinkle background. Keep screenshot transitions opacity-only, respect reduced motion and retain native scrolling and keyboard tabs.

- Public-page typography must use the fluid scale in `css/brand-typography.css`. A desktop size is a maximum, not a fixed size across breakpoints. When changing a heading size, check desktop, laptop, tablet and phone sizes; remove conflicting breakpoint rules that restore larger text. Main landing headings may reach 60px only on large desktops; use smaller shared page/section/form tokens elsewhere. Preserve readable body copy and form controls.
