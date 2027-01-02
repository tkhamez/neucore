# Changelog

- [3.0.0](#300)
- [2.0.0](#200)
- [1.0.0](#100)

## 3.7.1

2 Jan 2027

- **New** Added `NEUCORE_TOKEN_ENCRYPTION_ENABLED` to control encryption of new tokens independently
  of the key. Set it to `0` while decrypting to prevent new tokens from being encrypted.
- **New** Added `decrypt` argument to `encrypt-tokens` command.
- **Fix**: The `encrypt-tokens` command counted empty ESI token fields as already encrypted.
  Empty fields (access and/or refresh token) are now counted and reported separately.
- **Fix** Fixed a type in the output schema of the service tool.

## 3.7.0

30 Dec 2026

- **Breaking Change**: Dropped PHP 8.1 support, the minimum required version is now 8.2.0.
- **New**: Added OpenAPI 3.1 interface description file at `/application-api-3.1.yml` for the app API.
- **Improvement**: Unused schemas have been removed from the OpenAPI specification for the app API.
- **Fix**: Fixed output schema for the MCP tools `get_member_tracking`, `get_service_accounts` and `get_player`.
- Updated backend dependencies

## 3.6.0

30 Dec 2026

**New**

- *Security*: ESI tokens (character access and refresh tokens as well as the mail token) are now
  stored encrypted in the database if the new environment variable `NEUCORE_TOKEN_ENCRYPTION_KEY`
  is set (base64-encoded, 32 byte key, see [Install.md](doc/Install.md), section Security).
  Tokens stored before encryption was enabled keep working and are encrypted the next time they are
  updated. If the variable is not set, tokens continue to be stored unencrypted.
- New console command `encrypt-tokens` to encrypt all existing plain text ESI tokens in the database
  (including the mail token). Requires `NEUCORE_TOKEN_ENCRYPTION_KEY` to be set; already encrypted
  tokens are skipped, so the command can be executed multiple times.
- For plugins, the new `themes.css` file has been added, with a minimal light and dark theme with
  the same colours and fonts that Neucore uses.
- New app API endpoint `GET /api/app/v1/group/{id}`: Returns a single group with all properties.

**Breaking Changes**

- App API and MCP tools: All endpoints and tools with group data now return only `id` and `name` for
  each group instead of the full group data, so `description`, `visibility`, `autoAccept`, `isDefault`
  and `isAutoManaged` were removed. All these properties were already optional. Use the new endpoint
  `GET /api/app/v1/group/{id}` if you really need that data.
- MCP: `esi_request` now always contains the result of ESI under the key `body`; previously, the key 
  `result` was used for scalar values, while all other values were returned at the top level.
- MCP: `find_players` and `find_characters` are now paginated (cursor-based).
  The tools no longer return a flat list of results; instead, each call returns `items` and `nextCursor`.
- MCP: The six documentation tools (`doc_esi`, `doc_esi_rate_limits`, `doc_esi_pagination`,
  `doc_esi_assets`, `doc_sde`, `doc_global_rate_limits`) have been replaced by a single tool
  `get_documentation` to avoid confusing agents. Call it without a `topic` for an overview of all
  documentation topics, or with a `topic` key for the full documentation of that topic.
  The documentation resources (`neucore://doc/*`) are unchanged.

**Improvements**

- MCP: All tools now describe the output schema.
- Accessibility has been improved, with a focus on keyboard navigation, screen readers, structure and contrast - 
  but there's still more work to be done on this; see [accessibility-analysis.md](doc/accessibility-analysis.md).
- The “Player accounts ...” lists on the “User Administration” page are now paginated.
- Search results for players, characters, corporations and alliances are now limited to a maximum of 800 entries.
- The "Update Characters" and "Update Services" buttons now have different icons.
- Failed app requests are no longer included in the statistics.
- MCP server: The documentation has been updated to cover the new SDE and the `/universe/`
  endpoints that were removed from ESI.

**Fixes**

- MCP: `find_players` and `find_characters` now escape LIKE wildcards in the search term
  (`%`, `_` and `\` are treated literally).
- `generate-eve-api-files` now includes public ESI paths from all supported
  compatibility dates in `esi-paths-public.php`, so the app API rejects public endpoints even
  when apps select an older `X-Compatibility-Date`.
- API responses now send `Cache-Control: no-store` for the frontend API
  (`/api/user/*`), so session-bound JSON responses cannot end up in browser or shared caches.
  The user ESI proxy (`/api/user/esi/request`) keeps its own ESI cache headers. For the app API
  (`/api/app/*`), only the token endpoints `GET /api/app/v1/esi/access-token/{characterId}` and
  `GET /api/app/v1/esi/eve-login/{name}/token-data` send `no-store`; all other app API responses
  may be cached.
- Added missing ID placeholders to generated EVE API files (rate limits and public paths). 
- *Security*: Measures to protect against timing attacks have been added.

**Development**

- Frontend: Added missing `key` attributes to all `v-for` lists for correct DOM reuse when lists change.
- Switched back to `shentao/vue-multiselect`, from `@suadelabs/vue3-multiselect`
- Changed LIKE escaping to always work with the `NO_BACKSLASH_ESCAPES` SQL mode: the escape character
  is now `!` instead of `\`, which is not affected by this SQL mode.
- The `generate-eve-api-files` command now issues a warning if there are missing placeholders that need to be replaced.
- Updated dependencies

## 3.5.0

17 Dec 2026

**New**

- New app endpoint `GET /api/app/v1/service-accounts/{characterId}` (new role `app-services`): 
  returns the service accounts of active plugins for the player account of a character.
- API: Added `playerId` to the `ServiceAccount` schema.
- New: Plugins have now access to service plugin accounts from players (updated `tkhamez/neucore-plugin` to 6.4.0).
- New MCP tool `get_rate_limits`: reports the remaining Neucore API rate limit quota and the
  reset countdown for the app-level limit, the IP-level limit and the effective (strictest) limit.
- MCP: All tools now carry capability annotations. `esi_request` is marked as not read-only,
  potentially destructive and open-world (it interacts with the external ESI API); all other
  tools are marked as read-only and idempotent within the Neucore world.
- MCP: New app roles for the MCP server tools: `app-mcp-chars`, `app-mcp-groups`, `app-mcp-services`,
  `app-mcp-tracking` and `app-mcp-esi-proxy`. The MCP server now only lists (and allows to call)
  the tools that the app's roles permit (see [MCP-Server.md](doc/MCP-Server.md)). Tools without an 
  additional role only require `app-mcp`. A database migration assigns all new MCP roles to existing 
  apps that have the `app-mcp` role, so existing integrations keep working unchanged.

**Breaking Changes**

- *Security*: Markdown attributes are now restricted to: title, target, rel, width, height, 
  colspan, rowspan, start, dir, lang, class, id.
- MCP: Tool responses no longer use the `{success, statusCode, body, headers}` envelope.
  Tools now return the data directly, and failures are reported as MCP tool errors with a
  message (previously: a `success: false` result with an error message).
- MCP: `esi_request` no longer includes ESI response headers in the result. Instead:
  - The total page count from the `X-Pages` header is added to the result as the `x-pages` key
    (offset-based pagination). Cursor-based pagination tokens (`before`/`after`) are already
    part of the ESI response body.
  - HTTP error responses (status code >= 400) fail as a tool error with the message
    "ESI error (STATUS): body". If ESI returns a `Retry-After` header, the wait time is
    appended to the message.
  - If a request is blocked by Neucore's ESI rate limit pre-checks, the tool error message
    contains the wait time (... Retry after N seconds.).

**Improvements**

- MCP server: optimised tool registration
- App Admin "Add all groups to app": An error message will now be displayed when the rate limit has been reached.
- Member Tracking: The search field of the member table now has a button to clear the search. It is
  shown in all browsers; the native clear button of search fields is only rendered by Chromium-based
  browsers.

**Fixes**

- Readded missing redirect parameter to login links from Markdown.
- ESI page: routes that exist for both GET and POST can now be selected (the multiselect
  tracked by the shared path, so selecting the second variant cleared the selection); clearing
  the route selection no longer breaks the page.

**Development**

- Added frontend tests for all API calls to the backend.
- Added a thin, Promise-based adapter module for the generated API client.
- Replaced auto-generated JavaScript API client with auto-generated TypeScript client.
- `markdown-toc` is no longer installed globally in the Docker Node.js image and was added to dev-dependencies
- MCP: `PlayerTools` has been divided into `CharacterTools`, `GroupTools`, `AffiliationTools`, and `ServiceTools`.
- Updated dependencies

## 3.4.0 

21 Nov 2026

New
- The storage for the API rate limit counters is now explicitly configured with the new
  `NEUCORE_RATE_LIMIT_STORAGE` environment variable and supports Memcached now (see also 
  [.env.dist](backend/.env.dist)).
  Memcached uses atomic updates and is the recommended choice. APCu is the default. 
  Previously the storage was selected automatically: APCu if available, database otherwise. 
  For backward compatibility, the database will still be used for storage if APCu has been configured 
  but is not available.
- Memcached: Reduced the timeouts and made them configurable with `NEUCORE_MEMCACHED_CONNECT_TIMEOUT` 
  and `NEUCORE_MEMCACHED_POLL_TIMEOUT`, see [.env.dist](backend/.env.dist) for more information.
- All outgoing HTTP requests (ESI proxy, EVE API, SSO) are now bounded by timeouts:
  `NEUCORE_HTTP_CONNECT_TIMEOUT` (default 5 s) for establishing the connection and
  `NEUCORE_HTTP_TIMEOUT` (default 30 s) for the whole request. Previously a request
  to an unresponsive endpoint could stall indefinitely.
- ESI header cache: Memcached failures are now logged instead of failing silently.

Improvements
- The navigation menu entry "Generate password" has been renamed to "Setup password login".
  It now only opens a dialogue. The password is generated with a button inside the dialogue.
- The length of the generated password is now randomly determined within certain limits.
- Removed custom colours from the Swagger UI (URL `/api`).
- The application now loads significantly less data when starting up (code splitting, tree-shake). This means 
  shorter loading times and faster access to the application. Additional sections are only loaded when needed.
- Changed the browser compatibility check.

Fix
- The MCP tools `get_groups` and `get_group_members` now respect the groups assigned to the app, 
  which were ignored before.
- Added missing ESI error and rate limit checks to the MCP ESI tool.
- Fixed 5xx responses not being retried for ESI requests made through the EVE API
  library and for SSO requests. The ESI proxy was already retrying them.
- Fixed IP address collisions and double limits in the IP rate limit key.
- Fixed the mail token being stored again on every access, although it had not changed.
- Fixed the dotted underline of links touching the text without any visible gap in
  some browsers (e.g. Chrome) at larger font sizes: the underline is now drawn with
  an explicit font-size-relative offset, so the gap between text and dotted line is
  consistent at all font sizes.

Security
- Fix: SSRF (Server-side request forgery) / ESI token exfiltration:
  Apps with the `app-esi-proxy` role could be used to extract ESI access tokens.
- DNS rebinding protection: Requests without a Host header are now rejected with a 403 response when
  allowed hosts are configured.
- Outgoing HTTP requests no longer follow redirects. None of the endpoints used
  (ESI proxy, EVE API, SSO) are expected to redirect, so a redirect indicates a
  hijacked endpoint or a misconfigured proxy and is now handled by the caller as a
  normal response.
- ESI proxy: All query parameters will now be validated and properly encoded
  (only relevant if they contain invalid values).
- The redirect parameter of the login flow is now validated before being stored in the session.
- Improved/fixed nginx configuration example
- Added a minimum release age for packages from Composer and npm.
- The `X-Frame-Options` header is now set to `DENY` instead of `sameorigin` to match the
  CSP `frame-ancestors 'none'` directive (for Browsers that do not support `frame-ancestors`).
- Removed the `sandbox` directive from the CSP. It only restricted browser APIs that the application
  does not use, while it had to allow everything the application does use. The required `allow-scripts` +
  `allow-same-origin` combination is escapable by design and produced console warnings.
- Updated the `Permissions-Policy` header features.

Development
- The frontend is now built with Vite instead of Vue CLI (Webpack). [#42][i42]
- The frontend development server now runs on port 5173 (Vite's default) instead
  of port 3000.
- The frontend environment variables have been renamed from `VUE_APP_*` to `VITE_*`
  (Vite's default prefix).
- The generated JavaScript API client (`neucore-js-client`) is now ESM-native: it ships
  its `src/` directory directly and the obsolete Babel build step was removed.
- Converted frontend tooling to ESM
- "debounce" from Lodash was replaced with a local implementation and Lodash was removed.
- Fixed the Member Data -> ESI page failing to load the list of ESI paths in the
  development environment: the `esi-paths-*.json` files are now fetched same-origin
  and the Vite dev server proxies the requests to the backend.
- The development server now serves /dist/* paths from the public directory, so that 
  paths to images that use the URL of the production asset in Markdown (customisations 
  stored in the database) are also loaded in the development environment.
- Exposed the Docker service ports only on localhost instead of all interfaces in the compose.yaml example.
- Updated dependencies

[i42]: https://github.com/tkhamez/neucore/issues/42

## 3.3.0

8 Nov 2026

New
- Plugins can now be reached from external pages while the session cookie uses SameSite=Strict.
  Add request names to the `redirectRequestNames` entry in `plugin.yml` (see [Plugins](doc/Plugins.md))

Fix
- The environment variable `NEUCORE_SESSION_SAME_SITE` has been added to control the `SameSite` setting of the
  session cookie. The default setting is "Strict", but it can be changed to "Lax" if a plugin requires it.

Development
- Docker Java container removed; Java installed in the Node container instead
- Fixed permission problems in dist-docker.sh

## 3.2.0

1 Nov 2026

New
- Apps can now be assigned access groups. Apps to which corporations and/or access groups
  have been added can now only access data from players who have at least one character in one of
  those corporations, who are a member of one of those access groups or who have applied to one of
  those access groups (regardless of the application status). This applies to all API endpoints for
  character and player data, as well as to MCP tools.
- The text for service plugins now supports Markdown, such as for links.

Change
- The password of a service account is now hidden by default on the service plugin page and can be
  shown or hidden with a button.

Security
- Changed the OAuth login in a way that allows the session cookie to use SameSite=Strict.

Maintenance
- Database schema: Removed deprecated widths from integer columns.
- Updated rds-combined-ca-bundle.pem
- Updated dependencies
- Removed or replaced unused or unmaintained frontend dependencies

## 3.1.0

21 Okt 2026

- New: Apps to which corporations have been added can now only access data from players 
  who have at least one character in one of those corporations. This applies to all API 
  endpoints for character and player data, as well as to MCP tools.
- MCP server improvements
- Docker: Important PHP security update

## 3.0.1

29 Sep 2026

- Added global DNS rebinding protection (see `NEUCORE_ALLOWED_HOSTS`)
- Fixed "Invalid Host header" for the MCP server
- Fixed search functions (spaces were encoded twice)

## 3.0.0

27 Sep 2026

**New**

- **[MCP server](doc/MCP-Server.md)** for AI assistants with tools for retrieving data from
  Neucore and ESI
- **Theme changes**
  - The themes have been removed; now there is only a dark mode and a light mode.
    They were fun, but the added value doesn't justify the higher maintenance costs.
    It also simplifies the planned switch from Webpack to Vite.
  - The default colour mode now matches the system colour scheme.
  - The manually selected mode is now saved (client side).
- Added support for MariaDB 12.3 and MySQL 9.7

**Breaking Changes**

- Fixed a typo in a schema: `PlayerWithCharcterId` is now `PlayerWithCharacterId`
- Dropped support for MariaDb 10.5, the minimum required version is now 10.11
- Renamed `web/dist/theme.js` to `web/dist/custom.js` (source location `frontend/public/custom.js`)

**Fixes**

- The function for determining the client's IP address has been corrected and improved.
- Fixed stuck spinner on player modal close by guarding callbacks against nulled state and 
  settling the superagent loading counter on error/abort
- ESI: Fixed handling of "character not found" errors (they changed a bit)

**Other Changes**

- Added more security related HTTP headers (`Referrer-Policy`, `Cross-Origin-*`, `Permissions-Policy`)
  to the Docker image, development environment and installation instructions
- The `install.sh` and `dist.sh` scripts have been removed; only the Docker development environment
  is now supported.
- Dev Env: `user: ${UID}` has been removed from the default Compose file. Instead, the
  user `www-data` is now a member of the `root` group for write permissions in the cache directory.
- Updated dependencies

## 2.14.0

9 May 2026

- Change: The PHP extension `filter` is now required.
- Security: Improve password login.
- Security: Plugin path traversal mitigation.
- Security: Added NEUCORE_TRUSTED_PROXIES configuration variable (optional).
- Security: Added "ignore-scripts" to "npm install".
- Updated dependencies.

## 2.13.1

22 Mar 2026

- Fix: A database migration tried to delete a table that may not exist.

## 2.13.0

8 Feb 2026

- New: Added retry logic for all ESI requests. This also affects the ESI client provided for plugins.

## 2.12.0

1 Feb 2026

- New: Added Memcached storage for the ESI header store.
- New: The storage type for the ESI header store can now be configured with the environment variable 
  `NEUCORE_ESI_HEADER_STORAGE`. You can now choose between `database` (default), `apc`, 
  or `memcached` (recommended), see [.env.dist](backend/.env.dist) for more information.
- Change: Removed the database storage for the HTTP cache and the environment variable 
  `NEUCORE_HTTP_CACHE_STORAGE`. The cache is now always stored in the file system again.
- Updated dependencies.

## 2.11.4

18 Jan 2026

- Fixed `clean-http-cache` command (it did not delete entries in subdirectories).

## 2.11.3

18 Jan 2026

- Implemented the new HTTP cache storage configuration for the commands `clear-cache` and `clean-http-cache`.

## 2.11.2

18 Jan 2026

- Readded the filesystem cache for the HTTP client. The storage type is now configurable with the 
  environment variable `NEUCORE_HTTP_CACHE_STORAGE`. The default is `database`.

If you use the filesystem cache, you can delete the table `cache_http` from the database.

## 2.11.1

18 Jan 2026

- Change: Improved the clean-http-cache command and changed its output.
- Change: Configured the HTTP client to close resources after a request (trying to fix
  too-many-open-files errors).
- Change: Removed two PHP object caches related to the HTTP client (also trying to fix 
  too-many-open-files errors).

## 2.11.0

17 Jan 2026

- Change: Replaced the filesystem storage for the HTTP cache with a database storage (trying to fix
  too-many-open-files errors when `run-jobs.sh` is executed and there are many characters).
- Change: Updated the ESI compatibility date to 2025-12-16.
- Fix: Fixed a log message that said "error limit" instead of "rate limit".
- Updated backend dependencies.

The directory `NEUCORE_CACHE_DIR/http` (`backend/var/cache/http` by default) can be deleted 
after this update.

## 2.10.0

5 Jan 2026

- New: Compatible with PHP 8.5
- New: Compatible with MariaDB 11.8
- New: Added the new rate limit headers to the response of the ESI proxy.
- New: Added a simple implementation for the new ESI rate limits.
- New: Added `NEUCORE_USE_MAIL_TOKEN_FOR_UNAUTHENTICATED_REQUESTS` environment variable, 
  see [.env.dist](backend/.env.dist) for details.
- New: Added a command `generate-eve-api-files` to regenerate ESI files.
- Change: The HTTP cache for ESI is now per character.
- Change: All ESI-related variables are now cached in the database.
- Change: The CLI now always uses the database to cache data instead of the APCu cache.
- Fix: Fixed the external link icon.
- Fix: Changed the label for the search box back to "Search Player/Character" because it is used
  in several places where "Add" doesn't make sense.
- Updated dependencies.

## 2.9.0

7 Sep 2025

- The alternative SSO login, which does not require scopes, no longer replaces refresh tokens with scopes.
- The environment variable NEUCORE_EVE_DATASOURCE has been removed. The corresponding value is now 
  always "tranquility", which was previously the default setting.
- Compatibility with the new ESI OpenAPI 3 definition, including a switch from
  [tkhamez/swagger-eve-php](https://github.com/tkhamez/swagger-eve-php) to
  [tkhamez/eve-api](https://github.com/tkhamez/eve-api-php)
- Added the "Accept-Language" header to the ESI proxy.
- Updated dependencies.

## 2.8.0

12 Jul 2025

- Change: A 60-second buffer has been added for the expiry time of an ESI access token.
- Change: Added "X-Compatibility-Date" for ESI requests (internal and API proxy).
- Updated [Neucore plugin](https://github.com/tkhamez/neucore-plugin) to 4.2.0.
- Updated dependencies.

## 2.7.3

10 May 2025

- Fix: Reset the "invalid token mail sent" status after the login if all ESI tokens are valid. This
  makes sure that another mail is sent should a token become invalid before they are checked again.
- Fix: Do not show buttons to leave or join groups that are automatically managed (only relevant if 
  such a group was mistakenly configured as public).
- Updated dependencies.
  - Including [tkhamez/eve-sso-php](https://github.com/tkhamez/eve-sso-php),
    which results in fewer requests to the metadata URL.

## 2.7.2

16 Mar 2025

- Fix: Missing a main character on the account after the main character was removed due to a change 
  of ownership.
- Group Management/Admin: Changed the label for the search box from "Search Player/Character" to 
  "Add Player/Character".
- Updated ESI paths for the drop-down menu.
- Updated backend and frontend dependencies.

## 2.7.1

27 Dec 2024

- Fix: Deleted characters were no longer removed.
- Changed the default error reporting level to "E_ALL & ~E_DEPRECATED".
- Updated backend dependencies.

## 2.7.0

23 Nov 2024

- Added PHP 8.4 compatibility.
- Updated backend dependencies.

## 2.6.0

1 Nov 2024

- Added password login as an alternative to EVE SSO.
- Fixed a bug where a group was incorrectly removed automatically (if it had a forbidden group that 
  was removed at the same time).
- Fix: Groups are now updated when a player joins or leaves a group themselves or is added to a 
  group after applying for it.
- Small UI improvement.
- Added a CSS file with a minimal dark theme that plugins can use.
- Removed support for the built-in PHP development server.
- Updated dependencies.

## 2.5.0

14 Jul 2024

- **BC break**: Dropped PHP 8.0 support, the minimum required version is now 8.1.0.
- **BC break**: Removed `/application-api.json` file which is outdated since version 1.4.0.
- Added PHP 8.3 compatibility (no changes were necessary, but it's tested now).
- Added MySQL 8.4 compatibility (no changes were necessary, but it's tested now).
- Fixed ESI errors "number of items must be less than or equal to ..." (at least one endpoint was 
  changed without increasing its version).
- Fixed the database schema for MariaDB 10.5.
- Small UI improvements.
- Updated development environment to node 20.
- Updated dependencies.

## 2.4.0

12 Nov 2023

- New: The Docker image now supports HTTPS.
- New: The ESI proxy API endpoints now also accept the headers `Neucore-EveCharacter` and `Neucore-EveLogin` 
  as an alternative to the `datasource` parameter, which is now optional.
- Change: The role `app-esi` has been split into several roles: `app-esi-login`, `app-esi-proxy` and `app-esi-token`.
  All applications with the app-esi role have been given all three new roles with a database update.
- Fix: Show the "Update Account" button for deactivated service accounts.
- Fix: Search for deleted characters by ID did not work.
- Fix: Calculate the necessary space for labels in charts.
- Fix: The endpoint `/app/v1/esi/eve-login/{name}/token-data` again no longer allows the EVE login `core.default`
  (as documented).

## 2.3.2

19 Oct 2023

- Fixed a rare login issue (see https://github.com/tkhamez/eve-sso-php/blob/main/CHANGELOG.md#411).
- Updated dependencies.

## 2.3.1

2 Oct 2023

- Added arm64 Docker image.

## 2.3.0

9 Sep 2023

- **BC Break**: Dropped support for MariaDB 10.2, the minimum required version is now 10.5. The minimum
  required MySQL version is now 8.0.22, previously 8.0, but it was not tested with older versions.
- New: Added compatibility with MariaDB 11.0.
- New: API endpoint to get an ESI access token for a character.
- Changed the layout of the login page.
- Updated certificate bundle for all AWS regions.

## 2.2.1

11 Aug 2023

- Change: Added character ID to the result of `/api/app/v1/players`. OpenAPI **BC Break**: The model of the return 
  value changed.
- Fix: The search for character names containing a slash was broken.
- Improved texts.
- Updated dependencies.

## 2.2.0

4 Aug 2023

- **BC Break**: Raised the minimum required PHP version to 8.0.2, from 8.0.0.
- Updated neucore-plugin to version 3.
- Added `/api/app/v1/players` endpoint to retrieve multiple player accounts identified by character IDs.
- Fix: Various searches now handle the backslash correctly and disallow wildcards.
- Fix: Text colour of tooltips.
- Fix: Member tracking ESI column sort.
- Fix: Possible JS error due to browser extensions that insert code into the HTML head, preventing 
  the CSS from loading.
- Change: The Content-Security-Policy header does no longer need "data:" for "script-src".
- Updated dependencies.

## 2.1.0

18 Jun 2023

- New: The warning about deactivated groups now distinguishes between deactivated and soon to be deactivated.
- New: Added a note about deactivated groups in the player modal window.
- New: Added "deactivated" property with value "yes", "no" or "soon" to the `POST /app/v1/groups` endpoint result
  for each character.
- New: CSV export for charts.
- Fix: JavaScript error when adding a new EVE login.
- Text changes/improvements.
- Updated dependencies.

## 2.0.0

18 Mar 2023

With this release, many things have now been completed that were added since version 1.0 and were not quite 
finished yet.

- Update to [Neucore plugin](https://github.com/tkhamez/neucore-plugin) version 2.1.0:
  - Menu items can now require the user to be a member or a manager of a group.
  - Added the name of a plugin to the PluginConfiguration object.
- Change: The required groups check for plugins no longer ignores the delay from the "Groups Deactivation" feature.
- Fix: Menu items from plugins were not always shown before login.
- Small text changes, layout and usability improvements.
- Updated dependencies.

## 1.45.0

19 Feb 2023

- **BC Break**: Update to [Neucore plugin](https://github.com/tkhamez/neucore-plugin) version 2.0.0:
  - Plugins now have access to much more data from Neucore.
  - Plugins can now add menu items to the "Services" menu.
- Change: Line breaks in the Base64-encoded authentication tokens of applications are removed.
- Fix: It was possible to accept a group application even if the player was not allowed to be a member of that group.
- Fix: The "auto" flag for watchlists of corporations was sometimes incorrectly set to false. [#34][i34]
- Docker (prod): Added a symlink from /var/www/web to /var/www/html so that it matches the repository structure.

[i34]: https://github.com/tkhamez/neucore/issues/34

## 1.44.0

11 Feb 2023

- **BC Break**: Update to [Neucore plugin](https://github.com/tkhamez/neucore-plugin) version 1.0.0:
  - Menu items from plugins can now require roles.
  - Added the "plugin" command (cron jobs for plugins).
- Change: No longer showing accounts from deactivated plugins in the player modal window (but still on the user admin 
  page).
- Fix: No longer updating accounts from deactivated services when manually updating an account.
- Fix: Member tracking admin displayed characters as directors with valid tokens but without the required role.
- Small UI improvements.
- Updated dependencies.

## 1.43.0

22 Jan 2023

- The database table character set was changed from utf8mb3 to utf8mb4. (Dev: Drop tables in the  
  test database to recreate them with the new character set)
- Improvement: When updating service accounts by the cronjob, the service implementation object is now
  directly destroyed when it is no longer necessary. This allows plugins to free up resources.
- Fix: The API returned status code 200 (without data) instead of 500 for certain errors.
- Fix: Apps could not be deleted if there were entries for them in the statistics table.
- Small layout improvement.
- Update dependencies.

## 1.42.1

18 Jan 2023

- Fix: Member tracking updates (command was broken).
- New logo
- Update [neucore-plugin](https://github.com/tkhamez/neucore-plugin) to 0.11.0 (no breaking changes).
- SVG images are now allowed in settings.
- Footer: Replaced the GitHub icon with Neucore logo and text, removed the Discord link.
- UI/documentation improvements.

## 1.42.0

6 Jan 2023

This release introduces general-purpose plugins, see also [doc/Plugins.md](doc/Plugins.md).

- **BC Break**: Updated [Neucore plugin](https://github.com/tkhamez/neucore-plugin) to 0.10.0.
- **BC Break**: `Neucore\Plugin\ServiceInterface::request` is now also called if no user is logged in 
  (URL `/plugin/{id}/{name}`).
- Added search for service accounts to *Member Data → Characters*.
- Duplicate character search results have been removed.
- Small UI improvements.

## 1.41.0

1 Jan 2023

- **BC break**: Removed compatibility with plugins without a plugin.yml file (see 1.40.0 below for details).
- **BC Break**: Renamed the URL `/login/core.managed` to `/login/core.no-scopes`.
- The user interface and documentation regarding the account status have been improved.
- Small layout improvements and fixes.

## 1.40.0

28 Dec 2022

This release introduces changes to the configuration of plugins and will be the only release that is compatible 
with the old and the new configuration.

See [doc/Plugins.md](doc/Plugins.md#install-a-plugin) for details on installing plugins.

To update a service plugin configuration:

- Open its service admin page twice in two different browser tabs.
- Choose the appropriate plugin from the dropdown list at the top. *Attention*: this will load the default 
  configuration values from the plugin.yml file!
- Copy any configuration values from the "Optional" block from the second tab that you want to keep (probably all).
- Click save.

Changes:

- **BC break**: Dropped PHP 7.4 support, the minimum required version is now 8.0.
- **BC Break**: Updated [Neucore plugin](https://github.com/tkhamez/neucore-plugin) to 0.9.2 (from 0.8.0).
- **BC break**: Removed files necessary to deploy on Heroku (I can't test it any more because they removed free plans).
- **Deprecated**: Plugins without a plugin.yml file are deprecated and will stop working with the next release.
- New: The new plugin method `ServiceInterface::onConfigurationChange` is called when a service configuration is saved.
- New: Added an option to disable service plugins.
- Improved service plugin configuration page.
- Small layout improvements and fixes.
- PHP 8.2 compatibility (no change was necessary, but it's tested now).
- Changed the Content Security Policy (CSP) header (in the documentation and Docker). This also fixes links to Eve Who.
- Added HTTP content compression to the Docker container (prod).
- Updated dependencies.
- Dev: Update to Node.js 18 LTS.
- Dev: Removed support for `composer.phar` in `install.sh`, now it needs the `composer` command to be available.
- Dev: Moved "dist" and "install" scripts to the new `setup` subdirectory.
- Dev: Removed the `.composer` directory. The Composer home directory is now in the Docker container.

## 1.39.0

5 Nov 2022

- **BC break**: Removed NEUCORE_HSTS_MAX_AGE option (Strict-Transport-Security). This should be better set at the
  HTTP server, see also [Install#security](./doc/Install.md#security).
- **BC break**: Moved `web/dist/favicon.ico` to `web/favicon.ico`, this prevents some 404 errors in the logs.
- Added robots.txt to prevent some 404 errors in the logs.
- Member Tracking: Added a new filter option: no token.
- Added admin function to add a new character to a new account.
- Added function to copy a list of character names to the clipboard on the user admin page and in the player 
  modal window.
- Improved session security.
- Added security-related HTTP headers to the web server in the Docker image.
- Removed inline CSS styles and JavaScript code to use a better value for the Content Security Policy header.
- Removed NEUCORE_SESSION_SAME_SITE option because there's no reason to change it.
- Small UI fixes and improvements.
- Dev: Fixed CSS reloading for the development build, see also [README.md](./frontend/README.md#development-server).

## 1.38.0

15 Oct 2022

- **BC Break** The body message of the IP-based rate limit error response (status 429) slightly changed.
- Security: Added an option to disable login with alts (see [sso-issues#79][si79]).
- Allow roles tracking and watchlist to update characters and services from all accounts.
- Show the new or old Neucore account (if available) for characters that were transferred to another EVE account.
- Added Ajax search for the alliance and corporation select boxes instead of initially populating them with all.
- Small UI fixes and improvements.
- Some refactoring.
- Updated dependencies.

[si79]: https://github.com/ccpgames/sso-issues/issues/79

## 1.37.0

3 Oct 2022

- New: Added an optional IP-based rate limit for all requests to the backend.
- Change: The HTTP rate limit headers are now added only when rate limiting is active for apps, not when it is 
  configured only. They are also added if the IP-based rate limiting in on.
- Fixed and improved `/universe/names/` ESI requests.
- Some refactoring of the frontend, which slightly changes the behaviour when changing system settings.
- Other small improvements and fixes.

## 1.36.1

15 Sep 2022

- Fix: Link in the modal window of the player to another player closed the modal window.
- Added CSS class for the icon for external links that can also be used in Markdown text.
- Small UI changes.

## 1.36.0

11 Sep 2022

- Change: Apps with the `app-esi` role no longer automatically have access to the default ESI token. Instead, 
  the corresponding EVE login must now be added to the app (this is done automatically for all existing apps with
  a database migration).
- App API: Implemented EVE login permission check for apps (ESI endpoints) ([#32][i32]).
- Change: The endpoint `/api/app/v1/esi/eve-login/{name}/characters` now allows the "core.default" login.
- App API: Added `/api/app/v1/esi/eve-login/{name}/token-data` endpoint.
- Added a button to show the player account to the group management search results if the user has 
  permission to see it.
- Should a `/universe/names/` ESI request fail because of invalid IDs it is now tried again with fewer IDs. Any
  request that still fails after that will add the failed IDs to the log.
- Added alliance name in group member lists and link to EveWho for the character.

## 1.35.0

4 Sep 2022

- **WARNING:** This update will delete existing director tokens from characters that were not previously 
  added to a player account.
- Refactored director login for member tracking. The token is now added via the "Add additional ESI tokens" button
  on the home page.
- Added a list of ESI tokens on the EVE login admin page.
- Replaced fonts in dark themes where I (uppercase i) and l (lowercase L) were not distinguishable.
- Added new themes: Morph, Quartz, Vapor, Zephyr.
- Docker image (prod): Added missing php.ini file (copy of php.ini-production) and mysqli extension.
- Added login images to dist/img/ so they can be used in Markdown.
- Fixed alliance and corporation search. [#38][i38]
- Other small improvements.

[i38]: https://github.com/tkhamez/neucore/issues/38

## 1.34.0

19 Aug 2022

- New: Roles can now be configured with groups a player must belong to. This allows roles to be removed automatically.
- Change: App request statistics are now recorded hourly instead of daily.
- New: Added a new chart with hourly app requests.
- Improvement: For all charts you can now select an end date and the time period to be displayed.
- Improvement: Groups are now synchronised immediately when a player is added to or removed from a group.
- Improvement: The customisable text on the login page can now contain new lines.
- Fix: The HTML around the password on the service plugin page has been changed so that it does not contain
  spaces at the beginning or end when copied in some browsers.
- Change: The link on the login page has been changed to the new SSO article.
- Change: Removed the "GitHub" configuration option, it's now always https://github.com/tkhamez/neucore.
- New: Added a link to the [Neucore Discord Server](https://discord.gg/memUh56u8z) in the footer (small
  icon next to the GitHub icon).
- Other small improvements, fixes and library updates.

## 1.33.3

19 Jul 2022

- Fix: Do not merge accounts when the character owner hash changed, only move the character.

## 1.33.2

03 Jul 2022

- Fixed the member tracking table.

## 1.33.1

02 Jul 2022

- Fixed: When adding the main character again, the main flag was removed.
- Added Dockerfile for production and an image at https://hub.docker.com/r/tkhamez/neucore.
- Dev: Renamed the Docker network in docker-compose.yml from `neucore_network` to `neucore_dev`.

## 1.33.0

19 Jun 2022

- **BC Break** Updated [neucore-plugin](https://github.com/tkhamez/neucore-plugin) to 0.8.0.
- **BC Break**: The `/core.alt` and `/core.managed-alt` login URLs have been removed. Use `core.default` and 
  `core.managed` respectively.
- Change: It is no longer possible to freely move characters between accounts. Instead, accounts are now merged when 
  someone logs in with a character from another account while already logged in.
- Added a new reason for character deletion for admins: lost access.
- The character's corporation is now also set to Doomheim if the character update returns a 404
  "Character has been deleted" response. This can be faster than an update via affiliations.
- Small UI improvements.

ESI endpoint for apps:
- Added `/app/v2/esi` and deprecated `/app/v1/esi`. The new version contains error messages in the body
  instead of the reason phrase.
- Added checks for ESI 429 errors (rate limit and throttled). If these have occurred and the wait time has not 
  yet expired, Core now returns a 429 error itself instead of making the ESI request.
- Added `Retry-After` header for 429 errors from `/app/v2/esi` that are from Core, not ESI.
- The `Retry-After` header from ESI is now also passed through, if it is present.
- Fixed type of `Expires` header from `integer` to `string` in OpenAPI definition file for `/app/v1/esi`.

## 1.32.0

3 Jun 2022

- New: The user agent for the HTTP client is now configurable (optional).
- New: Configuration to reduce ESI 403 errors from structure name updates (Administration → Settings → 
  Features → Structure Name Updates) (`update-member-tracking` command).
- New: The time of the last check was added to the ESI tokens.
- New: Added "characters" option to the `check-token` command to optionally reduce the number of ESI tokens that
  are validated.
- Change: Structure names are no longer updated more than once during one run (`update-member-tracking` command).
- Change: ESI tokens that are marked as invalid are no longer validated.
- Change: Adjusted default sleep times for some cron jobs.
- Fix: Re-added the missing director token for structure name updates (member tracking).
- Text improvements.
- Updated dependencies.
- Dev: Removed Node.js 14 support.
- Dev: (Re)moved .drone.yml.

## 1.31.1

5 Feb 2022

- Fix Member Tracking: Background was not always removed when the player modal window was closed.
- Some small text and layout improvements.

## 1.31.0

16 Jan 2022

- **BC Break** Updated [tkhamez/neucore-plugin](https://github.com/tkhamez/neucore-plugin) to 0.7.0.
- New: Added an update button to update all service accounts from a player to the character modal and user admin page.
- New: Added redirect after login to the previous URL.
- Small bug fixes.

## 1.30.0

9 Jan 2022

- New: Groups can now be marked as default, which adds them to any account. The configuration of the required 
  groups is still respected. Members will not be removed if a group is no longer marked as default.
- New: "Forbidden" groups have been added in the group configuration. An account is removed from a group if it is a 
  member of one of its forbidden groups.

## 1.29.0

1 Jan 2022

- **BC Break** Updated tkhamez/neucore-plugin to 0.6.0: One account property changed its name, from 
  `displayName` to `name`. This needs to be adjusted on the Service configuration page if it is used.
- PHP 8.1 compatibility.
- Added optional environment variable NEUCORE_ERROR_REPORTING to change the error reporting level.
- Update to Bootstrap 5 (from 4).
- UI fixes and improvements.

## 1.28.0

12 Dec 2021

- **BC break**: Increased the min. PHP version to 7.4.
- Increased the min. Node.js version to 14.15.
- Fixed: App API ESI response did not contain the error message in the body.
- Updated dependencies.

## 1.27.1

15 Nov 2021

- Adjusted detection of deleted characters after ESI change.
- Do not try to get roles from ESI of characters without an ESI token.

## 1.27.0

23 Oct 2021

- Always update the refresh token in the database after successfully refreshing the access token.
- Always delete invalid refresh token from the database after unsuccessfully requesting a new access token.
- Implemented wait time ("Retry-After" header) after a 429 response from SSO.
- Fixed the display of the error message from service plugins.
- Fixed the HTTP User-Agent header for requests with the OpenAPI client.
- Fixed revoke token request.
- Updated dependencies.

## 1.26.0

18 Sep 2021

- **BC break**: Removed `run-jobs2.sh`.
- Updated dependencies.

## 1.25.0

17 Sep 2021

- **BC break**: Updated tkhamez/neucore-plugin to 0.5.0, all plugins must be updated, or they will stop working.
- **BC break**: The "Required Groups" configuration was changed from AND to OR, so only one is now required
  instead of all of them.
- Implemented everything that is necessary for the [Discord plugin](https://github.com/tkhamez/neucore-discord-plugin)
- Fix: EVE Logins dropdown was empty on the "App Administration" page

## 1.24.0

4 Sep 2021

- **Note** This update includes a big database update, make sure to create a backup before updating.
- **BC break**: Updated tkhamez/neucore-plugin to 0.4.0.  
  Because of the change in 0.3.0, all plugins must be updated, or they will stop working. It adds 
  "Configuration Data" to the service plugin configuration. This data is available in the class
  implementing Neucore\Plugin\ServiceInterface.
- Added "Display Name" to service plugins (with plugin version 0.4.0).
- New: Multiple ESI tokens per character with configurable scopes. [#32][i32]
- Added a token status change date to the character modal.
- Added the reason "moved-owner-changed" (used instead of "moved" if applicable) to "RemovedCharacter".
- Renamed "Find Alts" page to "Characters".
- Removed "invalid token" and "no token" account lists from the user admin page.
- Removed the "managed-alt" login link on the home page for managed accounts.
- Small text improvements for the service admin page and better error handling when the service configuration 
  is invalid.
- Other small UI improvements.
- Updated dependencies.

[i32]: https://github.com/tkhamez/neucore/issues/32

## 1.23.1

21 May 2021

- Fix some required group checks.

## 1.23.0

21 May 2021

- **BC break**: If a group has other groups as prerequisites, the player now only needs to be a member of 
  one of those groups instead of all of them.
- New: Display a public/private and auto-accept flag for group managers.
- New: Display the number of group members.
- New: Show the player's corporation in the group members list.
- New: Show a character modal button for user managers if they have the "user-chars" role.
- Change: Previously, the account in the member tracking list was updated only when the other data was updated 
  as well. This is no longer the case, and instead, the account display is now always up to date.
- Change: When a player is removed from a group, their application is now also removed if there is one.
- Fix: Delete the group description from the input field when a group was deleted.
- Update dependencies.

## 1.22.0

14 May 2021

- Groups can now be set to "automatically accept" so that applications do not have to be approved.
- Added description to groups.
- Some improvements and bug fixes for the group application process.
- Exclude renamed and moved characters from some character searches.
- Added corporation filter to the group members endpoint (app API).
- Added CSRF Token to the API description.

## 1.21.0

9 May 2021

- New API endpoints for apps: 
  - GET /app/v1/group-members/{groupId} Returns the main character IDs from all group members.
  - POST /app/v1/characters Returns all characters from multiple player accounts identified by character IDs.
- Changed check for supported browsers.
- Removed duplicate character search results (from character movements).
- Small bug fixes.
- Updated dependencies.

## 1.20.0

24 Apr 2021

- **BC break**: The file `web/theme.js` has been moved to `web/dist/theme.js` (source location: 
  `frontend/public/theme.js`).
- **BC break**: Drop support for IE 11.
- **BC break** (dev only): Drop support for Node.js 10.
- Frontend: vue-cli 4 added, which changes the build process and downgrades Webpack to v4, from v5.
- Frontend: Update vue.js to version 3.
- Backend: Fixed CORS middleware, added a "SameSite" configuration option to Session middleware.
- New: Log a missing character name change if the access token still contains the old name. See also 
  https://github.com/ccpgames/sso-issues/issues/68
- Fix: Group Management accept/deny buttons.

## 1.19.1

2 Apr 2021

- Fix: App request charts were broken.
- Fix: The new function for character renames was not used for the cron job.
- Change: The name of a character is no longer updated with the name from the OAuth data after a login, 
  because after a character name change, this name can be the old name.

## 1.19.0

29 Mar 2021

- New: Log character name changes.
- Character search now includes removed and renamed characters and can find characters by ID.
- Focus the input field for character search after clicking the "Clear input" button.
- Minor dependency updates.

## 1.18.0

15 Feb 2021

- Character modal: Added groups, moved characters and service accounts.
- Group Management: Added a list of managers.
- User Admin: Overview of service accounts was added.
- Tracking Admin: Added the ticker to corporations in the list.
- Player Groups Management: The left column is sticky now.
- Watchlist: Sort dropdown by name.
- Settings → Directors: Sort corporations by name.
- Home: Renamed the "Update ESI data" button to "Update corporation".
- Added a "player" option to the "update-player-groups" command.
- The "update player groups" function now also synchronises the manager role, just in case there was an error before.
- Improved performance of permission check for "/api/user/player/{id}/characters".

## 1.17.1

31 Jan 2021

- Reduced memory usage of the "update-service-accounts" job.
- Added path checking for CSRF token middleware so that it does not run for the "app" API.
- Updated dependencies.

## 1.17.0

30 Jan 2021

- **BC break**: Service registration plugins must implement [v0.2.0](https://github.com/tkhamez/neucore-plugin) 
  now, updated from 0.1.0.
- Services: Added "update-service-accounts" command and added it to `bin/run-jobs.sh`.
- Services: Service accounts are now reloaded after a manual update (frontend).
- New: Charts with statistics on player logins and app requests.
- New: Added CSRF protection.
- New: Added an option to enable Strict-Transport-Security.
- ESI: Added check for "Undefined 429 response", see also https://github.com/esi/esi-issues/issues/1227
- ESI: Do not query different types at once via "universe/names".
- Tracking: Trim search.
- Tools: Added a shell script to build the distribution with docker.

## 1.16.2

16 Jan 2021

- Services: It is now checked whether groups are deactivated.
- Fix the "There is no active transaction" error during DB migrations with PHP 8.

## 1.16.1

10 Jan 2021

- Add configurable text (Markdown) on the login page below the login button.

## 1.16.0

9 Jan 2021

- Experimental: Service registration plugins.
- Navigation: Do not show the "Groups" link if there are no public groups.
- Rate limit: Always log if the configured limit was reached, even if it's not active.
- Set the SameSite attribute for the session cookie.
- Other small improvements.
- Compatibility with PHP 8.0

## 1.15.2

23 Nov 2020

- Add compression for the frontend production build.

## 1.15.1

23 Nov 2020

- Added the Content-Length header for JSON responses to enable compression with nginx.
- Fixed the frontend build for IE 11.
- Fixed member tracking table sort for columns with HTML.

## 1.15.0

23 Nov 2020

- **BC break**: Raised the minimum required PHP version to 7.3.0
- **BC break** (dev only): Raised the minimum Node.js version to 10.16.0 (with npm 6.9.0)
- **BC break** The default theme has been removed from the settings. Instead, there is now a configuration file 
  `web/theme.js`.
- Added statistics with the number of logins per account and month.
- Added statistics with the number of requests per app and day.
- Changed sleep time for update-player-groups command.
- Removed the debug log of application rate limits.
- Several small fixes.
- Replaced Google Fonts Plugin with Fontsource.
- Compatibility with Node.js 14.
- Many dependencies updated.

## 1.14.0

6 Aug 2020

- **BC break** The application API is now split into several tags. This can lead to backwards
  incompatibilities for automatically generated API clients.
- New: Application API endpoint that returns all known characters from a list of character IDs.
- New: Application API endpoint that returns all known characters from one corporation. 
- New: Added the date when a character was added to the database to the list of characters (UI).
- New: Required groups are now checked when adding new members to a group.
- New: Implemented API and UI to add, rename and delete watchlists.
- New: Lock for the watchlist settings: If enabled, only watchlist admins can add and remove alliances 
  and corporations from the list of watched alliances and corporations. Watchlist managers can still edit the
  kick- and allowlist.
- Change: The watchlist role no longer gives access to all characters from all accounts, but only to accounts that 
  are on a watchlist for which the user has view permission (similar to how it works for the tracking role and member 
  tracking data).
- Change: Inclusive and more descriptive terminology (changed "red flags" to warnings, "blacklist" to
  kicklist or denylist, and "whitelist" to allowlist)
- **BC break** The console command `auto-whitelist` was renamed to `auto-allowlist`
- Added `run-jobs2.sh` with `update-chars` and `update-player-groups` jobs.
- Small UI improvements and fixes.

## 1.13.1

13 Jun 2020

- Improved "Find Alts" page layout.
- Fixed Watchlist: Allowlist did not always load. [#30][i30]
- Fixed an error that broke the app in IE 11.
- Other small stuff.

[i30]: https://github.com/tkhamez/neucore/issues/30

## 1.13.0

5 Jun 2020

- New: Added the "Find Alts" page, which accepts a list of character names and returns them grouped by player account. 
  It requires the new role "user-chars".
- Change: **BC break** The character search and the list of alts has been moved from the watchlist to the new page 
  "Find Alts" and now requires the new role "user-chars".
- Change: **BC break** The editing permission for a watchlist is now configured separately for each watchlist 
  using a group, so the role "watchlist-manager" is now also managed automatically.
- Change: The character search for group managers can now only find main characters, no more alternative characters.
- Change: the app-manager and group-manager roles are now added and removed automatically, 
  depending on whether the player is a manager of an app or a group.
- Change: The "auto-allowlist" command no longer needs a watchlist ID, it now runs for all watchlists without it.
- Improvement: Added the name of the director with an ESI token to the Member Tracking Administration page.
- Fix: The Member Tracking corporation selection now only offers corporations that the user can see.
- Fix: ESI result body was not always displayed correctly.
- Fix: Could not delete character from a corporation with member tracking data.

## 1.12.1

27 May 2020

- Fixed the character modal on the Watchlist page again.
- Improved some table layouts
- Fixed: The watchlist name was changed in a data fixture.
- Updated dependencies

## 1.12.0

24 May 2020

- Change: When the main character is removed from an account, another character is now automatically made the main.
- Added `/app/v1/player-with-characters/{characterId}` app API endpoint which returns the player account to which 
  the character ID belongs with all characters.
- Watchlist: Added a watchlist select box and removed the hard-coded selection. (API and UI for adding,
  removing and renaming watchlists are still missing.)
- Added rate-limiting middleware for the application API.
- APCu storage was added for variables that do not need to be stored permanently.
- Small bug fixes and improvements.

## 1.11.6

15 May 2020

- Fix menu.

## 1.11.5

4 May 2020

- Member Tracking: Added a "mail count" filter.

## 1.11.4

4 May 2020

- Member Tracking: Added number of sent mails.

## 1.11.3

3 May 2020

- Member Tracking: Added send result from "missing character" mail.
- Member Tracking: Added all form settings to URL.

## 1.11.2

3 May 2020

- Member Tracking: removed the "changed" column, added tooltips with ESI token change date and 
  "missing character" mail sending date.

## 1.11.1

2 May 2020

- Reduced CPU usage of tracking role sync.
- Added `Warning` header to the allowlist of the app ESI endpoint.
- Changed environment variable prefix from `BRAVECORE_` to `NEUCORE_` (with fallback, old names still work).

## 1.11.0

1 May 2020

- Increased sleep time of the `update-player-groups` command to reduce CPU usage.
- Added POST requests to the ESI endpoint (GUI, not apps).
- Implemented a debug option for ESI queries (GUI, not apps).
- Moved the PHP error log to `BRAVECORE_LOG_PATH`.

## 1.10.1

26 Apr 2020

- Fixed a bug where a character was not correctly moved to a new account.

## 1.10.0

18 Apr 2020

- **BC break** The `update-chars` command no longer updates corporations and alliances, instead there is a new command
  `update-corporations`.
- New: Added an "Update from ESI" button to the character modal.
- New: Added a "members" tab to groups for group admins.
- Change: Added the role watchlist-manager with permissions to edit the configuration, 
  edit access is now restricted to watchlist-admin.
- Change: Moved the "set account status" function from the role user-admin to user-manager.
- Improvement: The "automatic group assignment" is now performed directly when a character is added or 
  removed from an account.
- Improvement: Unit tests can now also be run with an SQLite in-memory database.
- Fix: Added missing permission to the role "watchlist" to use the character search.
- Small UI improvements
- Some refactoring

## 1.9.2

8 Mar 2020

- Fixed the character modal on the Watchlist page.

## 1.9.1

4 Mar 2020

- Updated ESI client
- Fixed alliance/corporation search

## 1.9.0

29 Feb 2020

- New: Automatic inclusion of corporations in the allowlist for the watchlist.
- New: Added character search with a list of all characters on a player account to the watchlist page.
- Change: Group managers can no longer see a list of all characters on a player account.
- Change: Access to the list of all characters on a player account for the "tracking" role is now limited to 
  accounts that have a character in a corresponding corporation.
- Change: Trim character search input.
- Integrated Swagger UI build/installation with frontend.
- Other small stuff.

## 1.8.0

26 Dec 2019

- New: Watchlist: Kicklist added.
- New: Watchlist: Allowlist for corporations and alliances added.
- New: Notification mail for characters from tracked corporations that have not yet been added to Neucore.
- New: `incoming-characters` endpoint for apps.
- Added last update date to corporation tracking data.
- Removed `scopes` column from the character table because that information is now (SSOv2) included in the JSON
  Web Token.
- Switched to the new EVE image server.
- Fix: sometimes newly added characters were not updated, so their corporation was missing.
- Other small stuff.

## 1.7.1

24 Nov 2019

- Using `/characters/affiliation/` and `/universe/names/` instead of `/characters/{character_id}/` 
  to update characters (much shorter cache time and faster)

## 1.7.0

21 Nov 2019

- **BC break** Deactivate Groups: This is now limited to accounts with characters in configurable alliances or 
  corporations.
- New: Watchlist (show accounts with characters in other alliances or corporations).
- Invalid ESI token mail: This can now also be sent to members of corporations that are not part of an alliance.
- UI fixes.
- Update ESI refresh tokens when getting a new access token.
- Other small stuff.

## 1.6.0

12 Nov 2019

- **BC break**: The notification mail "Account disabled" is now called "Invalid ESI token" and is sent 
  regardless of the feature setting "Disable accounts".  
  This mail is deactivated with the update.  
  The command "send-account-disabled-mail" was renamed to "send-invalid-token-mail".
- Member Tracking: Search can now be limited to individual columns.
- API: Added a "created" date to the character model.
- UI improvements.
- Google fonts are now bundled (no more requests to fonts.googleapis.com).

## 1.5.1

21 Oct 2019

- Fix: Endpoints POST `/api/app/v1/groups`, POST `/api/app/v1/corp-groups` and POST `/api/app/v1/alliance-groups`.

## 1.5.0

20 Oct 2019

- **BC break**: Raised minimum required PHP Version to 7.2.0
- **BC break**: Raised minimum required Node.js Version to 10.13.0
- **BC break**: URLs like `domain.tdl//api` (note the double slash) do not work any more.
- Update to Slim 4
- Update to Babel 7
- Refactored frontend to use a runtime-only build
- User admin now also displays "incoming" characters that have been moved from another account.
- Some UI and performance improvements
- Fix: token state flag for SSOv2 tokens without scopes.

## 1.4.3

21 Sep 2019

- Member Tracking: even more improvements.
- Bug fixes.

## 1.4.2

1 Sep 2019

- API **BC break**: CorporationMember model changed
- Member Tracking: more fixes and improvements.
- Documentation: fixes and improvements.

## 1.4.1

31 Aug 2019

- Fixed/Improved Member Tracking page.

## 1.4.0

21 Aug 2019

- **Breaking**: requires gmp PHP extension
- Switch to SSO v2 [#15][i15]
- Switch to OpenAPI 3.0: there is a new OpenAPI interface description file at `/application-api-3.yml` 
  for the "App" API in OpenAPI version 3.0 format. The file `/application-api.json` in Swagger version 2.0 
  format is still available, but will not be updated any more. [#9][i9]
- Memory consumption of cron jobs significantly reduced
- Added ESI error limit checking to the "update" commands and delayed execution if it is too low.
- Frontend fix: Filter for member tracking by token status change date does not work. [#25][i25]
- Some preparations for the Slim 4 Update [#24][i24]
- Other small stuff

[i9]: https://github.com/tkhamez/neucore/issues/9
[i25]: https://github.com/tkhamez/neucore/issues/25
[i15]: https://github.com/tkhamez/neucore/issues/15
[i24]: https://github.com/tkhamez/neucore/issues/24

## 1.3.0

4 Aug 2019

- App API: Added a new endpoint that accepts an EVE corporation ID and returns a list of all player
  IDs that have a character in the corporation.
- App API: Added a new endpoint that accepts a player ID and returns all characters from that account.
- Member tracking: added more filter options for the member list
- Small improvements for UI, frontend and documentation.

## 1.2.1

20 Jul 2019

- Fix: Edge does not load the theme stylesheet.
- UI: Optimisation for small screens.
- The minimum required Node.js version has been increased to 8.12.0.

## 1.2.0

30 Jun 2019

- Member tracking: added an option to limit to members that do not belong to a player account.
- Added command to delete expired Guzzle cache entries.

## 1.1.1

22 Jun 2019

- Fix "Core does not detect a character transfer" [#23][i23]

[i23]: https://github.com/tkhamez/neucore/issues/23

## 1.1.0

16 Jun 2019

- New: Optional text area on the home page with customisable text that supports Markdown syntax. [#21][i21]
- Group management: added action buttons directly to the search result [#20][i20]
- User admin: added a list of accounts with missing ESI tokens [#16][i16]
- Cron jobs: reduced the number of log entries, reduced sleep time.
- Log format is now configurable via optional environment variable BRAVECORE_LOG_FORMAT:
  multiline (default), line (no stacktrace), fluentd, gelf, html, json, loggly, logstash
- Other small stuff/fixes

[i21]: https://github.com/tkhamez/neucore/issues/21
[i20]: https://github.com/tkhamez/neucore/issues/20
[i16]: https://github.com/tkhamez/neucore/issues/16

## 1.0.1

7 Jun 2019

- Configurable location and rotation of log files. [#12][i12]
- Configurable cache directory. [#18][i18]
- DI container no longer caches values of environment variables. [#17][i17]
- Improved loading time of the theme CSS file. [#11][i11]
- Added environment variable to optionally disable the secure attribute on the session cookie.

[i12]: https://github.com/tkhamez/neucore/issues/12
[i17]: https://github.com/tkhamez/neucore/issues/17
[i11]: https://github.com/tkhamez/neucore/issues/11
[i18]: https://github.com/tkhamez/neucore/issues/18

## 1.0.0

With this release, the user interface is complete.

5 May 2019

- New: Customisation for some texts, links and images and the default theme.
- New: UI for requestable groups.
- New: user admins can delete any character without creating a "removed character" database entry.

## 0.8.0

22 Apr 2019

- New: Membership in one group can now be made dependent on another group membership 
  (see documentation [Required Groups](doc/Documentation.md#required-and-forbidden-groups)).
- New: error limit for applications (only for esi endpoints).
- New: `removed-characters` endpoint for apps.
- BC-Break: DB migrations no longer add data, this is now done with Doctrine data fixtures. If you update 
  from a version lower than 0.7.0, you must manually add these new roles to your existing applications 
  (if desired): `app-groups`, `app-chars`.
- BC-Break: "Player Groups Admin" is now called "Player Group Management" and requires the new role `user-manager`
  (instead of `user-admin`).
- BC-Break: Group applications revised, all existing applications are *deleted* with the update.
- BC-Break: The console command `make-admin` accepts now the Neucore player ID instead of the EVE character ID.
- Added player ID to account name everywhere.
- Added support for encrypted MySQL connection.
- Layout fixes.

## 0.7.0

13 Mar 2019

- Added "managed" accounts (see documentation [Account status](doc/Documentation.md#account-status)).
- Added ESI "proxy" endpoint for apps.
- Added cache for ESI data.
- Added app endpoint that combines the player groups, corp groups and alliance groups endpoints.
- Added application-api.json interface file that contains only the API for applications.
- Implemented more fine-grained permissions for apps (new roles app-groups and app-chars).
- Added themes.
- Several UI improvements.
- Added a script that creates a build for distribution.
- Other small stuff.

## 0.6.0

31 Dec 2018

- Added corporation member tracking

## 0.5.1

23 Dec 2018

- Waiting time between sending mails increased in order not to trigger the ESI rate limit.
- Dropped Node.js 6.x support
- Updated dependencies

## 0.5.0

8 Dec 2018

New functions:

- Group deactivation for accounts: If one or more characters in a player account have an invalid ESI token, 
  the third-party application API will no longer return groups for that account. This must be enabled in 
  system settings. There is also a configurable delay for it.
- Optional EVE mail notification for disabled accounts.
- Character deletion: If a character has been transferred to another EVE account, it will be deleted or, 
  if detected during login, moved to a new player account. Biomassed characters (Doomheim) are now also 
  deleted automatically.
- Players can now also delete their characters manually, this must be enabled in the system settings.
- System settings: Some things can now be configured or activated/deactivated, needs the new role "settings".

Enhancements/changes:

- Third-party API: Added endpoint to get all characters from a player account.
- Third-party API: added reason phrases for 404 errors (v2 endpoints, no BC break).

Other things:

- minor user interface improvements
- small bug fixes
- some backend refactoring

## 0.4.0

24 Aug 2018

- Fully functional frontend for all API endpoints except for group membership requests.

## 0.3.0

8 Jul 2018

- UI for Group Management

## 0.2.0

27 May 2018

- Automatic group assignment for alliances
- API for Apps: Added an endpoint to get groups of corporations and alliances.
- A character's manual update now also updates the player's groups.
- Some minor improvements and fixes

## 0.1.0

6 May 2018

- Frontend for alliance members to add their characters.
- Automatic group memberships based on corporation affiliation.
- API (usable with Swagger UI) to
  - manage applications and groups (add, delete, add and remove managers).
  - apply to a group, accept/deny group applications.
  - manage group memberships.
  - manage roles for players.
- API for applications to read player groups and their main character.
