# Release integration and approval

Owner: Release Integration. Active integration branch: version-1.1. Final accepted releases merge into main.

An integrated Git branch, an approved release and a deployed application are separate states. Only explicitly accepted release commits move to main; deploy that exact approved commit through the agreed environment process. This documentation restructure does not merge main or deploy anything.

## Production pull checks and incident response

When the user requests independent QA, include its findings for the specified candidate and scope. Otherwise use the normal owner and integration checks. Follow the [on-demand usage testing workflow](../development/BRANCHES-AND-OWNERSHIP.md#on-demand-usage-testing).

Before deployment, Release Integration records the last working production release and its commit, and names the person authorised to approve rollback. Until the user explicitly delegates authority, obtain the user's approval before rolling back or redeploying to production.

Deploy the tracked `public/build` directory from the approved commit, including its manifest. Run Vite during release preparation. A second build on the VPS can change manifest identifiers when dependency paths differ between checkouts. Verify the deployed artifact with `git diff --exit-code HEAD -- public/build` and check that the public entry and its referenced assets load.

After every production pull, Release Integration verifies the commit running in production against the approved commit and checks the affected user flows there. Report which flows work, which failed, the observed user impact and any checks still pending.

Release Integration coordinates each incident and owns build and deployment faults. Route feature fixes to Studio, Admin or Website on their existing branches, with the affected flow and evidence. Release Integration validates the fix, then confirms recovery by checking the deployed commit and repeating the affected flows in production before closing the incident.

## Version 1.1

[Integration and recovery handover](1.1/V1.1-RELEASE-HANDOFF-20261216.md) contains the original commit groups, SQLite/MySQL/JS/build results, provider evidence and preserved local-work recovery instructions. Read its later status updates together with the dated original checkpoint.

Outstanding release acceptance includes actual capture-card/phone/OBS/projector and second-system behaviour, sustained synchronisation/capacity and production provider/configuration/additive-migration review. Passing generated-media proofs does not close these gates.

The release owner checks source ownership, Connect exclusion, tests, final manifest/assets, configuration and migration requirements, rollback/recovery and actual target environment. Record known failures and limits without labelling them verified. Cache only appropriate reusable data; do not make live commands, device ownership or access checks stale.

[Branch and chat responsibilities](../development/BRANCHES-AND-OWNERSHIP.md) define the full workflow. Future release names, branch creation, main acceptance and deployment require the appropriate user instruction.
