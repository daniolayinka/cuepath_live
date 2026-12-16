> This document includes a dated cache/branch inspection. Historical branch tables are not the current branch map; use [Branch ownership](../development/BRANCHES-AND-OWNERSHIP.md) and [release evidence](../releases/README.md).

# CuePath cache and Redis strategy

Reviewed: 11 December 2026, Africa/Lagos. Status: proposed strategy, based on source review and limited public HTTP probes. This document does not change application configuration, Redis, Cloudways or Cloudflare.

## Decision

Caching is partially implemented. Redis connections exist in configuration, but Redis is not the active cache, session or queue driver in this local checkout. There is no verified, deployed end-to-end cache strategy yet.

Adopt the following sequence:

1. Use the application database for shared operational cache, sessions and queues initially. Keep authorisation, subscriptions, billing and campaign delivery records authoritative in the database.
2. Use Cloudflare for verified public static files. Bypass HTML, Inertia responses, authenticated routes, signed links and tracking endpoints.
3. Introduce Redis explicitly for rebuildable read data after implementing store selection, invalidation and outage handling. Keep authentication challenges, rate limits and locks out of an evicting read-cache service.
4. Consider Redis sessions, queues and operational locks later, only with appropriate service isolation, capacity, persistence and recovery tests. Public HTML edge caching is a separate later project.

The database-first production profile below is a recommendation, not a finding about the current production configuration. A single-server file cache can work locally, but it should not become an accidental coordination dependency across releases, workers or additional servers.

## Branch review

All local branches and their fetched `origin` references were reviewed without switching branches. `git fetch --all` completed during this review.

| Branch | Local and origin commit | Relationship | Cache findings |
| --- | --- | --- | --- |
| `main` | `ed9cd1ea52b7c5b76c5fb9db4405507af8a41851` | Older baseline | Redis configuration, R2 URL cache and output protection exist. Bible cache uses the older api.bible integration. No `CustomerSecurityHeaders` middleware file. |
| `product-v1` | `1c1f9ec7e648e4da2c6360b4c48f7c907b45e78e` | Six commits ahead of `main` | Public-domain AO Lab Bible cache and customer security middleware are in the newer baseline. |
| `version-1.1` | `1c1f9ec7e648e4da2c6360b4c48f7c907b45e78e` | Same committed baseline as `product-v1` | Same committed cache implementation. |
| `admin-v1` | `1c1f9ec7e648e4da2c6360b4c48f7c907b45e78e` | Same committed baseline as the other two newer branches | Admin/CMS/campaign additions inspected below are local working-tree changes, not part of this commit or its origin reference. |

`origin/HEAD` points to `main`; it is not an additional project branch. No other local or fetched origin branches were present. This review does not establish which commit is deployed.

`config/cache.php`, `config/database.php`, `config/queue.php` and `config/session.php` are identical across the four committed branches and unchanged in the working tree. `app/R2MediaStorage.php` and `app/Http/Middleware/OutputHeaders.php` also match across those branches. Application behaviour still differs because other code and the local environment differ.

Do not merge the older Bible integration back into the newer branches as a cache optimisation. Its provider, licensing rules and cache namespace differ.

## Current state and evidence

### Local runtime

The installed application is Laravel 13.44.1 on local PHP 8.5.3. Effective configuration was checked with `php artisan config:show` for the four driver values below.

| Setting | Observed locally | Consequence |
| --- | --- | --- |
| `cache.default` | `file` | Unqualified `Cache` calls use local filesystem storage. |
| `session.driver` | `file` | Sessions depend on this server's filesystem. |
| `queue.default` | `sync` | Default-dispatched jobs run synchronously. |
| `campaigns.queue_connection` | `database` | Campaign and follow-up jobs use the database queue explicitly; they still need a worker. |
| `REDIS_CLIENT` | `phpredis` | The local CLI Redis extension is not loaded. Verify both CLI and PHP-FPM before enabling this driver on a host. |
| Redis connection defaults | `default` database 0; `cache` database 1 | Both use the same configured endpoint. They are logical separation, not separate memory or failure domains. |
| Session lifetime | 120 minutes by configuration default | Separate from the eight-hour staff verification window in local admin code. |
| Reverb scaling | Disabled by default | Redis-based Reverb scaling is not established by having Redis connection settings. |

