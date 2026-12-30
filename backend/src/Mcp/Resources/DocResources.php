<?php

declare(strict_types=1);

namespace Neucore\Mcp\Resources;

use Mcp\Server\Capability\Attribute\McpResource;
use Neucore\Middleware\Psr15\RateLimit;
use Neucore\Service\EsiClient;

class DocResources
{
    public const TITLE_GLOBAL_RATE_LIMITS = 'Global Rate Limits';

    public const DESC_GLOBAL_RATE_LIMITS = 'Returns Neucore API rate limit header documentation '
        . '(X-Neucore-Rate-Limit-Remain, X-Neucore-Rate-Limit-Reset).';

    public const TITLE_ESI_RATE_LIMITS = 'ESI Rate Limits';

    public const DESC_ESI_RATE_LIMITS = 'Returns ESI rate limit documentation (new floating window + '
        . 'legacy error limits, token costs, advice).';

    public const TITLE_ESI_PAGINATION = 'ESI Pagination';

    public const DESC_ESI_PAGINATION = 'Returns ESI pagination documentation (offset-based and '
        . 'cursor-based pagination).';

    public const TITLE_ESI_ASSETS = 'ESI Asset List — build & parse guide';

    public const DESC_ESI_ASSETS = 'How to fetch, parse and classify /characters/{id}/assets: chain-walk '
        . 'algorithm, location_flag decoding, ship classification, terminal structure/station resolution.';

    public const TITLE_ESI = 'ESI Overview';

    public const DESC_ESI = 'How to use ESI requests, authentication, OpenAPI compatibility dates '
        . 'and related documentation.';

    public const TITLE_SDE = 'Static Data Export (SDE)';

    public const DESC_SDE = 'How to fetch static EVE data from the SDE over HTTP, including '
        . 'versioned Tranquility URLs and replacements for removed ESI endpoints.';

