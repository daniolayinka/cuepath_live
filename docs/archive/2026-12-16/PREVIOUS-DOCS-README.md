> Historical reference preserved on 16 December 2026. Current product and ownership rules are in [the documentation index](../../README.md). Statements about missing features or branch state describe an earlier baseline.

# CuePath — From cue to screen

A live presentation studio for customer workspaces. Laravel 13, Vue 3, Inertia 3, Tailwind 4 and Laravel Reverb. The operator prepares content separately from a persisted live snapshot. The output page is a transparent 1920 × 1080 HTML canvas suitable for an OBS Browser Source.

## Run locally

PHP 8.4.1+ (required by the locked production dependencies), Composer, Node 22 and npm are required. Use Herd’s PHP and Composer commands for local development.

```sh
composer install
cp .env.example .env
php artisan key:generate
# Create the MySQL database configured in .env before running migrations.
php artisan migrate
php artisan storage:link
npm ci
npm run build
php artisan reverb:start --host=127.0.0.1 --port=8087
```

For a fresh installation, set REVERB_APP_KEY and REVERB_APP_SECRET to distinct randomly generated values in .env before starting Reverb. Generate each value with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. Set APP_URL to the address serving the app and REVERB_ALLOWED_ORIGINS to that hostname. These values are configured locally and are not committed.

The existing development checkout is served by Herd at https://cuepath.test. New clones should use their own local URL. Customers can create an account with email or with Google when OAuth is configured. Seeding does not create a default account. When updating an existing installation, preserve its `.env`, database and uploaded files.

Alternatively, use `php artisan serve` and set APP_URL to that address. For frontend development, run `npm run dev` in another terminal. Reverb runs in a separate process. If the server is temporarily unavailable, the output synchronises through a two-second state check and returns to WebSockets when available.

Local development uses MySQL. The active database is `cuepath`; automated MySQL tests use the separate `cuepath_test` database. SQLite remains available for isolated fast tests. Never run tests against the application database.

## Operate

1. Choose Lower thirds, Excerpts or Songs.
2. Create or select a library item. The template, wording, format, colours and logo update Preview only.
3. Save the group, name list, excerpt list or song to reuse it. Saving does not publish it.
4. Click Send to Live. The next item fades over the outgoing item, keeping the graphic visible throughout. Sending identical content again leaves it in place. The default duration is 300 ms, adjustable under Branding & transitions.
5. Clear Live fades out the current item and makes the output transparent.

Lower-third groups have a saved list of names and titles with a shared design, using templates with or without a logo. Excerpt groups have saved text and attributions with a shared fullscreen, left-half, right-half or lower-quarter design. Click a saved entry to prepare it in Preview, then Send to Live.

Songs use one lyrics box. A blank line starts a new slide; single line breaks stay within the slide. The first slide contains the song title and optional author/artist. Lyric slides show lyrics without repeating the title or artist. Click a slide to prepare it, then Send to Live. Song designs support fullscreen and lower quarter. Lyrics are entered by the operator; no external song catalogue is bundled.

The Bible tab reads NIV, NKJV and NLT through API.Bible. Configure `API_BIBLE_REST=https://rest.api.bible` and `API_BIBLE_KEY` on the server, then refresh Laravel's configuration cache. No credentials or translation texts are bundled. Your API account must enable the requested translations.

Choose a translation, book and chapter, then click a verse to prepare it. Shift-click selects a range; Ctrl/Cmd-click adds or removes individual verses. Long selections split into slides at verse boundaries. Choose a slide, check Preview and Send to Live. Scripture is read-only and is validated against the source again when published. Designs support fullscreen, left half, right half and lower quarter. Translation notices remain visible, provider view tracking runs when scripture is displayed, and API responses are cached for 12 hours to reduce requests.

Branding defaults apply to new items. Editing or deleting a saved item never changes its already-published snapshot. Only one item can be live at a time. Reduced motion makes changes instant.

## Connect OBS

Choose OBS output link in the operator screen. In OBS: Sources → + → Browser. Paste the output URL, set Width 1920 and Height 1080, and retain the default transparent custom CSS. Keep this source above your camera source. The URL stays the same while content changes and survives restarts. The live item is restored on refresh.