The repository already includes migrations for `sessions`, `cache`, `cache_locks`, `jobs` and `failed_jobs`. Their existence in source does not prove that all target environments have applied them. Never use `migrate:fresh` for this work.

### Existing application cache and coordination

| Area | Existing behaviour | Strategy implication |
| --- | --- | --- |
| Bible content | Newer branches use `bible:ao:v1:` keys and cache public-domain chapter API data for six months. The older `main` integration caches api.bible data for 14 days. | Preserve provider/version boundaries and licence checks. Cached data must not imply access to licensed translations. |
| R2 playback | Signed URLs are cached for ten hours; generated URLs expire after twelve hours. Upload URLs expire after fifteen minutes. Playback requests specify `private, max-age=3600`. | URL cache entries contain access capabilities. Keep them out of shared HTTP caches and address the existing revocation window separately. |
| PowerPoint conversion | A default-cache lock lasts 120 seconds. The conversion subprocess has a 90-second timeout, followed by PDF inspection with a 15-second timeout. | Shared locks are a resource control. Measure total lock-held work before changing timeouts or concurrency. |
| Account creation/management | Default-cache locks protect first-owner and local admin account-management operations. | Cache deletion or store changes can remove coordination while work is running. |
| Staff email verification | Local admin code caches a challenge for ten minutes and uses a consumption lock; verified staff access lasts eight hours within a valid login session. | Do not treat challenges as disposable read cache. A cache change may invalidate outstanding codes. |
| Rate limiting | Uses the default cache unless separately configured. | Losing limiter keys changes abuse protection. |
| Campaign/follow-up jobs | Local additions use recipient/message and per-contact locks lasting 120 seconds; campaign job timeout is 60 seconds and both job types declare one try. | Cache availability affects duplicate-send protection. Persistent delivery records remain essential. |
| Marketing automation/scheduler | Local additions use rule locks and scheduled overlap protection. | All participating processes must share the same operational store and namespace. |
| Email operations health | Scheduler/worker heartbeats use cache, with fifteen-minute retention and a shorter freshness assessment. | A cache clear can make a healthy worker appear unknown; process liveness is not proof of successful delivery. |

Source anchors: [cache configuration](../../config/cache.php), [Redis connections](../../config/database.php), [queue configuration](../../config/queue.php), [sessions](../../config/session.php), [Bible API](../../app/BibleApi.php), [R2 storage](../../app/R2MediaStorage.php), [document conversion](../../app/Http/Controllers/DocumentController.php), [staff verification](../../app/Http/Controllers/AdminVerificationController.php), [campaign jobs](../../app/Jobs/SendCampaignRecipient.php), [follow-up jobs](../../app/Jobs/SendSubscriptionFollowup.php), [scheduler](../../routes/console.php), [email health](../../app/EmailOperations.php).

### HTTP and deployment observations

The local `CustomerSecurityHeaders` middleware marks `public.*` routes `no-store`, and authenticated/private routes `no-store, private`. Output/projector and several JSON/tracking controllers also prevent storage. The sitemap controller's revalidation header is overwritten by the public-route middleware, so its effective local policy is currently `no-store`.

Public pages are not presently a stateless HTML surface: the root Blade template includes a CSRF token, Inertia shared props include user/plan state, and customer-journey middleware uses visitor/session state. Caching whole pages could expose personalised state or skip origin-side journey measurements. See [root template](../../resources/views/app.blade.php), [shared props](../../app/Http/Middleware/HandleInertiaRequests.php), [journey tracking](../../app/Http/Middleware/RecordCustomerJourney.php) and [security middleware](../../app/Http/Middleware/CustomerSecurityHeaders.php).

Unauthenticated public HEAD probes on the review date returned:

| URL | Status | Relevant headers |
| --- | --- | --- |
| `https://cuepathlive.com/` | 200 | `server: cloudflare`; `CF-Cache-Status: DYNAMIC`; `Cache-Control: no-cache, private`; `Vary: Accept-Encoding, X-Inertia`; `Age: 0` |
| `https://app.cuepathlive.com/admin` | 404 | `server: cloudflare`; `CF-Cache-Status: DYNAMIC`; `Cache-Control: no-cache, private`; `Age: 0` |
| `https://cuepathlive.com/brand/cuepath-color.svg` | 302 | Redirect to the corresponding app hostname; `CF-Cache-Status: BYPASS`; `Cache-Control: no-cache, private` |

