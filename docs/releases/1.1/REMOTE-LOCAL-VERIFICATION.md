# CuePath Remote local verification

The Studio development checkout served the updated app on the existing `/companion` route. Browser checks used Chrome with disposable personal and paired output fixtures. Laravel feature tests exercised the application endpoints against a test database. Browser fixtures intercepted output commands and storage or Bible provider responses.

| Operator workflow | Before and after | Coverage |
| --- | --- | --- |
| Correct a speaker | Another cue was live. Saving the correction left it on air. A failed take retained the private preview. An explicit retry took the speaker and focused Live screen. Clearing the lower third preserved the background and ticker. | Chrome, 320px Light personal, 390px Dark and Aurora paired. Feature tests also covered correction while the original speaker was on air. |
| Correct a lyric or excerpt | Saving changed the selected entry. A revision conflict blocked an outdated correction. Sending required a separate action. | Laravel feature tests |
| Pause an announcement | Pause retained the ticker position. Resume continued playback. Stop addressed the current ticker. A replaced ticker rejected its old playback ID. | Chrome mobile viewports and Laravel feature tests |
| Upload a phone asset | A different cue stayed on air during a failed PDF transfer and a failed processing step. Retry reused the reservation. The operator previewed and explicitly sent page 2. A PNG also opened in an empty image group. | Chrome, 320px and 390px, simulated object storage and paired output. Database tests covered reservation, quota and tenant isolation. |
| Leave an upload running | The operator switched to Control during processing. Ready offered a preview. Changing the output revision required reviewing again before sending. | Chrome, 390px Dark, simulated paired output |
| Advance bilingual Scripture | A failed lookup offered Retry. A missing reading blocked the send. A matching pair retained the prepared column order and was sent only to the reviewed output. | Chrome, 320px and 390px paired, 1272×808 Studio preparation, fixture provider and Laravel feature tests |
| Read production status | Fresh Studio and stream observations, an older camera observation and absent recording telemetry produced distinct readings. Pair revocation paused controls. A changed operator required explicit review. | Chrome, 320px Dark and 390px Light/Aurora, keyboard and enlarged text. Feature tests covered operator isolation and observation timestamps. |
| Switch between Studio and Remote | The selected song slide and document page reopened in Studio. Remote return links carried the selected song, ticker group and Bible reference. | Local Chrome, fixture data |

The combined Remote, Bible, ticker, media, production status, picture delivery and streaming suites passed 83 tests with 1,083 assertions. The Vite production build completed in a temporary output directory. The additive prepared-Bible-editions migration ran locally.

Physical handset keyboards, object-storage transfers to a live bucket, sustained camera and recorder sessions, external streaming destinations, and actual TV, OBS or projector receivers remain unverified. Published CMS copy and production deployment were outside this local verification.