    /**
     * @return array<string, mixed>
     */
    #[McpResource(
        uri: 'neucore://doc/esi',
        title: self::TITLE_ESI,
        description: self::DESC_ESI,
    )]
    public function esi(): array
    {
        return [
            'documentation' => 'https://developers.eveonline.com/docs/services/esi/overview/',
            'summary' => 'ESI provides the EVE Online API. Use the official '
                . 'overview for endpoint and compatibility information.',
            'tool_usage' => [
                'tool' => 'esi_request',
                'required_arguments' => ['characterId', 'path'],
                'optional_arguments' => [
                    'method' => 'HTTP method; defaults to GET',
                    'body' => 'Optional request body for POST/PUT requests',
                    'compatibilityDate' => 'Optional YYYY-MM-DD date; defaults to the current date in '
                        . 'UTC-11 and may not be in the future',
                ],
            ],
            'authentication' => 'Endpoints with a "security" entry in the ESI OpenAPI spec require '
                . 'authentication; all other endpoints are public. Required scopes are listed in '
                . 'the endpoint documentation.',
            'public_endpoints' => 'Call public endpoints directly at https://esi.evetech.net instead '
                . 'of using esi_request.',
            'openapi' => [
                'compatibility_dates' => 'GET https://esi.evetech.net/meta/compatibility-dates',
                'steps' => [
                    '1) GET https://esi.evetech.net/meta/compatibility-dates',
                    '2) Read .compatibility_dates[0]',
                    '3) Use this value as compatibility_date in the OpenAPI spec URL below.',
                ],
                'spec_url' => 'https://esi.evetech.net/meta/openapi.json?compatibility_date=<DATE>',
            ],
            'related_documentation' => [
                'rate_limits' => 'neucore://doc/esi-rate-limits',
                'pagination' => 'neucore://doc/esi-pagination',
                'assets' => 'neucore://doc/esi-assets',
                'sde' => 'neucore://doc/sde',
            ],
            'key_endpoints' => [
                'resolve_ids_to_names' => 'POST /universe/names; body: array[integer<int64>]; public; '
                    . 'Resolve a set of IDs to names and categories.',
                'resolve_names_to_ids' => 'POST /universe/ids; body: array[string]; public; '
                    . 'Resolve a set of names to IDs.',
                'character_affiliation' => 'POST /characters/affiliation; body: array[integer<int64>]; '
                    . 'public; Bulk lookup of character IDs to corporation, alliance and faction.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpResource(
        uri: 'neucore://doc/global-rate-limits',
        title: self::TITLE_GLOBAL_RATE_LIMITS,
        description: self::DESC_GLOBAL_RATE_LIMITS,
    )]
    public function globalRateLimits(): array
    {
        return [
            'headers' => [RateLimit::HEADER_REMAIN, RateLimit::HEADER_RESET],
            'location' => 'HTTP response headers of the Neucore API. Not part of the MCP tool result.',
            'current_status' => 'Use the get_rate_limits tool to check the remaining quota at any time.',
            'description' => 'Neucore API rate limit. ' . RateLimit::HEADER_REMAIN
                . ' shows remaining requests in the current window. ' . RateLimit::HEADER_RESET
                . ' is a countdown (in seconds) until the window resets.',
            'calculation' => 'Remaining requests = ' . RateLimit::HEADER_REMAIN . '. Window reset = wait until '
                . RateLimit::HEADER_RESET . ' reaches 0.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpResource(
        uri: 'neucore://doc/esi-rate-limits',
        title: self::TITLE_ESI_RATE_LIMITS,
        description: self::DESC_ESI_RATE_LIMITS,
    )]
    public function esiRateLimits(): array
    {
        return [
            'note' => 'The esi_request tool does not expose ESI response headers. Neucore checks the '
                . 'limits before sending the request; if a limit is reached, the tool fails with an '
                . 'error message that already contains the wait time.',
            'new_rate_limits' => [
                'headers' => [
                    EsiClient::HEADER_RATE_LIMIT_GROUP,
                    EsiClient::HEADER_RATE_LIMIT_LIMIT,
                    EsiClient::HEADER_RATE_LIMIT_REMAINING,
                    EsiClient::HEADER_RATE_LIMIT_USED,
                ],
                'location' => 'ESI response headers (not exposed by esi_request; '
                    . 'relevant when calling ESI directly).',
                'description' => 'ESI floating window rate limit. Tokens are consumed per request '
                    . 'based on response status (2xx=2, 3xx=1, 4xx=5, 5xx=0). Tokens are released '
                    . 'back to the bucket after the window size has passed.',
                'buckets' => 'Each combination of rate limit group + userID has its own bucket. '
                    . 'Authenticated routes use <applicationID>:<characterID> from the Access Token. '
                    . 'Unauthenticated routes use <sourceIP>.',
                'token_cost' => ['2xx' => 2, '3xx' => 1, '4xx' => 5, '5xx' => 0],
                'limit_header' => [
                    'format' => 'TOTAL_TOKENS/WINDOW_SIZE',
                    'example' => '150/15m',
                    'note' => 'm=minutes, h=hours. This is the maximum tokens allowed per window, '
                        . 'not a simple counter.',
                ],
                'monitoring' => 'Monitor ' . EsiClient::HEADER_RATE_LIMIT_REMAINING
                    . ' for each group. If it approaches 0, slow down.',
                'on_429' => 'The tool error message contains the wait time in seconds '
                    . '("... Retry after N seconds."). Do not calculate from Limit and Remaining.',
            ],
            'legacy_rate_limits' => [
                'headers' => [EsiClient::HEADER_ERROR_LIMIT_REMAIN, EsiClient::HEADER_ERROR_LIMIT_RESET],
                'location' => 'ESI response headers (not exposed by esi_request; '
                    . 'relevant when calling ESI directly).',
                'description' => 'Legacy error rate limit.',
                'limit' => '100 non-2xx/3xx responses per 60-second window',
                'status_code' => 420,
                'calculation' => 'Remaining error quota = ' . EsiClient::HEADER_ERROR_LIMIT_REMAIN
                    . ' . Window reset = wait until ' . EsiClient::HEADER_ERROR_LIMIT_RESET . ' reaches 0.',
                'advice' => 'Minimize 4xx/5xx responses to stay under this limit. If blocked (HTTP 420), wait for '
                    . EsiClient::HEADER_ERROR_LIMIT_RESET . ' to reach 0 before retrying.',
            ],
            'advice' => [
                'general' => "Don't operate at the limit. Spread requests over time rather than bursting. "
                    . "Avoid */5 cronjobs; use staggered scheduling (e.g. 5 minutes after the last job finished).",
                'esi_429' => 'Wait for the number of seconds given in the tool error message before '
                    . 'retrying: "... Retry after N seconds." (limits enforced by Neucore) or '
                    . '"ESI error (429): ... Retry After N seconds." (raw ESI 429). If the message '
                    . 'contains no wait time, slow down and retry later.',
                'neucore_429' => 'If the Neucore API rate limit is exceeded, the request is rejected '
                    . 'with HTTP 429 at the transport level (the MCP client receives an HTTP error, '
                    . 'not a tool result). Wait until the window resets '
                    . '(see neucore://doc/global-rate-limits) and retry.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpResource(
        uri: 'neucore://doc/esi-pagination',
        title: self::TITLE_ESI_PAGINATION,
        description: self::DESC_ESI_PAGINATION,
    )]
    public function esiPagination(): array
    {
        return [
            "location" => "The tool result is the ESI response body itself. Offset-based: the total "
                . "page count from the X-Pages header is added to the result as the 'x-pages' key "
                . "(string). Cursor-based: the cursor tokens are part of the ESI body ('cursor' "
                . "object) and pass through unchanged.",
            "offset_based" => [
                "description" => "Legacy pagination style used by many standard ESI endpoints.",
                "query_parameter" => "page=N (1-indexed integer)",
                "response_headers" => ["X-Pages (total number of pages)"],
                "tool_result" => "The X-Pages value is added to the result as the 'x-pages' key "
                    . "(string, total number of pages).",
                "page_size" => "Maximum page size varies by endpoint (commonly 5, 10, or 2000). "
                    . "Check the endpoint's OpenAPI spec.",
                "how_to_use" => "Increment the page parameter starting from 1. "
                    . "Continue until the requested page number equals the 'x-pages' value in the result.",
            ],
            "token_based" => [
                "description" => "Cursor-based pagination for modified-list endpoints (e.g., "
                    . "/v2/corporations/{id}/projects/). Returns objects based on their last modification time.",
                "response_body" => "The body contains a 'cursor' object with 'before' (cursor for the "
                    . "previous page) and 'after' (cursor for the next page). The tokens are opaque "
                    . "strings — never parse or modify them, just pass them back.",
                "query_parameters" => [
                    "forward" => "?after=<token>",
                    "backward" => "?before=<token>",
                    "limit" => "?limit=N (maximum number of records; fewer may be returned)",
                ],
                "end_condition" => "An empty response array [] indicates you have reached the end of the dataset.",
                "duplicate_behavior" => "You may see the same record multiple times. "
                    . "Results are sorted by last-modified time; if a record is updated,"
                    . " it moves in the sort order and can appear again in subsequent pages. "
                    . "Handling: with 'before' keep your stored record (the duplicate is older), "
                    . "with 'after' replace it (the duplicate is newer).",
                "best_practice" => "To track changes over time, keep replaying the last 'after' "
                    . "token until the API returns an empty result. This ensures you capture all "
                    . "updates. Tokens remain valid for a long time.",
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpResource(
        uri: 'neucore://doc/sde',
        title: self::TITLE_SDE,
        description: self::DESC_SDE,
    )]
    public function sde(): array
    {
        return [
            'description' => 'The Static Data Export (SDE) is a separate public HTTP API for static '
                . 'EVE Online data. It is not ESI and does not use a character token.',
            'base_url' => 'https://sde.evetech.net/tranquility/latest',
            'versioning' => 'The latest URL redirects to the current release, for example '
                . 'https://sde.evetech.net/tranquility/20261217T111834Z. Follow the redirect and '
                . 'use the versioned base URL when a consistent data snapshot is required.',
            'request' => 'Fetch JSON documents directly from the SDE; do not pass SDE URLs or paths '
                . 'to esi_request.',
            'schema_note' => 'SDE JSON field names can differ from ESI; inspect each document instead '
                . 'of assuming the ESI field names.',
            'url_format' => 'Append the table and ID to the base URL, for example '
                . 'https://sde.evetech.net/tranquility/latest/types/34.json.',
            'asset_guide' => 'See neucore://doc/esi-assets for using these replacements in asset '
                . 'location and ship classification.',
            'documentation' => 'https://developers.eveonline.com/docs/services/static-data/',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpResource(
        uri: 'neucore://doc/esi-assets',
        title: self::TITLE_ESI_ASSETS,
        description: self::DESC_ESI_ASSETS,
    )]
    public function esiAssets(): array
    {
        return [
            'endpoint' => [
                'path' => 'GET /characters/{character_id}/assets',
                'auth' => 'character token required (scope esi-assets.read_all.v1); via Neucore MCP '
                    . 'esi_request with characterId = the character named in the path',
                'pagination' => 'offset-based; follow the "x-pages" key (total number of pages) '
                    . 'to completion (mechanics: neucore://doc/esi-pagination) — asset lists '
                    . 'frequently exceed one page',
                'note' => 'large responses are frequently offloaded to a file by the client — parse '
                    . 'the file, not a truncated in-memory copy',
            ],
            'static_data' => [
                'resource' => 'neucore://doc/sde',
                'base_url' => 'https://sde.evetech.net/tranquility/latest',
                'note' => 'Station, type and group lookups must be fetched from '
                    . 'SDE instead of through esi_request. SDE is public and uses JSON documents.',
            ],
            'response_schema' => [
                'type' => 'list of asset entries',
                'fields' => [
                    'item_id' => 'unique item ID — the only safe identifier (ship names are freely '
                        . 'chosen and can be duplicated — never use a name as a key)',
                    'type_id' => 'item type ID (for classification)',
                    'location_id' => 'ID of the containing location: a station, a system, or another item',
                    'location_type' => 'station | solar_system | item | other (enum). Structure contents '
                        . 'ALSO arrive as "item" (there is no "structure" value). "other" occurs: the '
                        . 'Asset Safety special location 2004.',
                    'location_flag' => 'human-readable flag string (Hangar, Cargo, DroneBay, Unlocked, '
                        . 'AssetSafety, ...)',
                ],
                'rule' => 'trust location_type / location_flag — never re-derive them from ID magnitude '
                    . '(station IDs are 60M-70M, i.e. 8 digits, not 600M). Authoritative cross-check: '
                    . 'https://github.com/esi/eve-glue/tree/master/eve_glue resolves location_type '
                    . 'BY ID RANGE (30000000-39999999=solar_system, 60000000-63999999=station, '
                    . '>=100000000=item, else other) — that is why structure-docked content arrives '
                    . 'as "item" (structure IDs share the item range) and 2004 as "other"; use it only '
                    . 'for UNtyped terminal IDs. Flag IDs: location_flag.py (AssetSafety=36, '
                    . 'ShipHangar=90, HangarAll=1000, AutoFit=0).',
            ],
            'build_algorithm' => [
                'step_1_fetch_all_pages' => 'Fetch all pages (the "x-pages" key gives the total); '
                    . 'build an item_id -> entry map.',
                'step_2_chain_walk' => 'See chain_walk below.',
                'step_3_classify_ships' => 'See classification below.',
                'step_4_contextualize_final_locations' => 'See final_locations below.',
            ],
            'chain_walk' => [
                'rule' => "while an entry's location_type == 'item', replace it with the entry at its "
                    . "location_id (via the item_id map)",
                'safeguards' => [
                    'visited-set (break cycles)',
                    'depth cap ~12',
                ],
                'termination' => 'terminates at a location_type of station or system',
                'terminal_location_id_not_in_item_map' => [
                    'explanation' => 'the container is not an asset — it is the current ship or a structure '
                        . '(a station is never the terminal of an item-parent chain)',
                    'identify_in_this_order' => [
                        '0. Did the walk end ON an item with location_flag "AssetSafety"? It is an Asset '
                        . 'Safety Wrap (see asset_safety): station_form -> resolve the station for context; '
                        . 'other_form (2004) -> stop, never resolve 2004',
                        '1. Are all pages fetched? (re-check the "x-pages" key — a missing page explains '
                            . 'a "missing" parent)',
                        "2. Is it the current ship? compare with GET /characters/{id}/ship's ship_item_id",
                        '3. Structure: GET /universe/structures/{id} WITH the character token (auth — a '
                        . 'tokenless/public request returns 401, not 404): 200 = name + owner_id + system_id; '
                        . '403 = the character lost access (stranded assets — items remain in the list but are '
                        . 'unreachable); 404 = structure deleted',
                        '4. NPC station: fetch SDE /npcStations/{id}.json (see neucore://doc/sde); '
                        . '200 = station data; public, no ESI token',
                    ],
                ],
            ],
            'location_flag_decoding' => [
                'ship_fit' => 'HiSlot* / MedSlot* / LoSlot* / RigSlot* = fitted ship modules (parent is a ship)',
                'drones' => 'DroneBay = fitted drones',
                'cargo' => 'Cargo = ship cargo — including REPACKED SHIPS when the parent is a freighter '
                    . '(freighters can only carry repacked ships; the entry is still a ship item and counts as a ship)',
                'hangar_station' => 'Hangar + location_type station = in a station hangar',
                'hangar_item' => 'Hangar + location_type item = inside a container item or a structure: an '
                    . 'assembled ship in a capital bay (carriers / supercarriers / titans carry fitted ships in '
                    . 'bays — the parent is itself a ship, both count) or ships docked in a structure (the parent '
                    . 'may not be in the item map — resolve via the chain-walk terminal algorithm)',
                'station_containers' => [
                    'Unlocked' => 'inside a station container (parent type 17366 Station Container / 17367 '
                        . 'Station Vault Container; the container itself sits in the station hangar)',
                    'AssetSafety' => 'see the dedicated asset_safety section — this flag marks the Asset Safety '
                        . 'Wrap CONTAINER items themselves (type 60), not ordinary cargo',
                    'trap' => 'a large item holding many modules/blueprints is usually a station container, not '
                        . 'a ship — resolve the parent type_id (POST /universe/names) before classifying',
                ],
                'other_flags' => [
                    'Specialized*Hold / Specialized*Bay' => 'industrial-ship cargo holds (repacked ships / ore)',
                    'FighterBay / FighterTube*' => 'fighter bays',
                    'StructureDeedBay' => 'structure deeds (ownership items)',
                    'CapsuleerDeliveries / Deliveries / Locked' => 'other container states',
                    'FleetHangar / ShipHangar / HangarAll' => 'structure hangar variants',
                ],
                'authoritative_list' => 'the authoritative source is the ESI OpenAPI spec (schema '
                    . 'CharactersCharacterIdAssetsGet, property location_flag). Dump the spec instead of '
                    . 'memorizing.',
            ],
            'asset_safety' => [
                'what' => 'When a structure is destroyed, its contents are moved into an "Asset Safety Wrap" '
                    . 'container. The wrap is a REAL item in the asset list: type_id 60, name '
                    . '"Asset Safety Wrap", always with location_flag "AssetSafety". Each wrap = one lost '
                    . 'structure — count wraps as loss history. A wrap still present at vetting time was '
                    . 'never claimed.',
                'forms' => [
                    'station_form' => 'location_type "station" + location_id = a station id: the wrap is '
                        . 'tied to that station (resolve SDE /npcStations/{id}.json for context; several '
                        . 'wraps can sit at one station).',
                    'other_form' => 'location_type "other" + location_id 2004: a special asset-safety '
                        . 'location. 2004 is NOT an NPC station (SDE /npcStations/2004.json -> 404). NEVER '
                        . 'send 2004 to POST /universe/names either — that ID collides with an unrelated '
                        . 'inventory type id (resolves to "ECCM - Gravimetric I") and produces garbage labels.',
                ],
                'children' => 'Items inside a wrap keep their ORIGINAL location_flag (Hangar, Deliveries, ...) '
                    . 'and point at the wrap item_id. The chain walk ends AT the wrap (it is in the item map); '
                    . 'classify by the wrap, not by the child flag.',
            ],
            'classification' => [
                'nesting_rule' => 'classify ship types across ALL entries, not just top-level ones — a Titan '
                    . 'in a hangar with full bays can carry an entire fitted fleet',
                'recipe' => 'unique type_id -> SDE /types/{id}.json (typeName + groupID) -> '
                    . 'SDE /groups/{id}.json (groupName); see neucore://doc/sde',
            ],
            'final_locations' => [
                'system' => 'ship in flight — where the player actually operates',
                'structure' => 'terminal structure_id -> GET /universe/structures/{id} (auth) -> owner_id -> '
                    . 'resolve owner corp. A 403 is information, not an error: the character can no longer see '
                    . 'that structure (removed / kicked / changed corps) and the asset is stranded there — '
                    . 'identify the structure from the character notifications (structure join/leave/ACL texts) '
                    . 'or the zKillboard structure page, then use the last known owning corp',
                'station' => 'NPC station context from SDE /npcStations/{id}.json; inspect the JSON '
                    . 'because SDE fields can differ from ESI (see neucore://doc/sde)',
            ],
            'related_endpoints' => [
                'current_ship' => 'GET /characters/{id}/ship -> ship_item_id + ship_type_id (sanity '
                    . 'anchor: the current ship must appear in the asset list)',
                'asset_names' => 'POST /characters/{id}/assets/names — body: 1-1000 unique item_ids -> '
                    . '[{item_id, name}] (named singletons)',
                'asset_locations' => 'POST /characters/{id}/assets/locations — body: item_ids -> '
                    . '[{item_id, position{x,y,z}}] (in-space items / exact slot inside containers)',
                'universe_structures' => 'GET /universe/structures/{id} — AUTH '
                    . '(scope esi-universe.read_structures.v1; tokenless request -> 401) — 200 object: '
                    . 'name, owner_id, position, solar_system_id, type_id (NOTE: solar_system_id, NOT '
                    . 'system_id). 403 body {"error":"Forbidden"} = character lost access; '
                    . '404 = deleted/unknown. Save the raw body to raw/authed-{char}-structure-{id}.json',
                'sde_npc_stations' => 'GET /npcStations/{id}.json — public SDE NPC station JSON; '
                    . 'use the versioned SDE base URL from neucore://doc/sde',
            ],
        ];
    }
}
