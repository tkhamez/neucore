[![Ask DeepWiki](https://deepwiki.com/badge.svg)](https://deepwiki.com/tkhamez/neucore)
[![Discord](https://badgen.net/badge/icon/discord?icon=discord&label)](https://discord.gg/memUh56u8z)
[![Docker](https://img.shields.io/badge/dockerhub-images-important.svg?logo=Docker)](https://hub.docker.com/r/tkhamez/neucore)
[![Test Backend](https://github.com/tkhamez/neucore/actions/workflows/test-backend.yml/badge.svg)](https://github.com/tkhamez/neucore/actions/workflows/test-backend.yml)
[![Test Frontend](https://github.com/tkhamez/neucore/actions/workflows/test-frontend.yml/badge.svg)](https://github.com/tkhamez/neucore/actions/workflows/test-frontend.yml)
[![Coverage](https://sonarcloud.io/api/project_badges/measure?project=tkhamez_neucore&metric=coverage)](https://sonarcloud.io/summary/overall?id=tkhamez_neucore)
[![Maintainability Rating](https://sonarcloud.io/api/project_badges/measure?project=tkhamez_neucore&metric=sqale_rating)](https://sonarcloud.io/summary/overall?id=tkhamez_neucore)
[![CII Best Practices](https://bestpractices.coreinfrastructure.org/projects/4573/badge)](https://bestpractices.coreinfrastructure.org/projects/4573)
[![Open Hub](https://www.openhub.net/p/neucore/widgets/project_thin_badge?format=gif)](https://www.openhub.net/p/neucore/)

<img align="right" width="35%" src="setup/logo.svg" alt="Neucore logo">

# Neucore - Alliance Core Services

<!-- toc -->

- [Overview](#overview)
- [Getting started](#getting-started)
  * [Installation](#installation)
  * [First Login and Customisation](#first-login-and-customisation)
  * [Setting up Member Tracking and Watchlists](#setting-up-member-tracking-and-watchlists)
- [Plugins and related Software](#plugins-and-related-software)
- [Final Notes](#final-notes)

<!-- tocstop -->

## Overview

Neucore is a central identity and access management system for EVE Online communities.

It is a web application enabling organisations to manage player identities, automate group 
memberships, provide a unified API for external tools, including 
[ESI](https://developers.eveonline.com/api-explorer) access, and leverage AI assistant tools 
via an MCP server.

Main features:

- Management of group memberships, manually and with various ways to automate membership
- [API](doc/API.md) for various data including an ESI proxy for all characters
- [MCP server](doc/MCP-Server.md) for AI assistants to query data, including from ESI
- [Plugin](doc/Plugins.md) system for service registration (e.g. Discord, Mumble) and general purposes
- Corporation member tracking and character watchlists
- ... [and much more](doc/Documentation.md#features)

For more information, see the [doc](doc/README.md) directory, which also contains some 
[screenshots](doc/screenshots/README.md).

## Getting started

### Installation

See [doc/Install.md](doc/Install.md) for installation instructions.

### First Login and Customisation

- Login with an EVE character to create an account.
- Open a console and run `backend/bin/console make-admin 1`.
- Navigate to *Admin → Settings* and change texts, links and images that are specific to your installation.

### Setting up Member Tracking and Watchlists

Group for permissions
- Go to Administration → Groups, create a new group and add yourself as a manager.
- Go to Management → Groups, select the new group and add yourself as a member.

Member Tracking
- Click the "Add additional ESI tokens" button on the home page, and then use the "core.tracking" login button
  to log in a character with the director role for your corporation.
- Open a console and run `backend/bin/console update-member-tracking`.
- Go to Administration → Tracking, select your corporation and add a group you are a member of.
- Go to Member Data → Member Tracking and select your corporation.

Watchlist
- Go to Administration → Watchlist and add a new watchlist. Open the "View" and "Manage" tabs and add your group.
- Go to Member Data → Watchlist → Settings and add alliances and/or corporations for watching.

## Plugins and related Software

See also [Plugin](doc/Plugins.md) documentation.

Plugins:

- Discord auth: [neucore-discord-plugin](https://github.com/tkhamez/neucore-discord-plugin)
- Mumble auth: [neucore-mumble-plugin](https://github.com/tkhamez/neucore-mumble-plugin)
- General plugin example [neucore-example-plugin](https://github.com/tkhamez/neucore-example-plugin)
- Brave Collective [Slack](https://github.com/bravecollective/neucore-plugin-slack)

Software that uses the Neucore API:

- [EVE Recruitment](https://github.com/bravecollective/eve-recruitment) - EVE Online Recruitment application.
- [EVE-SRP](https://github.com/tkhamez/eve-srp) A ship replacement programme application with a provider for Neucore.
- [Eve Overseer](https://github.com/1adog1/eve-overseer) A fleet participation tracking application.
- [Eve Pingboard](https://github.com/cmd-johnson/eve-pingboard) Pings/Timers/Calendar.
- [finance-check](https://github.com/tkhamez/finance-check) Tax information from corporation wallets.
- [slack-channel-manage](https://github.com/bravecollective/slack-channel-manage) A Slack app to
  manage channel members based on Neucore groups.
- [DokuWiki auth plugin](https://github.com/bravecollective/wiki-authneucore).
- [Neucore connector boilerplate example](https://github.com/bravecollective/neucore-connector-boilerplate)
  An example PHP application that uses EVE SSO and Neucore groups for access control.

OpenAPI clients for the Neucore API:

- [PHP](https://github.com/bravecollective/neucore-api-php)
- [Python](https://github.com/bravecollective/neucore-api-python)
- [Go](https://github.com/bravecollective/neucore-api-go)

## Final Notes

**Contact**

If you have any questions or feedback, you can join the
[Neucore Discord Server](https://discord.gg/memUh56u8z).

**Donations**

If you want to support the development of this application, you can send ISK to the character `Tian Khamez` so 
I can spend more time coding instead of earning ISK in the game ;).

**Report Vulnerabilities**

Vulnerabilities can be reported privately to tkhamez@gmail.com.

**Origin**

The software was originally developed for the [Brave Collective](https://www.bravecollective.com),
when the old API was shut down, and we had to replace our Core system.

This is also where the name "Neucore" (new Core) comes from.

**Copyright notice**

Neucore is licenced under the [MIT licence](LICENSE).

EVE Online® and all related logos and other elements are trademarks of
[Fenris Creations](https://fenriscreations.com/).
