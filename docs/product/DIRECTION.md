# Product direction

Adopted 16 December 2026. Owner: Product Direction & Engineering Coordination.

CuePath remains browser-based. Its value is preparing and presenting content, graphics and media with reliable Preview, explicit Send Live and clean projector/OBS output.

## Active scope

- Lower thirds, excerpts, Bible, songs, ticker, images, videos, slideshows and document presentation.
- Live Inputs: supported VDO.Ninja receiver links and camera/capture-card devices, supplying a background underneath graphics.
- Central audio management: Main sound-card/microphone selection, Programme and clip controls, mute/gain and independent local Listen.
- Transcription from the intended audio input, independently of headphone listening.
- Workspaces, teams, accounts, billing, administration, editorial content, SEO, blog, FAQ and public website.

Picture changes must not silently replace the selected Main audio input. Camera/remote picture audio is excluded by default. Transcription cleanup must not stop shared Main capture. Existing clip ducking and routing behaviour must be changed through a reviewed decision, not inferred from Connect being paused.

## Paused and excluded

Connect Communities, Meetings, participation, contributor queues, private cues, Community Feed and self-free return routing are paused. Preserve their source and restoration patches on connect-v1; never merge that branch into the supported release.

Built-in Programme recording and direct streaming are outside current scope. Users can use OBS and their chosen distribution/meeting platforms. [Word to Slides](../features/studio/WORD-TO-SLIDES-HANDOVER.md) is assigned to Studio Development for template ideation: convert DOCX into CuePath slides using two templates, without PowerPoint download, permanent source retention or regeneration. It is not yet implemented or authorised for coding and is separate from pending v1 acceptance. Native Windows/macOS/Android/iOS packaging is not the current delivery plan.

## Decisions and verification

This Product chat coordinates ideation, scope, cross-area engineering and acceptance. Implementation begins only after the intended change is authorised. Report material changes in workflow, architecture, service cost or feature scope before adopting them.

Application tests and generated-media provider proofs do not establish physical capture-card, phone, OBS/projector, cross-device or sustained-session acceptance. Record actual evidence and remaining gaps in the relevant release folder.

See [branch ownership](../development/BRANCHES-AND-OWNERSHIP.md) and [release process](../releases/README.md).