These are limited observations, not a cache audit of every route. The live admin 404 and header differences mean local admin behaviour must not be assumed deployed. The brand probe did not demonstrate a cacheable static-file 200 or a subsequent HIT. Identify the actual asset hostname and redirects before writing edge rules.

Not verified: Cloudflare dashboard rules/Workers, zone plan, origin bypass access, Cloudways Redis service/version/policy, PHP-FPM extensions, Varnish state, production environment values, worker settings, Redis memory/persistence, or authenticated production responses. No account-level access was available for this review.

## Storage responsibilities

| Layer | Responsibility | Initial policy |
| --- | --- | --- |
| SQL database | Users, roles, workspace ownership, entitlements, billing ledger, consent, content revisions/publication, campaign delivery state | Authoritative; durable backups and normal transactional rules. |
| Database cache | OTP challenges, rate limits, locks, scheduler mutexes, operational heartbeats; existing read values until separated | Shared across web/CLI/workers; target keys rather than clearing the store. |
| Database sessions | Login and CSRF session state | Shared; host-scoped secure cookie; normal session expiry. |
| Database queues | Campaigns and other background jobs | Explicit workers; persisted queue and failed-job monitoring. |
| Redis read cache, future | Rebuildable published data and external API reads | Explicit store selection; bounded size/TTL; bypass on cache outage; no operational state. |
| Cloudflare edge | Public, verified static assets | Cache only the allowlist below. |
| Browser HTTP cache | Immutable public assets and explicitly private media behaviour | No shared storage of sensitive application responses. |
| Browser local storage | Operator preferences, workspace drafts and unsaved transcript recovery | Separate lifecycle from HTTP/Redis cache; preserve pending work and verify account isolation. |
| Reverb | Live event distribution | Independent service; enable Redis scaling only when multiple Reverb instances require it. |

