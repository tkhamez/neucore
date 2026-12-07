/**
 * API mapping tables for the EntityRelationEdit component (the group/app/watchlist/role
 * relation editor): which generated API method serves each (type, contentType) table, and
 * how entities are added to and removed from the relations.
 *
 * The entries hold the API methods bound to their shared instances (from the NeucoreApi
 * module), so the component can call them through callApi() like every other call site.
 * The `params` objects map the generated request parameter names to the values the
 * component provides (its "typeId"/"typeName" properties or the affected entity's "id").
 */
import Data from "./Data";
import {apis} from "./NeucoreApi";

/**
 * Converts the app role names to the {id, name} objects the table renders, dropping the
 * internal "app" role.
 *
 * @param {string[]} roles
 * @returns {{id: string, name: string}[]}
 */
export function toRoleObjects(roles) {
    return roles.filter(role => role !== "app").map(role => ({id: role, name: role}));
}

/**
 * Table content per (type, contentType), for EntityRelationEdit.getTableContent().
 * Keys are "Type|contentType"; the bare type key (Role) is a fallback, matching the
 * type for any contentType (as the old component code did).
 *
 * method: the API method to call (bound, see module header).
 * param:  which component property to pass ("typeId" by default, "typeName" for Role).
 * transform: optional data -> table rows (default: the raw data).
 */
export const TABLE_CONTENT = {
    "Group|managers": {method: apis.group.userGroupManagers.bind(apis.group)},
    "Group|corporations": {method: apis.group.corporations.bind(apis.group)},
    "Group|alliances": {method: apis.group.alliances.bind(apis.group)},
    "Group|requiredGroups": {method: apis.group.requiredGroups.bind(apis.group)},
    "Group|forbiddenGroups": {method: apis.group.userGroupForbiddenGroups.bind(apis.group)},
    "App|managers": {method: apis.app.userAppManagers.bind(apis.app)},
    "App|groups": {method: apis.app.userAppShow.bind(apis.app), transform: data => data.groups},
    "App|roles": {
        method: apis.app.userAppShow.bind(apis.app),
        transform: data => toRoleObjects(data.roles)
    },
    "App|eveLogins": {method: apis.app.userAppShow.bind(apis.app), transform: data => data.eveLogins},
    "App|corporations": {
        method: apis.app.userAppShow.bind(apis.app),
        transform: data => data.corporations || []
    },
    "App|accessGroups": {
        method: apis.app.userAppShow.bind(apis.app),
        transform: data => data.accessGroups || []
    },
    "Player|groups": {method: apis.player.showById.bind(apis.player)},
    "Corporation|groups": {method: apis.corporation.getGroupsTracking.bind(apis.corporation)},
    "Watchlist|groups": {method: apis.watchlist.watchlistGroupList.bind(apis.watchlist)},
    "Watchlist|groupsManage": {method: apis.watchlist.watchlistManagerGroupList.bind(apis.watchlist)},
    "Watchlist|alliances": {method: apis.watchlist.watchlistAllianceList.bind(apis.watchlist)},
    "Watchlist|corporations": {method: apis.watchlist.watchlistCorporationList.bind(apis.watchlist)},
    "WatchlistKicklist|alliances": {
        method: apis.watchlist.watchlistKicklistAllianceList.bind(apis.watchlist)
    },
    "WatchlistKicklist|corporations": {
        method: apis.watchlist.watchlistKicklistCorporationList.bind(apis.watchlist)
    },
    "WatchlistAllowlist|alliances": {
        method: apis.watchlist.watchlistAllowlistAllianceList.bind(apis.watchlist)
    },
    "WatchlistAllowlist|corporations": {
        method: apis.watchlist.watchlistAllowlistCorporationList.bind(apis.watchlist)
    },
    // Fallback for any contentType (the role editor renders the required groups):
    Role: {method: apis.role.userRoleRequiredGroups.bind(apis.role), param: "typeName"}
};

