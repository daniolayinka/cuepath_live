# CuePath documentation

Current direction and ownership, adopted 16 December 2026; updated 17 December 2026. CuePath is a browser-based presentation and production Studio. Central audio, Live Inputs and native Word-to-Slides remain active; Connect is paused. Studio monitoring is local, OBS receives explicitly enabled outgoing audio, and projector output is silent. Recording and direct streaming are outside current scope.

## Start here

| Guide | Purpose |
| --- | --- |
| [Product direction](product/DIRECTION.md) | Retained features, paused work and scope decisions. |
| [Branches and chat ownership](development/BRANCHES-AND-OWNERSHIP.md) | Who changes what, where they work and how releases reach main. |
| [Studio](features/studio/README.md) | Graphics, media, Word-to-Slides, Live Inputs, audio, transcription and output. |
| [Administration](features/admin/README.md) | Accounts, plans, content management and reporting. |
| [Website and marketing](features/website/README.md) | Public pages, published content, brand and screenshots. |
| [Releases](releases/README.md) | Acceptance, integration evidence and production boundaries. |
| [Archives](archive/README.md) | Historical material and paused Connect preservation. |
| [Cache strategy](cache/CACHE-STRATEGY.md) | Cache design and historical inspection evidence; verify runtime state before changes. |
| [Brand guidelines](BRAND-GUIDELINES.md) | Project visual identity. |

## Documentation rules

Product direction and branch ownership take precedence over historical implementation proposals. Feature guides describe supported scope and link to evidence; release folders hold dated results, manifests and recovery instructions. Never rewrite old commit IDs or historical branch names as if the records were created today. Mark superseded material and link to the current guide.

Local reference documents, captures and proofs may exist without being tracked release files. Do not bulk-stage them. Connect archive source stays on connect-v1 and must not enter Studio release ancestry. Framework instructions in AGENTS.md remain instructions, not product specifications.
