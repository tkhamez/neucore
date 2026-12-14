# API

Roles protect all API endpoints from the backend.

The API is documented with OpenAPI. It is available with every installation at `/api.html`.

Please note that schema properties that are not required and are of the type of another schema can
also be null. Unfortunately, this cannot be documented in this way. For example, `Character.corporation`
can be a `Corporation` object, be null or not exist at all.

## Roles Overview

<!-- toc -->

### User API

#### anonymous

This role is added automatically to every unauthenticated client (for `/api/user` endpoints, not apps),
it cannot be added to player accounts.

{anonymous}

#### user

This role is added to all player accounts.

{user}

#### user-admin

Allows a player to add and remove roles from players.

{user-admin}

#### user-manager

Allows a player to add and remove groups from any player and change the account status.

{user-manager}

#### user-chars

Allows a player to view all characters of an account.

{user-chars}

#### group-admin

Allows a player to create groups and add and remove managers or corporations and alliances.

{group-admin}

#### group-manager

Allows a player to add and remove members to his groups.  
This role is assigned automatically depending on whether the player is a manager of a group.

{group-manager}

#### plugin-admin

Allows players to create and edit plugins.

{plugin-admin}

#### statistics

Allows players to view statistics.

{statistics}

#### app-admin

Allows a player to create apps and add and remove managers and roles.

{app-admin}

#### app-manager

Allows a player to change the secret of his apps.  
This role is assigned automatically depending on whether the player is a manager of an app.

{app-manager}

#### esi

Allows a player to make an ESI request on behalf of a character from the database.

{esi}

#### settings

Allows a player to change the system settings.

{settings}

#### tracking

Allows a player to view corporation member tracking data.  
In addition, membership in a group that determines which corporation is visible is necessary.  
This role is assigned automatically based on group membership.

{tracking}

#### tracking-admin

Allows a player to change the tracking corporation/groups configuration.

{tracking-admin}

#### watchlist

Allows players to view the watchlist if they are also member of an appropriate group.  
This role is assigned automatically based on group membership.

{watchlist}

#### watchlist-manager

Allows a player to edit exemptions and settings of a watch list to which they have access.  
This role is assigned automatically based on group membership.

{watchlist-manager}

#### watchlist-admin

Allows a player to edit watchlist access.

{watchlist-admin}

### Application API

#### app

This role is added to all authenticated apps automatically. It
cannot be added to player accounts.

{app}

#### app-groups

Allows an app to get groups from a player account.

{app-groups}

#### app-chars

Allows an app to get characters from a player account.

{app-chars}

#### app-tracking

Allows an app to get corporation member tracking data.

{app-tracking}

#### app-service-accounts

Allows an app to read the service accounts (e.g. Slack or Discord) of a player account.

{app-service-accounts}

#### app-esi-login

Allows an app to receive information about tokens for EVE logins.

{app-esi-login}

#### app-esi-proxy

Allows an app to make ESI requests on behalf of a character from the database.

- Makes an ESI GET or POST request on behalf of an EVE character and returns the result. `/app/v2/esi`  
  This endpoint can also be used with OpenAPI clients generated for ESI, see [api-examples](api-examples) for more.

#### app-esi-token

Allows an app to use ESI access tokens.

{app-esi-token}

#### app-mcp

Allows an app to use the MCP server.

{app-mcp}

#### app-mcp-chars

Allows an app to use the character tools of the MCP server (find players and characters, get a
player or a character). See [MCP-Server.md](MCP-Server.md).

#### app-mcp-groups

Allows an app to use the group tools of the MCP server (get the groups of a player, get the
members of a group). See [MCP-Server.md](MCP-Server.md).

#### app-mcp-service

Allows an app to use the service tool of the MCP server (get the service accounts of a player).
See [MCP-Server.md](MCP-Server.md).

#### app-mcp-tracking

Allows an app to use the tracking tool of the MCP server (get corporation member tracking data).
See [MCP-Server.md](MCP-Server.md).

#### app-mcp-esi-proxy

Allows an app to use the ESI tool of the MCP server (make authenticated ESI requests using a
character's ESI token). See [MCP-Server.md](MCP-Server.md).
