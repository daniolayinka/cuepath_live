# Product direction

Adopted 16 December 2026. Updated 18 December 2026. Owner: Product Direction & Engineering Coordination.

The public headline is “Your live production studio, right in your browser.”

The homepage supporting line is “Switch the camera. Mix the sound. Cue what’s next.” Omit the hero eyebrow and tagline.

Operators prepare in Preview and control audience output with Send Live. The projector has a dedicated display. CuePath provides a live output URL. Add it as a browser source in OBS or another production tool that accepts a browser source. Send Live controls what appears there. Keep the output link private.

## Free Bible and CuePath Studio

Free Bible covers the complete Scripture presentation flow. An operator can select an available translation, find and bookmark a passage, preview it, send it to the projector or output link, advance verses and clear the screen without payment. Offer every YouVersion translation available and authorised for CuePath's use, subject to its publisher agreement. Verify availability and permitted use before naming a translation publicly.

YouVersion content is free to end users and excluded from the church's subscription. Keep Scripture and its presentation features free of advertising, sponsorship and paid-plan promotions. Describe CuePath Studio in terms of its production tools.

CuePath Studio is the paid production plan. Its card opens with “Switch cameras, mix audio and bring graphics, captions and media on screen as the event unfolds.” Keep the homepage card brief, retain the price and action, and link “View plan details” to /pricing. Show projector display and the live output URL as shared capabilities. On Pricing, list entitled benefits in order: Live Inputs, Central audio control, Live graphics, Live Transcription, Media playback, Word to Slides, Song library, Phone companion and Shared Workspace for team collaboration. Put the actual storage allowance and supported formats beneath the benefits under Plan details. Preserve custom plan names and entitlements.

The plan covers all other production sections, including songs and lyrics, lower thirds, excerpts, ticker, media, documents, Live Inputs, central audio, transcription, companion and team production tools. Free users see static, labelled screenshots of those sections. Their controls are inactive. Provide one separate upgrade action and enforce the same access boundary on the server. Shared Preview and output controls remain available for free Bible presentation.

Public pricing, billing, onboarding, Studio access and administration should reflect the same plan boundary. The pricing correction preserves the existing subscription price and billing terms.

## Active scope

- Lower thirds, excerpts, Bible, songs, ticker, images, videos, slideshows and document presentation.
- Live Inputs: supported VDO.Ninja receiver links and camera/capture-card devices, supplying a background underneath graphics.
- Central audio management: Main sound-card/microphone selection, explicit Send Main to OBS, outgoing media controls, mute/gain and independent local monitoring.
- Word to Slides: DOCX conversion into editable native CuePath slides in Files, using two templates and the existing Preview/Send Live flow.
- Transcription from the intended audio input, independently of headphone listening.
- Workspaces, teams, accounts, billing, administration, editorial content, SEO, blog, FAQ and public website.

## Audio and output contract — confirmed 17 December 2026

- Connecting Main captures the explicitly selected device locally. Sending Main to OBS is a separate action, off by default; monitoring or transcription does not imply sending.
- Exactly one local monitor is selected: Off, Main, Preview or Live media. Monitoring is independent of outgoing mute/gain, is never republished and is heard only through the Studio tab. Output-device selection applies to local monitoring where supported.
- Sending media Live carries its enabled source audio to OBS. VDO.Ninja source audio is supported; camera/capture-card audio requires an explicitly selected audio device, with no default microphone fallback. Picture changes must not replace Main.
- OBS receives enabled committed media audio and explicitly sent Main, subject to outgoing channel/master controls and the existing Main ducking policy. Projector output remains silent, including YouTube and Main.
- Stopping Main delivery or cleaning up transcription must not stop shared local Main capture. Main can be monitored or transcribed without ever being sent to OBS.

See the [latest audio decision and evidence](../features/studio/LIVE-INPUTS-V1.1-IMPLEMENTATION-LOG.md). Monitoring checks local sound; audience reception still requires testing the output on another system.

## Paused and excluded

Connect Communities, Meetings, participation, contributor queues, private cues, Community Feed and self-free return routing are paused. Preserve their source and restoration patches on connect-v1; never merge that branch into the supported release.

Built-in Programme recording and direct streaming are outside current scope. Users can use OBS and their chosen distribution/meeting platforms. Native Windows/macOS/Android/iOS packaging is not the current delivery plan.

## Word to Slides and release status

[Word to Slides](../features/studio/WORD-TO-SLIDES-HANDOVER.md) is implemented by Studio Development: native editable slides, two templates, source images and structured headings/lists, without PowerPoint download, permanent source retention or regeneration. On 17 December 2026 the user explicitly authorised reconciling, merging and pushing the Studio work to `version-1.1` for release preparation. Source reconciliation includes Studio handoff `fa6fd3d` at `version-1.1` checkpoint `f406fba`; final combined validation is pending. This authorisation does not establish final release acceptance, a `main` merge or production deployment. Real output, device, provider and sustained-session checks remain explicit gates. Release Integration records the final tested commit and remaining gaps.

## Decisions and verification

This Product chat coordinates ideation, scope, cross-area engineering and acceptance. Implementation begins only after the intended change is authorised. Report material changes in workflow, architecture, service cost or feature scope before adopting them.

Application tests and generated-media provider proofs do not establish physical capture-card, phone, OBS/projector, cross-device or sustained-session acceptance. Record actual evidence and remaining gaps in the relevant release folder.

See [branch ownership](../development/BRANCHES-AND-OWNERSHIP.md) and [release process](../releases/README.md).