Redis logical databases and prefixes prevent some naming collisions, but do not isolate eviction, service restarts or overall memory exhaustion. An evicting service should hold rebuildable data only. A future service holding jobs, sessions or locks needs a deliberate non-eviction policy and capacity response; `noeviction` rejects writes at capacity rather than providing unlimited safety. See [Redis eviction policies](https://redis.io/docs/latest/develop/reference/eviction/).

If Cloudways Redis is shared with other applications, inspect their use first. Do not change its global eviction or persistence policy for CuePath without considering those applications. Separate Redis instances/services are the preferred boundary between disposable cache and operational state.

## Environment strategy

### Phase 1: shared operational storage

Proposed production settings using configuration keys that already exist:

```dotenv
CACHE_STORE=database
CACHE_PREFIX=cuepath:production:cache:
SESSION_DRIVER=database
SESSION_COOKIE=cuepath_production_session
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SESSION_LIFETIME=120
QUEUE_CONNECTION=database
CAMPAIGN_QUEUE_CONNECTION=database
```

Use the application's existing SQL connection. Leave `SESSION_CONNECTION` unset when the default SQL connection is intended. Do not reuse a Redis connection name there while using database sessions. Verify the required tables and permissions before a coordinated cutover.

Keep session cookies host-only unless a separately reviewed authentication flow requires broader sharing; the current public-to-app journey uses signed handoff links. Use different cookie names, database/storage boundaries and prefixes for local, staging and production. These values must agree across every process in the same environment. A prefix alone is not a backup or access boundary.

This profile does not extend the normal login idle timeout to eight hours. The agreed eight-hour staff verification period and ten-minute email code remain distinct policies. Session-driver migration may require sign-in again.

### Phase 2: Redis for reads

Keep the phase-1 drivers. Configure the existing Redis connection with the host's actual endpoint, credentials, TLS requirements and allocated database numbers. Verify `phpredis` in both CLI and FPM; do not add a dependency or switch client silently.

Existing relevant environment keys are `REDIS_CLIENT`, `REDIS_URL`, `REDIS_HOST`, `REDIS_PORT`, `REDIS_USERNAME`, `REDIS_PASSWORD`, `REDIS_DB`, `REDIS_CACHE_DB`, `REDIS_PREFIX` and `REDIS_CACHE_CONNECTION`. Use an environment-specific prefix such as `cuepath:production:redis:`. Review `REDIS_URL` as well as individual fields so it cannot silently select an unintended endpoint/database. Do not publish connection secrets in this document or logs.

Implement explicit use of the Redis store for selected read caches. Merely setting `CACHE_STORE=redis` would also move unqualified locks, verification codes and rate limits, so it is not the phase-2 implementation. Current Bible/R2 calls need this separation before selectively adopting Redis. Add a central read-cache policy using existing application conventions; no new environment variable for that policy exists yet.

On a read-cache exception, log a sanitised operational event and load from the authoritative source with bounded timeouts/concurrency. Protect against cache-miss stampedes with a shared lock where appropriate, TTL jitter for bulk-created entries, and controlled warm-up. An upstream Bible outage should produce the defined unavailable response unless a separately approved stale-content policy applies. Never silently bypass licence or workspace checks.

Do not fail operational locks or rate limits over to per-process `array` or local file storage. The configured database/array failover store is not a distributed-lock continuity strategy. Operational storage failure should block the affected action safely and alert, rather than permit uncontrolled sends or conversions.

### Phase 3: optional operational Redis

Only proceed if measured database load justifies it and the host provides the required isolation. Define separate connections/stores for read cache, operational locks, sessions and queues as necessary; current configuration only supplies `default` and `cache` Redis connections on the same endpoint. Logical database numbers alone do not meet the isolation requirement.

Before migration, verify memory headroom, non-eviction behaviour, restricted network/ACL access, persistence and restore behaviour, and how lost queued work is reconciled against SQL delivery records. Redis persistence mode and its loss window must be explicit; it is not automatically a durable job ledger. Test restart and outage behaviour. See [Redis persistence](https://redis.io/docs/latest/operate/oss_and_stack/management/persistence/).

Keep campaigns on the database queue until a separate queue cutover is approved and drained. Do not mix queue migration into an ordinary read-cache deployment.

## Cache keys, TTLs and invalidation

The proposed TTLs below are initial engineering targets, not measured requirements or implemented changes. Prefer simple explicit keys/versioning over driver-dependent cache tags. Include environment, schema/provider version and relevant content/workspace identifiers; never include raw email addresses, passwords, API keys or signed tokens in key names/logs.

| Data | Existing TTL | Proposed policy | Invalidation |
| --- | --- | --- | --- |
| Published page/SEO snapshot | No shared read cache identified in local CMS | Redis read data, 60 seconds initially; published fields only | After committed publication, unpublication, restore or SEO update; include publication generation. |
| FAQs by placement | No shared read cache identified | Redis read data, 60 seconds | Invalidate affected placement on publish, reorder, edit or removal. |
| Blog post/list | No shared read cache identified | Post/list data, 60 seconds; pagination/filter included in list key | Invalidate post, affected lists, old/new slug and sitemap generation after commit. |
| Sitemap data | No shared read cache identified | Data only, up to 300 seconds once invalidation exists; HTTP remains bypass | Invalidate on publish/unpublish/slug/SEO changes. |
| Public plan display | No shared read cache identified | Optional 60-second display cache | Price/version changes invalidate display data; checkout always resolves current authoritative terms. |
| AO Lab public-domain Bible chapters | Six months | Retain provider/translation/path versioning; explicit Redis read store | Targeted namespace/schema change, provider corrections and licence-policy changes. |
| R2 playback URL | Ten hours cached; URL valid twelve hours | Retain current behaviour until client renewal is built/tested; evaluate ten-minute cache and fifteen-minute URL later | Object/version or signing configuration change; access revocation remains limited by issued URL expiry. |
| Admin aggregate counts | No shared aggregate cache established | Optional 30 seconds, marked with an “as of” time | Refresh/invalidate on relevant changes; never use for permissions or billing decisions. |
| Roles, suspension, subscription/seat checks | Database decisions | Do not introduce long-lived shared decision caches | Read current DB state; ensure revocation is visible on the next authorised request. |
| Live output, companion control, transcript status | Private/live responses | No shared HTTP response cache | Event state and authenticated origin requests remain current. |
| OTP, rate limits, locks, heartbeat | Existing short TTLs | Keep operational store and purpose-specific expiry | Consume/release normally; never blanket-invalidate for deployment. |

For future content caches, use a publication generation that is durable or collision-resistant. A Redis-only counter that resets after eviction can make an old namespace current again. Bump/invalidate after database commit, including publish, unpublish and revision restore; draft save must not replace a published snapshot. Invalidate both the former and new slug, redirects, listing pages, FAQ placements and sitemap as applicable. Add tests for a read racing a publication so stale data cannot refill the current key after invalidation.

Cache values must contain only the reusable read model. Do not cache an Inertia response containing `auth`, plan/seat state, session/CSRF values, private previews or customer journey identifiers.

R2's current URL key hashes object path, update time and disk configuration. Future keys should explicitly identify the workspace/asset/object version and signing-generation version, while still checking authorisation before looking up or returning a URL. A previously issued signed R2 URL can remain usable until expiry despite account suspension. Clearing Laravel or Cloudflare caches does not revoke that capability. URL-shortening work must include renewal during long playback, seek/range requests, projector/OBS operation and retry recovery.

## Cloudflare and origin HTTP policy

### Cache eligibility

| Surface | Edge policy | Proposed origin/browser policy |
| --- | --- | --- |
| Verified Vite files under `/build/assets/` with content-hashed names | Eligible only for actual static-file responses | `public, max-age=31536000, immutable` for successful versioned assets. |
| Verified public `/brand/`, `/fonts/` and explicitly approved marketing assets | Eligible after checking actual host, MIME and response | Unversioned files: browser 300 seconds, edge up to 3600 seconds initially. Purge changed URLs. Prefer versioned names. |
| Public HTML, blog, pricing, FAQ, sitemap and robots | Bypass initially | Preserve current dynamic policy; public-route middleware currently uses `no-store`. |
| Entire app hostname apart from verified public static exceptions | Bypass | Dynamic sensitive responses `no-store, private`; preserve necessary `Vary` headers. |
| `/content-media/*` | Bypass initially | Current controller checks a published reference on each access and returns `no-store`. Edge caching would weaken unpublish revocation. |
| Private R2 media, upload URLs, previews, downloads and media redirects | Bypass | Keep authorised origin access and explicit private policy; never treat a media extension as proof of public access. |
| Email open/click/media, unsubscribe/preferences, journey handoff/arrival | Bypass | `no-store, private`; tokens and signatures must reach the origin intact. |
| Webhooks, billing actions, API mutations, login/verification and broadcasts | Bypass | No-store; do not cache authentication errors, redirects or payment results. |

Do not cache errors or redirects under the static allowlist. A missing `.js` or image URL must not turn a dynamic application fallback or login redirect into cached “static” content. Verify Nginx/static routing and response MIME; status 200 alone is not sufficient. Keep cache eligibility constrained to known asset directories and file types.

Cloudflare normally honours private/no-store policies, but rule overrides can change that. Do not enable global Cache Everything, ignore origin cache-control, remove `Set-Cookie` to force a HIT, or discard token/signature query parameters. See [default behaviour](https://developers.cloudflare.com/cache/concepts/default-cache-behavior/) and [HEAD/Set-Cookie behaviour](https://developers.cloudflare.com/cache/concepts/cache-behavior/).

### Dashboard configuration order

Apply this as a reviewed rule design, not an account change made by this review:

1. Identify the actual proxied hostnames, redirects, asset paths, legacy Page Rules, Cache Rules, Cache Response Rules and Workers. Keep staging/local hosts separate. Confirm that Cloudways Varnish, if enabled, has equivalent dynamic exclusions.
2. Allow caching only for successful, verified public static assets on the identified hosts. Preserve the full URL/query cache key initially. Use origin TTLs; a deliberate static-only edge TTL may be applied without overriding private/error responses.
3. Add later bypass rules for all other requests on CuePath hosts, unsafe methods and private/token routes. Add bypass for `Authorization` and Inertia requests. Session-cookie requests to dynamic routes must bypass; genuinely public static bytes may remain reusable for signed-in users after verification.
4. Ensure the final protective rules win conflicting eligibility settings. Cloudflare uses the last matching Cache Rule for conflicting settings. Audit Workers separately because they can alter caching independently. See [rule order](https://developers.cloudflare.com/cache/how-to/cache-rules/order/) and [Workers interaction](https://developers.cloudflare.com/cache/interaction-cloudflare-products/workers-cache-rules/).
5. Test actual GET responses from more than one client/session before enabling traffic. Repeat after rule changes. Store a sanitised export of effective rules through the deployment process, without tokens or credentials.

Private route coverage must include app root/studio, `/admin`, `/admin/*`, auth/login/register/reset/verification, `/billing*`, team, companion, join, output/projector, API/Bible responses, `/broadcasting/auth`, `/webhooks/*`, `/mail/*`, `/campaign-entry/*`, email preferences/settings, `/start/*`, `/journey/*` and health endpoints. The default non-static bypass is the protection against omitted or newly added routes; this list is an audit aid, not the sole boundary.

Do not solve Inertia HTML/JSON collisions with an assumed `Vary` implementation at the edge. Both representations bypass in this strategy. Any future HTML edge cache requires removing per-session rendering, preserving representation and partial-response boundaries, and redesigning journey analytics so edge hits do not silently remove visits from the funnel.

### Purging and assets

For immutable assets, deploy new filenames and retain the old release's assets long enough for open studio sessions, lazy-loaded modules and rollback. Do not delete old hashed bundles immediately after a build/deploy. Browser caches cannot be reliably recalled with an edge purge.

Purge only changed unversioned public URLs, including the actual serving hostname and relevant query/custom-key variants. Keep Cloudflare API credentials scoped to the required zone and purge permission, managed in deployment secrets. Implement retry/alerting for any future publication-triggered purge. Invalidate origin read caches first, then purge any enabled downstream caches so they cannot refill from stale origin data. See [purging cache-key resources](https://developers.cloudflare.com/cache/how-to/purge-cache/purge-cache-key/).

No HTML purge integration is required for the initial bypass policy. If Cloudways Varnish is active, verify bypass and targeted purge there too; do not assume a Cloudflare purge clears Varnish or Laravel.

## Browser storage and unsaved work

The current frontend also persists workspace state, transcription preferences, paragraph drafts and a transcript outbox in `localStorage`. Workspace and outbox keys include a user identity; theme preferences are shared on the browser origin. These stores are not invalidated by Redis or Cloudflare purges, and HTTP `no-store` does not prevent application JavaScript from persisting data.

Treat unsaved text as recovery data rather than disposable cache. Do not use `localStorage.clear()` as deployment troubleshooting or sign-out cleanup. Preserve pending text until acknowledged by the server or explicitly exported/discarded by the user. Make quota/blocked-storage errors visible without losing the in-memory draft. Verify account switching, workspace membership changes and the existing suffix-based browser-key migration so one person's recovered state cannot be adopted by another account on a shared computer. Keep schema-version migrations narrow and retain recoverable old data until migration succeeds.

No service-worker response cache was identified in the reviewed frontend/public source. Do not add offline HTML/API caching as part of Redis adoption. Any later offline feature needs a separate storage, revocation and sign-out policy.

Sources: [workspace persistence](../../resources/js/lib/workspace.js), [browser-key migration](../../resources/js/lib/browser-storage.js), [paragraph buffer](../../resources/js/lib/paragraph-buffer.js), [transcript outbox](../../resources/js/lib/transcript-outbox.js).

## Cloudways worker and deployment runbook

### Workers and scheduler

Use Cloudways' Supervisor UI to manage workers, as requested. Initial campaign worker intent:

| Field | Proposed value |
| --- | --- |
| Application/Artisan path | The actual CuePath release path |
| Connection driver | `database` |
| Queue | `campaigns` |
| Processes | 1 initially; raise only after resource and duplicate-send tests |
| Timeout | 60 seconds |
| Maximum tries | 1; preserve the jobs' own one-try safety policy |
| Sleep | 3 seconds |
| Environment | Production settings matching web and scheduler |

The corresponding worker intent is `php artisan queue:work database --queue=campaigns --timeout=60 --tries=1 --sleep=3`. The configured database `retry_after` is 90 seconds; keep it greater than worker/job timeout and validate termination behaviour. Do not automatically retry `outcome_unknown` provider sends without reconciling provider/database evidence.

Cloudways documents its Supervisor UI with a Redis example. Confirm its actual UI accepts the database connection and passes the intended options; if it restricts the driver, resolve the worker launch method with the host rather than silently moving critical state to Redis. The example's Predis installation is not a reason to add it to this PhpRedis-configured project. See [Cloudways Supervisor configuration](https://support.cloudways.com/en/articles/5127434-how-to-configure-laravel-supervisord-on-cloudways) and [Laravel queue timeouts](https://laravel.com/docs/13.x/queues#job-expirations-and-timeouts).

Provide a separate default-queue worker if jobs are dispatched there after changing `QUEUE_CONNECTION`. Supervisor is not the scheduler: configure one minute-based `php artisan schedule:run` cron per intended scheduler instance, using the same environment/store. Verify overlap guards and heartbeat. Do not start test workers against real campaign queues during cache verification.

Keep Reverb running as its own supervised process. Only enable Redis Reverb scaling when required; assign an environment-specific `REVERB_SCALING_CHANNEL` rather than sharing the default `reverb` channel across applications. Verify private-channel authorisation and live output after changes.

### Deployment and store migration

1. Record effective cache/session/queue connections, prefixes, cookies, worker configuration and Cloudflare rules. Confirm backup/recovery for authoritative data. Check required tables through normal migration status; apply only reviewed additive migrations if needed.
2. For a store or namespace change, pause affected marketing schedules and sensitive mutations, drain or safely stop workers, and complete active conversions/sends. Do not allow old and new processes to acquire different locks for the same work. A rolling split between file/database/Redis locks is unsafe.
3. Deploy a coherent release and environment to web, CLI, workers and scheduler. Build assets and retain previous hashed bundles. Warm only bounded public/read data; never warm by triggering customer sends or payment mutations.
4. Rebuild configuration/routes/views with the usual Laravel deployment commands (`config:cache`, `route:cache`, `view:cache`) after configuration is correct. Restart workers through the Cloudways UI so they load the new release/settings. Verify FPM/OPcache reload through the host's normal release procedure.
5. Test private bypass, session/CSRF behaviour, locks, queue health and live output before resuming automation. Reissue email challenges if their old store is no longer used. Check staff access still follows the chosen verification policy.
6. Roll back code, configuration and asset manifest together if acceptance fails. Retain and reconcile outstanding queues/delivery state; switching a driver back does not move queued jobs. Coordinate session/store rollback to avoid two competing session or lock populations.

Do not use `cache:clear`, `Cache::flush()`, `optimize:clear`, Redis `FLUSHDB`/`FLUSHALL`, or Cloudflare Purge Everything as routine deployment steps. Default-cache deletion affects security/coordination state as well as reads. Laravel documents that a cache flush does not respect the configured prefix. Use purpose-specific invalidation; see [Laravel cache removal](https://laravel.com/docs/13.x/cache#removing-items-from-the-cache).

When a cache prefix/store changes, a `queue:restart` marker written to the new store may be invisible to workers still reading the old one. Use the controlled Supervisor restart described above, allowing in-flight work to finish or reconciling interrupted sends before retrying. Do not “fix” missing worker health by blindly clearing caches.

## Acceptance and monitoring

The following evidence is required before describing the strategy as implemented:

| Check | Required result |
| --- | --- |
| Environment configuration | CLI, FPM, scheduler and workers use the intended shared stores/prefixes; PHP Redis extension and actual endpoint verified if enabled. |
| Cloudflare static assets | Repeated real GETs produce expected MISS/HIT behaviour on an actual static-file 200; correct MIME/TTL; updated filenames load. HEAD probes alone are insufficient. |
| Dynamic and private bypass | No edge HIT for signed-in studio/admin, Inertia, previews, billing, output, handoffs or signed tracking routes. No personalised response reused across users. |
| Workspace isolation | Account A cannot retrieve Account B's data/media through a shared key or URL lookup. Revocation takes effect on the next app request; issued R2 expiry limitation is recorded. |
| Session and OTP | Login/CSRF works across processes; codes expire and are single-use; resend/rate limits persist; eight-hour staff verification remains separate from login expiry. |
| Content lifecycle | Publish, edit, unpublish, restore and slug changes update post, list, SEO, FAQs, redirects and sitemap without stale refill or draft leakage. |
| Email and journey tracking | Opens/clicks/arrivals reach the app, signatures validate, consent changes are current, and duplicate callbacks/sends remain idempotent. Do not claim confirmed human opens from pixel requests alone. |
| Media and live use | Long playback, seeking/range, projector/OBS, WebSocket reconnect and polling fallback work through deploy/restart/expiry scenarios. |
| Browser recovery | Unsaved text survives reload/deploy; acknowledged items leave the outbox; storage errors are visible; account switching and key migration do not expose another account's state. |
| Concurrency and restart | Two workers cannot send the same guarded delivery; conversion lock holds for total work; scheduler overlap prevention survives normal releases. |
| Failure behaviour | Read-cache outage falls back within bounded load; operational-store failure does not bypass guards; Redis restart/eviction recovery is tested before operational Redis adoption. |
| Rollback | Old asset URLs remain available; pending jobs, session changes and lock populations have a documented recovery path. |

Monitor Redis memory/RSS, hit/miss rate for read caches, evictions, rejected writes, errors and latency. Initial capacity alert targets are 70% warning and 85% critical of the agreed memory budget; tune against real workload and host headroom. Any eviction from a future operational Redis service is an incident. Budget persistence/replication buffers separately from dataset memory.

For SQL operational storage, monitor cache/lock/session table growth, expired-record cleanup, contention and latency. Any cleanup must delete only expired records and must not release active guards. Monitor oldest queued-job age, failed/uncertain sends, provider latency, heartbeat freshness and campaign progress. For Cloudflare, track cacheability/HIT rates for the static allowlist rather than chasing whole-site HIT rate. Logs and metrics must redact email addresses, cookies, signed URLs and API keys.

## Work remaining, in order

| Priority | Work | Status after this review |
| --- | --- | --- |
| P0 | Confirm Cloudways effective drivers, tables, FPM/CLI configuration, workers/scheduler and Varnish state | Pending host verification. |
| P0 | Configure/test the shared database operational profile with a coordinated cutover | Proposed; not applied. |
| P0 | Audit Cloudflare rules/Workers; enforce dynamic bypass and validate static asset delivery/retention | Proposed; only three public HEAD observations captured. |
| P1 | Separate read caches from default operational cache; enable Redis reads with outage handling and versioned keys | Requires application implementation and tests. |
| P1 | Add transactional CMS/FAQ/SEO/blog invalidation, bounded warm-up and relevant targeted purge | Requires implementation where caches are introduced. |
| P1 | Review R2 signed-URL revocation/refresh policy without disrupting live playback | Requires product decision and implementation/testing. |
| P1 | Add cache/store/queue monitoring and deployment/rollback acceptance evidence | Pending implementation and host verification. |
| P2 | Evaluate isolated operational Redis and multi-instance Reverb scaling | Conditional on measured need and host capability. |
| P2 | Evaluate stateless public HTML caching and edge-compatible journey tracking | Separate design; keep bypass until completed. |

No runtime, database, worker, Cloudflare or Redis changes were made for this document. Existing unrelated working-tree changes were preserved. A documentation review does not substitute for the acceptance checks above.

## Repository references

Paths below are relative to this document in `docs/cache/`:

- [Cache stores](../../config/cache.php), [Redis connections](../../config/database.php), [queues](../../config/queue.php), [sessions](../../config/session.php), [Reverb](../../config/reverb.php).
- [Bible API](../../app/BibleApi.php), [R2 storage](../../app/R2MediaStorage.php), [document conversion](../../app/Http/Controllers/DocumentController.php).
- [HTTP security](../../app/Http/Middleware/CustomerSecurityHeaders.php), [output headers](../../app/Http/Middleware/OutputHeaders.php), [root template](../../resources/views/app.blade.php), [shared props](../../app/Http/Middleware/HandleInertiaRequests.php).
- [Public content](../../app/PublicContent.php), [content mutations](../../app/Http/Controllers/AdminContentController.php), [editorial media](../../app/Http/Controllers/EditorialMediaController.php), [public blog/SEO](../../app/Http/Controllers/PublicBlogController.php).
- [Campaign jobs](../../app/Jobs/SendCampaignRecipient.php), [follow-up jobs](../../app/Jobs/SendSubscriptionFollowup.php), [campaign configuration](../../config/campaigns.php), [scheduler](../../routes/console.php), [email health](../../app/EmailOperations.php), [staff verification](../../app/Http/Controllers/AdminVerificationController.php).

External references are linked beside the decisions they support. They describe platform capabilities, not verified account settings.
