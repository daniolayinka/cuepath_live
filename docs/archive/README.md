# Historical and paused work

Historical documents preserve previous decisions, observations and implementation context. They do not override [current product direction](../product/DIRECTION.md) or [branch ownership](../development/BRANCHES-AND-OWNERSHIP.md).

- [Earlier project documentation](2026-12-16/PREVIOUS-DOCS-README.md): preserved before the documentation entry point was restructured.
- [Original admin/content handover](2026-12-16/ADMIN-CONTENT-ORIGINAL-HANDOVER.md): earlier requirements and missing-feature inventory.
- [Version 1.1 release history](../releases/1.1/V1.1-RELEASE-HANDOFF-20261216.md): original branch names, evidence and recovery instructions.
- [Historical marketing captures](../marketing/archive/2026-12-16/README.md).
- [Paused Connect archive on connect-v1](https://github.com/daniolayinka/cuepath_live/tree/connect-v1/docs/features/connect): preserved source, specifications, manifests and restoration patches. This branch is excluded from supported release ancestry.

Connect is preserved for later reconsideration, not deleted. Do not copy its archive into version-1.1 or main. Existing database tables/data, ignored local references and named recovery stashes remain preserved; consult the release handover before recovering exact files. Never apply the mixed historical stash wholesale to an active release checkout.
