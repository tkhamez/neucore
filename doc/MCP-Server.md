# MCP Server

<!-- toc -->

- [Tools Overview](#tools-overview)
- [Resources Overview](#resources-overview)
- [Usage](#usage)
  * [Test it manually](#test-it-manually)

<!-- tocstop -->

The MCP server provides tools that allow AI assistants to query player and corporation member
tracking data and perform authenticated EVE API (ESI) requests for each character.

This server supports only the modern stateless protocol (version 2026-07-28, SEP-2575).

## Tools Overview

All tools need the role `app-mcp` assigned to the Neucore app. Some tools need additional roles,
those are listed in the table below.

| Tool                     | Role              | Purpose                                                               |
|--------------------------|-------------------|-----------------------------------------------------------------------|
| `find_players`           | app-mcp-chars     | Search players by name (min. 3 characters, paginated) (1)             |
| `find_characters`        | app-mcp-chars     | Search characters by name (min. 3 characters, paginated) (1)          |
| `get_player`             | app-mcp-chars     | Get a player with their characters, corporation, alliance, and groups |
| `get_character`          | app-mcp-chars     | Get a single character with their corporation and alliance            |
| `get_corporation`        |                   | Get a corporation with its alliance                                   |
| `get_alliance`           |                   | Get an alliance by ID                                                 |
| `get_groups`             | app-mcp-groups    | Get groups a player belongs to                                        |
| `get_group_members`      | app-mcp-groups    | Get all players that belong to a group                                |
| `get_service_accounts`   | app-mcp-services  | Get all service accounts from active plugins for a player             |
| `get_member_tracking`    | app-mcp-tracking  | Get corporation member tracking data, with filters (2)                |
| `esi_request`            | app-mcp-esi-proxy | Make authenticated ESI API requests using a character's ESI token.    |
| `get_rate_limits`        |                   | Get remaining Neucore API rate limit quota and reset countdown        |
| `get_documentation`      |                   | Documentation overview and full docs by topic (alternative to resources) |

(1) `find_players` and `find_characters` are paginated. Each call returns `items` (up to `limit` entries,
default 20, maximum 100) and `nextCursor`. To fetch the next page, pass the `nextCursor` value as the
`cursor` parameter. `nextCursor` is `null` when there are no more results.

(2) Filters for `get_member_tracking`: active days, inactive days, token status, token status changed date,
missing character mail count, belongs to a player account.

## Resources Overview

| Resource                           | Purpose                              |
|------------------------------------|--------------------------------------|
| `neucore://doc/global-rate-limits` | Global Rate Limits documentation     |
| `neucore://doc/esi`                | ESI Overview and usage documentation |
| `neucore://doc/esi-rate-limits`    | ESI Rate Limits documentation        |
| `neucore://doc/esi-pagination`     | ESI Pagination documentation         |
| `neucore://doc/esi-assets`         | ESI Asset List — build & parse guide |
| `neucore://doc/sde`                | Static Data Export (SDE) documentation |

For clients that do not support resources, the same documentation is available through the
`get_documentation` tool: call it without a `topic` for an overview of all topics, or with a `topic` key
(`esi`, `esi-rate-limits`, `esi-pagination`, `esi-assets`, `sde`, `global-rate-limits`) for the full
documentation of that topic.

## Usage

1. Create app and token

Create a new app in Neucore with the role `app-mcp` and generate a secret for it.
Then create the token like this (see also [Documentation.md](Documentation.md#authentication)):

```bash
# bash
echo -n "<app id>:<app secret>" | base64
```

2. Configure your agent
 
- URL: `https://neucore.domain.tld/api/app/v1/mcp`
- HTTP header: `Authorization: Bearer <token>`

The model used by the agent must support tool calling.

You may need to explain how to use the EVE API to your AI agent, as they often make mistakes at first.
The ESI tool includes instructions on how to retrieve the current OpenAPI specification,
but these are often ignored.


### Test it manually

Use the token created above.

Discover server capabilities

```bash
curl -v -X POST https://neucore.domain.tld/api/app/v1/mcp \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -H "MCP-Protocol-Version: 2026-07-28" \
  -H "Mcp-Method: server/discover" \
  -d '{
    "jsonrpc":"2.0",
    "id":1,
    "method":"server/discover",
    "params":{
      "_meta":{
        "io.modelcontextprotocol/protocolVersion":"2026-07-28",
        "io.modelcontextprotocol/clientCapabilities":{}
      }
    }
  }'
```

List tools

```bash
curl -v -X POST https://neucore.domain.tld/api/app/v1/mcp \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -H "MCP-Protocol-Version: 2026-07-28" \
  -H "Mcp-Method: tools/list" \
  -d '{
    "jsonrpc":"2.0",
    "id":2,
    "method":"tools/list",
    "params":{
      "_meta":{
        "io.modelcontextprotocol/protocolVersion":"2026-07-28",
        "io.modelcontextprotocol/clientCapabilities":{}
      }
    }
  }'
```

List resources

```bash
curl -X POST https://neucore.domain.tld/api/app/v1/mcp \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -H "MCP-Protocol-Version: 2026-07-28" \
  -H "Mcp-Method: resources/list" \
  -d '{
    "jsonrpc":"2.0",
    "id":1,
    "method":"resources/list",
    "params":{
      "_meta":{
        "io.modelcontextprotocol/protocolVersion":"2026-07-28",
        "io.modelcontextprotocol/clientCapabilities":{}
      }
    }
  }'
```

Tool call - esi_request, get wallet for character 96061222

```bash
curl -v -X POST https://neucore.domain.tld/api/app/v1/mcp \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -H "MCP-Protocol-Version: 2026-07-28" \
  -H "Mcp-Method: tools/call" \
  -H "Mcp-Name: esi_request" \
  -d '{
    "jsonrpc":"2.0",
    "id":3,
    "method":"tools/call",
    "params":{
      "name":"esi_request",
      "arguments":{
        "characterId":96061222,
        "path":"/characters/96061222/wallet"
      },
      "_meta":{
        "io.modelcontextprotocol/protocolVersion":"2026-07-28",
        "io.modelcontextprotocol/clientCapabilities":{}
      }
    }
  }'
```

Read resource

```bash
curl -X POST https://neucore.domain.tld/api/app/v1/mcp \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -H "MCP-Protocol-Version: 2026-07-28" \
  -H "Mcp-Method: resources/read" \
  -H "Mcp-Name: neucore://doc/esi-rate-limits" \
  -d '{
    "jsonrpc":"2.0",
    "id":2,
    "method":"resources/read",
    "params":{
      "uri":"neucore://doc/esi-rate-limits",
      "_meta":{
        "io.modelcontextprotocol/protocolVersion":"2026-07-28",
        "io.modelcontextprotocol/clientCapabilities":{}
      }
    }
  }'
```
