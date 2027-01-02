# Present a PowerPoint deck from CuePath

**Status** — Proposed for a future release. Release date and playback technology are open.

**Product goal** — “Upload your .pptx to CuePath and share the slides without losing anything.” A presenter should be able to bring the deck they rehearsed, open it in Studio and give the same talk with the same clicks. The current PDF-based upload preserves static pages. This proposal covers playback of the original presentation, including events that happen while a slide is on screen.

## Presenter flow

1. In **Files**, create a group or choose **Add item** in an existing group. Choose **PowerPoint presentation** and upload the original `.pptx`.
2. CuePath checks the deck and identifies anything it cannot reproduce, down to the slide and element where possible. For example, if slide 6 links to a video that requires sign-in, the presenter can replace the link with embedded media and upload the revised deck.
3. In private Preview, rehearse the deck with the same controls used on air. **Next** reveals the next build (such as one bullet) or advances to the next slide when the builds are complete. The presenter can step back or jump directly to a slide. Speaker notes stay in the presenter view.
4. Choose **Send Live** to put the selected slide on air. Subsequent builds, transitions and media cues follow the presenter. Projector and OBS output show the audience view. Enabled recording and streaming capture the same programme picture and sound. Rehearsing another slide in private Preview does not advance the live deck.

## What a release must demonstrate

| PowerPoint behaviour | Acceptance check |
| --- | --- |
| Slide appearance | Compare text wrapping, fonts, images, charts, layering and aspect ratio against the same deck in PowerPoint. Flag substitutions that change the result. |
| Builds and transitions | Replay a sequence with click-to-reveal bullets, an object triggered by a click, simultaneous effects, a delayed effect and a timed slide advance. Check order, timing and the result of stepping back or jumping. |
| Embedded audio and video | Exercise click-to-play and automatic starts. Verify picture and sound together on audience output, with one copy of the audio. Check what happens when the presenter leaves and revisits the slide. |
| Presenter privacy | Open speaker notes and rehearse a different slide while one is live. Verify that the projector, OBS feed, recording and stream carry only the intended audience content. |
| Compatibility feedback | Try a missing font, an unavailable linked video and an unsupported effect. Verify that Studio explains the impact before the presenter goes live and lets them return to Files. |

## Release decision

Evaluate candidate playback engines against the same reference decks on supported browsers and outputs. Record which behaviours match PowerPoint and which require a warning. Use those results to set the supported feature list and upload guidance. “Without losing anything” is the product ambition. Customer-facing release copy should name the behaviours demonstrated in testing.