The output URL is a bearer link: anyone with it can view the live graphic, but cannot edit the studio. Regenerating the link invalidates the old HTTP endpoints, clears connected old outputs and requires replacing the URL in OBS. The URL does not appear in public broadcast payloads.

## Production deployment

The public website uses `cuepathlive.com`; the customer application uses `app.cuepathlive.com`, subject to DNS and hosting setup. Enable `CUSTOMER_SEPARATE_HOSTS` after both hosts are configured, and set `APP_URL` to the application address. The repository does not provision hosting or publish that address. A Laravel-capable VPS can host the app; Cloudways requires its Laravel/PHP application setup and provider confirmation of the Reverb process and WebSocket proxy configuration.

- Serve `public/` over HTTPS. Set APP_ENV=production, APP_DEBUG=false and APP_URL to the domain. Set SESSION_SECURE_COOKIE=true.
- Configure a dedicated MySQL database; run `php artisan migrate --force`. Preserve the APP_KEY between releases.
- Keep storage/app/public on persistent storage; run storage:link. Back up both database and logo files.
- Set BROADCAST_CONNECTION=reverb, a unique REVERB_APP_ID, KEY and SECRET, REVERB_HOST to the public domain, REVERB_PORT=443 and REVERB_SCHEME=https.
- Bind Reverb privately using REVERB_SERVER_HOST=127.0.0.1 and REVERB_SERVER_PORT=8087. Set REVERB_ALLOWED_ORIGINS to your site hostname (comma separated, without schemes).
- Proxy `/app` and `/apps` to the private Reverb port with HTTP/1.1, Upgrade/Connection headers and appropriate timeouts. Do not expose the private port publicly. On managed hosting, arrange the required proxy configuration with the hosting provider.
- Run `php artisan reverb:start` as a persistent supervised process. Restart it after configuration or code changes. Broadcasting is synchronous and does not require a queue worker for this version; failed broadcasts do not discard committed live state.
- Disable Varnish/page caching for this Cloudways application. The operator pages and `/output/*` must receive current session and live state data.
- Deploy assets with npm ci / npm run build, then `php artisan optimize`. Keep access private until the first owner has been created.

## Validation

`php artisan test --compact` covers first-owner setup, authentication, validation, uploads, snapshot isolation, name/excerpt groups, song slide parsing, data-preserving upgrades, layouts, branding, clearing and token revocation. Tests run additive migrations against SQLite in memory.

The Playwright flows use a separate test SQLite database and local test server. They check WebSocket delivery, Preview isolation, name/excerpt groups, song slides, layouts, transparent output, refresh restoration, fade preferences, frame opacity, stable controls, identical-content publishing, link regeneration and mobile layout. They do not connect to a running OBS instance. All browser test accounts and fixtures are for the isolated test database only.

```sh
# Create an empty /tmp/cuepath-e2e.sqlite if it does not exist.
# Run studio.spec.js first on a new test database to create its test owner.
DB_DATABASE=/tmp/cuepath-e2e.sqlite APP_URL=http://127.0.0.1:8097 php artisan migrate
DB_DATABASE=/tmp/cuepath-e2e.sqlite CACHE_STORE=database CACHE_PREFIX=graphics_browser_tests_ APP_URL=http://127.0.0.1:8097 php artisan serve --host=127.0.0.1 --port=8097 --no-reload
# Keep Reverb running; in another terminal:
npx playwright test studio.spec.js
npm run test:e2e
```

Playwright uses an installed Chrome by default. It may be configured for Playwright Chromium on CI. Browser screenshots and traces are excluded from Git.

## Feature planning

[CuePath Connect](https://github.com/daniolayinka/cuepath_live/tree/connect-v1/docs/features/connect) documents the planned browser-based feature for Communities, Meetings and the Community Feed. These product names are adopted. The pack covers the single stable Community Feed into the studio, implementation proposals, unresolved engineering gaps, monitoring and acceptance gates; it is not a claim that Connect is implemented or deployed.