export const RELATION_MUTATION = {
    "App|groups": {
        add: {
            method: apis.app.userAppAddGroup.bind(apis.app),
            params: {id: "typeId", gid: "id"}
        },
        remove: {
            method: apis.app.userAppRemoveGroup.bind(apis.app),
            params: {id: "typeId", gid: "id"}
        }
    },
    "App|roles": {
        add: {
            method: apis.app.userAppAddRole.bind(apis.app),
            params: {id: "typeId", name: "id"}
        },
        remove: {
            method: apis.app.userAppRemoveRole.bind(apis.app),
            params: {id: "typeId", name: "id"}
        }
    },
    "App|eveLogins": {
        add: {
            method: apis.app.userAppAddEveLogin.bind(apis.app),
            params: {id: "typeId", eveLoginId: "id"}
        },
        remove: {
            method: apis.app.userAppRemoveEveLogin.bind(apis.app),
            params: {id: "typeId", eveLoginId: "id"}
        }
    },
    "App|corporations": {
        add: {
            method: apis.app.userAppAddCorporation.bind(apis.app),
            params: {id: "typeId", corporationId: "id"}
        },
        remove: {
            method: apis.app.userAppRemoveCorporation.bind(apis.app),
            params: {id: "typeId", corporationId: "id"}
        }
    },
    "App|accessGroups": {
        add: {
            method: apis.app.userAppAddAccessGroup.bind(apis.app),
            params: {id: "typeId", groupId: "id"}
        },
        remove: {
            method: apis.app.userAppRemoveAccessGroup.bind(apis.app),
            params: {id: "typeId", groupId: "id"}
        }
    },
    "App|managers": {
        add: {
            method: apis.app.userAppAddManager.bind(apis.app),
            params: {id: "typeId", pid: "id"},
            on400: Data.messages.errorRoleRequiredGroup
        },
        remove: {
            method: apis.app.userAppRemoveManager.bind(apis.app),
            params: {id: "typeId", pid: "id"}
        }
    },
    Player: {
        add: {
            method: apis.group.addMember.bind(apis.group),
            params: {id: "id", pid: "typeId"},
            on400: Data.messages.errorRequiredForbiddenGroup
        },
        remove: {
            method: apis.group.removeMember.bind(apis.group),
            params: {id: "id", pid: "typeId"}
        }
    },
    "Group|corporations": {
        add: {
            method: apis.corporation.userCorporationAddGroup.bind(apis.corporation),
            params: {id: "id", gid: "typeId"}
        },
        remove: {
            method: apis.corporation.userCorporationRemoveGroup.bind(apis.corporation),
            params: {id: "id", gid: "typeId"}
        }
    },
    "Group|alliances": {
        add: {
            method: apis.alliance.addGroup.bind(apis.alliance),
            params: {id: "id", gid: "typeId"}
        },
        remove: {
            method: apis.alliance.removeGroup.bind(apis.alliance),
            params: {id: "id", gid: "typeId"}
        }
    },
    "Group|requiredGroups": {
        add: {
            method: apis.group.addRequiredGroup.bind(apis.group),
            params: {id: "typeId", groupId: "id"}
        },
        remove: {
            method: apis.group.removeRequiredGroup.bind(apis.group),
            params: {id: "typeId", groupId: "id"}
        }
    },
    "Group|forbiddenGroups": {
        add: {
            method: apis.group.userGroupAddForbiddenGroup.bind(apis.group),
            params: {id: "typeId", groupId: "id"}
        },
        remove: {
            method: apis.group.userGroupRemoveForbiddenGroup.bind(apis.group),
            params: {id: "typeId", groupId: "id"}
        }
    },
    "Group|managers": {
        add: {
            method: apis.group.userGroupAddManager.bind(apis.group),
            params: {id: "typeId", pid: "id"},
            on400: Data.messages.errorRoleRequiredGroup
        },
        remove: {
            method: apis.group.userGroupRemoveManager.bind(apis.group),
            params: {id: "typeId", pid: "id"}
        }
    },
    Corporation: {
        add: {
            method: apis.corporation.addGroupTracking.bind(apis.corporation),
            params: {id: "typeId", groupId: "id"}
        },
        remove: {
            method: apis.corporation.removeGroupTracking.bind(apis.corporation),
            params: {id: "typeId", groupId: "id"}
        }
    },
    "Watchlist|groups": {
        add: {
            method: apis.watchlist.watchlistGroupAdd.bind(apis.watchlist),
            params: {id: "typeId", group: "id"}
        },
        remove: {
            method: apis.watchlist.watchlistGroupRemove.bind(apis.watchlist),
            params: {id: "typeId", group: "id"}
        }
    },
    "Watchlist|groupsManage": {
        add: {
            method: apis.watchlist.watchlistManagerGroupAdd.bind(apis.watchlist),
            params: {id: "typeId", group: "id"}
        },
        remove: {
            method: apis.watchlist.watchlistManagerGroupRemove.bind(apis.watchlist),
            params: {id: "typeId", group: "id"}
        }
    },
    "Watchlist|alliances": {
        add: {
            method: apis.watchlist.watchlistAllianceAdd.bind(apis.watchlist),
            params: {id: "typeId", alliance: "id"}
        },
        remove: {
            method: apis.watchlist.watchlistAllianceRemove.bind(apis.watchlist),
            params: {id: "typeId", alliance: "id"}
        }
    },
    "Watchlist|corporations": {
        add: {
            method: apis.watchlist.watchlistCorporationAdd.bind(apis.watchlist),
            params: {id: "typeId", corporation: "id"}
        },
        remove: {
            method: apis.watchlist.watchlistCorporationRemove.bind(apis.watchlist),
            params: {id: "typeId", corporation: "id"}
        }
    },
    "WatchlistKicklist|alliances": {
        add: {
            method: apis.watchlist.watchlistKicklistAllianceAdd.bind(apis.watchlist),
            params: {id: "typeId", alliance: "id"}
        },
        remove: {
            method: apis.watchlist.watchlistKicklistAllianceRemove.bind(apis.watchlist),
            params: {id: "typeId", alliance: "id"}
        }
    },
    "WatchlistKicklist|corporations": {
        add: {
            method: apis.watchlist.watchlistKicklistCorporationAdd.bind(apis.watchlist),
            params: {id: "typeId", corporation: "id"}
        },
        remove: {
            method: apis.watchlist.watchlistKicklistCorporationRemove.bind(apis.watchlist),
            params: {id: "typeId", corporation: "id"}
        }
    },
    "WatchlistAllowlist|alliances": {
        add: {
            method: apis.watchlist.watchlistAllowlistAllianceAdd.bind(apis.watchlist),
            params: {id: "typeId", alliance: "id"}
        },
        remove: {
            method: apis.watchlist.watchlistAllowlistAllianceRemove.bind(apis.watchlist),
            params: {id: "typeId", alliance: "id"}
        }
    },
    "WatchlistAllowlist|corporations": {
        add: {
            method: apis.watchlist.watchlistAllowlistCorporationAdd.bind(apis.watchlist),
            params: {id: "typeId", corporation: "id"}
        },
        remove: {
            method: apis.watchlist.watchlistAllowlistCorporationRemove.bind(apis.watchlist),
            params: {id: "typeId", corporation: "id"}
        }
    },
    Role: {
        add: {
            method: apis.role.userRoleAddRequiredGroup.bind(apis.role),
            params: {roleName: "typeName", groupId: "id"}
        },
        remove: {
            method: apis.role.userRoleRemoveRequiredGroup.bind(apis.role),
            params: {roleName: "typeName", groupId: "id"}
        }
    }
};
