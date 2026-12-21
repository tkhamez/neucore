// noinspection DuplicatedCode

import {beforeEach, describe, expect, it, vi} from "vitest";
import EntityRelationEdit from "../../../src/components/EntityRelationEdit.vue";
import Data from "../../../src/classes/Data.js";
import {flushPromises, mountWithGlobals} from "../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

const managersData = [{id: 5, name: "Manager One"}];
const groupsData = [{id: 9, name: "Group One"}];
const eveLoginsData = [{id: 77, login: "test.login", characterName: "Test Character"}];
const corporationsData = [{id: 21, name: "Corporation One", ticker: "ONE"}];
const alliancesData = [{id: 31, name: "Alliance One", ticker: "ALL"}];
const playerData = {id: 7, name: "Test Account", groups: groupsData};
const directorsData = [{playerId: 1, name: "Director One"}];
const selectData = [
    {id: 9, name: "Group One"},
    {id: 10, name: "Group Two"},
    {id: 11, name: "Group Three"},
];

function mountEntityRelationEdit(props, storeOverrides) {
    return mountWithGlobals(EntityRelationEdit, {
        props: {
            type: "",
            contentType: "",
            ...props,
        },
        store: storeOverrides,
        global: {
            stubs: {Multiselect: true, CharacterSearch: true, CharacterResult: true},
        },
    });
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

function collectPlayerChanges(emitter) {
    const events = [];
    emitter.on("playerChange", () => events.push("playerChange"));
    return events;
}

describe("EntityRelationEdit.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("table accessible name", () => {
        it("includes the content type and numeric entity ID", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountEntityRelationEdit({
                type: "Watchlist",
                contentType: "corporations",
                typeId: 7,
            });
            await flushPromises();

            expect(wrapper.find("table").attributes("aria-label")).toBe(
                "Corporations already added to Watchlist #7"
            );
        });

        it("uses the role name instead of a numeric entity ID", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({
                type: "Role",
                contentType: "requiredGroups",
                typeName: "user-chars",
            });
            await flushPromises();

            expect(wrapper.find("table").attributes("aria-label")).toBe(
                "Required groups already added to user-chars"
            );
        });
    });

    /**
     * Characterisation tests for getSelectContent() in
     * src/components/EntityRelationEdit.vue.
     *
     * They pin down the current behaviour of the dynamic API dispatch
     * (`api[method].apply(…)`): which method of which API class is called for
     * each (type, contentType) combination, which combinations make no API call
     * at all (Ajax search, static role list, unsupported types), that the select
     * content is reset before loading, and that errors are handled silently.
     *
     * The component is mounted without typeId/typeName, so mounted() runs only
     * getSelectContent() — getTableContent(), getWithGroups() and fetchDirector()
     * are not involved.
     */
    describe("getSelectContent()", () => {
        it("loads the group managers for Group", async () => {
            respondApi(null, managersData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "managers"});
            await flushPromises();

            expect(calls).toEqual([
                {className: "PlayerApi", method: "groupManagers", args: []},
            ]);
            expect(wrapper.vm.selectContentLoaded).toEqual(managersData);
        });

        it("loads the app managers for App", () => {
            respondApi(null, managersData, 200);
            mountEntityRelationEdit({type: "App", contentType: "managers"});

            expect(calls).toEqual([
                {className: "PlayerApi", method: "appManagers", args: []},
            ]);
        });

        it("makes no API call for managers of other types", () => {
            const {wrapper} = mountEntityRelationEdit({type: "Player", contentType: "managers"});

            expect(calls.length).toBe(0);
            expect(wrapper.vm.selectContentLoaded).toEqual([]);
        });

        it("makes no API call for corporations (Ajax search instead)", () => {
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "corporations"});

            expect(calls.length).toBe(0);
            expect(wrapper.vm.selectContentLoaded).toEqual([]);
        });

        it("makes no API call for alliances (Ajax search instead)", () => {
            const {wrapper} = mountEntityRelationEdit({type: "Watchlist", contentType: "alliances"});

            expect(calls.length).toBe(0);
            expect(wrapper.vm.selectContentLoaded).toEqual([]);
        });

        it("loads all groups for App groups", () => {
            respondApi(null, groupsData, 200);
            mountEntityRelationEdit({type: "App", contentType: "groups"});

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
            ]);
        });

        it("loads all groups for Watchlist groupsManage", () => {
            respondApi(null, groupsData, 200);
            mountEntityRelationEdit({type: "Watchlist", contentType: "groupsManage"});

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
            ]);
        });

        it("makes no API call for groups of unsupported types", () => {
            const {wrapper} = mountEntityRelationEdit({type: "WatchlistKicklist", contentType: "groups"});

            expect(calls.length).toBe(0);
            expect(wrapper.vm.selectContentLoaded).toEqual([]);
        });

        it("sets the static role list without an API call", () => {
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "roles"});

            expect(calls.length).toBe(0);
            expect(wrapper.vm.selectContentLoaded).toEqual([
                {id: "app-groups", name: "app-groups"},
                {id: "app-chars", name: "app-chars"},
                {id: "app-tracking", name: "app-tracking"},
                {id: "app-services", name: "app-services"},
                {id: "app-esi-login", name: "app-esi-login"},
                {id: "app-esi-proxy", name: "app-esi-proxy"},
                {id: "app-esi-token", name: "app-esi-token"},
                {id: "app-mcp", name: "app-mcp"},
                {id: "app-mcp-chars", name: "app-mcp-chars"},
                {id: "app-mcp-groups", name: "app-mcp-groups"},
                {id: "app-mcp-services", name: "app-mcp-services"},
                {id: "app-mcp-tracking", name: "app-mcp-tracking"},
                {id: "app-mcp-esi-proxy", name: "app-mcp-esi-proxy"},
            ]);
        });

        it("loads the EVE logins for eveLogins", async () => {
            respondApi(null, eveLoginsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Corporation", contentType: "eveLogins"});
            await flushPromises();

            expect(calls).toEqual([
                {className: "SettingsApi", method: "userSettingsEveLoginList", args: []},
            ]);
            expect(wrapper.vm.selectContentLoaded).toEqual(eveLoginsData);
        });

        it("makes no API call for unknown content types", () => {
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "bogus"});

            expect(calls.length).toBe(0);
            expect(wrapper.vm.selectContentLoaded).toEqual([]);
        });

        it("resets the select content and stays silent when the request fails", () => {
            respondApi(null, managersData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Group", contentType: "managers"});
            const messages = collectMessages(emitter);
            respondApi("Error", null, 403);

            wrapper.vm.getSelectContent();

            expect(calls.length).toBe(2);
            expect(wrapper.vm.selectContentLoaded).toEqual([]);
            expect(messages).toEqual([]);
        });
    });

    /**
     * Characterisation tests for getTableContent() in
     * src/components/EntityRelationEdit.vue.
     *
     * They pin down the current behaviour of the dynamic API dispatch
     * (`api[method].apply(…)`): which method of which API class is called for
     * each (type, contentType) combination, which parameter is passed (typeId,
     * except Role → typeName), how the response is transformed into
     * tableContent, that combinations without a matching method make no API
     * call, that the table content is reset before loading, and that errors
     * are handled silently (Player additionally emits activePlayer with null).
     *
     * The component is mounted with type/contentType but without typeId, so
     * mounted() runs only getSelectContent(). Setting typeId afterwards
     * triggers the typeId watcher, which calls getTableContent() (and
     * fetchDirector() for Corporation groups) — the same sequence the app
     * runs when a parent sets the entity. getWithGroups() is not part of
     * this flow (only mounted() and the contentType watcher call it).
     */
    describe("getTableContent()", () => {

        it("loads the group managers for Group", async () => {
            respondApi(null, managersData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "managers"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "PlayerApi", method: "groupManagers", args: []},
                {className: "GroupApi", method: "userGroupManagers", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(managersData);
        });

        it("loads the app managers for App", async () => {
            respondApi(null, managersData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "managers"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "PlayerApi", method: "appManagers", args: []},
                {className: "AppApi", method: "userAppManagers", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(managersData);
        });

        it("loads the group corporations for Group", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "corporations", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(corporationsData);
        });

        it("loads the group alliances for Group", async () => {
            respondApi(null, alliancesData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "alliances"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "alliances", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(alliancesData);
        });

        it("loads the app groups and takes data.groups", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "groups"});
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {groups: groupsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
        });

        it("loads the app roles, converts them to objects and drops the app role", async () => {
            respondApi(null, {roles: ["app", "tracking", "mcp"]}, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "roles"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual([
                {id: "tracking", name: "tracking"},
                {id: "mcp", name: "mcp"},
            ]);
        });

        it("loads the app EVE logins and takes data.eveLogins", async () => {
            respondApi(null, eveLoginsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "eveLogins"});
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {eveLogins: eveLoginsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "SettingsApi", method: "userSettingsEveLoginList", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(eveLoginsData);
        });

        it("loads the app corporations and takes data.corporations", async () => {
            respondApi(null, {corporations: corporationsData}, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(corporationsData);
        });

        it("falls back to an empty list when the app response has no corporations", async () => {
            respondApi(null, {}, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(wrapper.vm.tableContent).toEqual([]);
        });

        it("loads the app access groups and takes data.accessGroups", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "accessGroups"});
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {accessGroups: groupsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
        });

        it("falls back to an empty list when the app response has no access groups", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "accessGroups"});
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(wrapper.vm.tableContent).toEqual([]);
        });

        it("loads the player groups and passes the full data to the parent", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Player", contentType: "groups"});
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, playerData, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "PlayerApi", method: "showById", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
            expect(wrapper.emitted("activePlayer")).toEqual([[playerData]]);
        });

        it("loads the required groups for Group", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "requiredGroups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "GroupApi", method: "requiredGroups", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
        });

        it("loads the forbidden groups for Group", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "forbiddenGroups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "GroupApi", method: "userGroupForbiddenGroups", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
        });

        it("loads the tracking groups for Corporation", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Corporation", contentType: "groups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "CorporationApi", method: "getGroupsTracking", args: [{id: 7}]},
                {className: "CorporationApi", method: "corporationTrackingDirector", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
        });

        it("loads the groups for Watchlist", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Watchlist", contentType: "groups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "WatchlistApi", method: "watchlistGroupList", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
        });

        it("loads the manager groups for Watchlist", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Watchlist", contentType: "groupsManage"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "WatchlistApi", method: "watchlistManagerGroupList", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
        });

        it("loads the alliances for Watchlist", async () => {
            respondApi(null, alliancesData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Watchlist", contentType: "alliances"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistAllianceList", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(alliancesData);
        });

        it("loads the corporations for Watchlist", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Watchlist", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistCorporationList", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(corporationsData);
        });

        it("loads the alliances for WatchlistKicklist", async () => {
            respondApi(null, alliancesData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "WatchlistKicklist", contentType: "alliances"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistKicklistAllianceList", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(alliancesData);
        });

        it("loads the corporations for WatchlistKicklist", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "WatchlistKicklist", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistKicklistCorporationList", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(corporationsData);
        });

        it("loads the alliances for WatchlistAllowlist", async () => {
            respondApi(null, alliancesData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "WatchlistAllowlist", contentType: "alliances"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistAllowlistAllianceList", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(alliancesData);
        });

        it("loads the corporations for WatchlistAllowlist", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "WatchlistAllowlist", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistAllowlistCorporationList", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(corporationsData);
        });

        it("loads the required groups for Role using the type name as parameter", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Role", contentType: "groups"});

            await wrapper.setProps({typeName: "user-chars"});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "RoleApi", method: "userRoleRequiredGroups", args: [{roleName: "user-chars"}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
        });

        it("makes no API call for player managers", async () => {
            const {wrapper} = mountEntityRelationEdit({type: "Player", contentType: "managers"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls.length).toBe(0);
            expect(wrapper.vm.tableContent).toEqual([]);
        });

        it("stays silent and keeps the table empty when the request fails", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Group", contentType: "managers"});
            const messages = collectMessages(emitter);

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "PlayerApi", method: "groupManagers", args: []},
                {className: "GroupApi", method: "userGroupManagers", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual([]);
            expect(messages).toEqual([]);
        });

        it("emits an empty active player when the player request fails", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Player", contentType: "groups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "PlayerApi", method: "showById", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.tableContent).toEqual([]);
            expect(wrapper.emitted("activePlayer")).toEqual([[null]]);
        });

        it("resets the table content on a subsequent failed request", async () => {
            respondApi(null, managersData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "managers"});
            await wrapper.setProps({typeId: 7});
            await flushPromises();
            respondApi("Error", null, 403);

            wrapper.vm.getTableContent();

            expect(calls.length).toBe(3);
            expect(wrapper.vm.tableContent).toEqual([]);
        });
    });

    /**
     * Characterisation tests for getWithGroups() in
     * src/components/EntityRelationEdit.vue.
     *
     * They pin down the current behaviour of the dynamic API dispatch
     * (`api[method].apply(…)`): the method only runs for Group — corporations
     * → CorporationApi.userCorporationWithGroups, alliances →
     * AllianceApi.withGroups, any other content type → no call — and passes
     * no entity parameter, that the loaded list is stored in withGroups, that
     * the list is reset before loading, and that errors are handled silently.
     *
     * The component is mounted with type, contentType and typeId, so mounted()
     * runs the full load sequence (getSelectContent, getTableContent,
     * getWithGroups, fetchDirector) — the same sequence the app runs when a
     * parent renders the component for an existing entity.
     */
    describe("getWithGroups()", () => {

        it("loads the corporations with groups for Group when mounted", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "corporations", typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "corporations", args: [{id: 7}]},
                {className: "CorporationApi", method: "userCorporationWithGroups", args: []},
            ]);
            expect(wrapper.vm.withGroups).toEqual(corporationsData);
        });

        it("loads the alliances with groups for Group when mounted", async () => {
            respondApi(null, alliancesData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "alliances", typeId: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "alliances", args: [{id: 7}]},
                {className: "AllianceApi", method: "withGroups", args: []},
            ]);
            expect(wrapper.vm.withGroups).toEqual(alliancesData);
        });

        it("makes no withGroups call for corporations of other types", () => {
            respondApi(null, {corporations: corporationsData}, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "corporations", typeId: 7});

            expect(calls).toEqual([
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.withGroups).toEqual([]);
        });

        it("makes no withGroups call for other content types of Group", () => {
            respondApi(null, managersData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "managers", typeId: 7});

            expect(calls).toEqual([
                {className: "PlayerApi", method: "groupManagers", args: []},
                {className: "GroupApi", method: "userGroupManagers", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.withGroups).toEqual([]);
        });

        it("stays silent and keeps the list empty when the request fails", () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Group", contentType: "alliances", typeId: 7});
            const messages = collectMessages(emitter);

            expect(calls).toEqual([
                {className: "GroupApi", method: "alliances", args: [{id: 7}]},
                {className: "AllianceApi", method: "withGroups", args: []},
            ]);
            expect(wrapper.vm.withGroups).toEqual([]);
            expect(messages).toEqual([]);
        });

        it("resets the list on a subsequent failed request", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "corporations", typeId: 7});
            await flushPromises();
            respondApi("Error", null, 403);

            wrapper.vm.getWithGroups();

            expect(calls.length).toBe(3);
            expect(wrapper.vm.withGroups).toEqual([]);
        });
    });

    /**
     * Characterisation tests for addOrRemoveEntityToEntity() in
     * src/components/EntityRelationEdit.vue.
     *
     * They pin down the current behaviour of the dynamic API dispatch
     * (`api[method].apply(…)` via the module-level callApi() helper): which
     * method of which API class is called for each (type, contentType)
     * combination when adding and when removing, which parameters are
     * passed (the type ID plus the entity ID, with Role using the type
     * name), the HTTP 400 warning
     * messages (without a table refresh), silent handling of other errors,
     * and the post-success side effects (playerChange event, getWithGroups()
     * for Group corporations/alliances, table refresh via getTableContent()).
     *
     * The component is mounted with type/contentType, typeId is set
     * afterwards (typeId watcher: getTableContent + fetchDirector), and the
     * method under test is then called directly. The routing tests use a
     * failing response, so no refresh runs and the recorded calls after the
     * baseline are exactly the add and remove calls.
     */
    describe("addOrRemoveEntityToEntity()", () => {

        it("adds and removes groups of an App", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "groups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddGroup", args: [{id: 7, gid: 9}]},
                {className: "AppApi", method: "userAppRemoveGroup", args: [{id: 7, gid: 9}]},
            ]);
        });

        it("adds and removes roles of an App", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "roles"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity("tracking", "add");
            wrapper.vm.addOrRemoveEntityToEntity("tracking", "remove");

            expect(calls).toEqual([
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddRole", args: [{id: 7, name: "tracking"}]},
                {className: "AppApi", method: "userAppRemoveRole", args: [{id: 7, name: "tracking"}]},
            ]);
        });

        it("adds and removes EVE logins of an App", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "eveLogins"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(77, "add");
            wrapper.vm.addOrRemoveEntityToEntity(77, "remove");

            expect(calls).toEqual([
                {className: "SettingsApi", method: "userSettingsEveLoginList", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddEveLogin", args: [{id: 7, eveLoginId: 77}]},
                {className: "AppApi", method: "userAppRemoveEveLogin", args: [{id: 7, eveLoginId: 77}]},
            ]);
        });

        it("adds and removes corporations of an App", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(21, "add");
            wrapper.vm.addOrRemoveEntityToEntity(21, "remove");

            expect(calls).toEqual([
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddCorporation", args: [{id: 7, corporationId: 21}]},
                {className: "AppApi", method: "userAppRemoveCorporation", args: [{id: 7, corporationId: 21}]},
            ]);
        });

        it("adds and removes access groups of an App", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "accessGroups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddAccessGroup", args: [{id: 7, groupId: 9}]},
                {className: "AppApi", method: "userAppRemoveAccessGroup", args: [{id: 7, groupId: 9}]},
            ]);
        });

        it("adds and removes managers of an App", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "managers"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(5, "add");
            wrapper.vm.addOrRemoveEntityToEntity(5, "remove");

            expect(calls).toEqual([
                {className: "PlayerApi", method: "appManagers", args: []},
                {className: "AppApi", method: "userAppManagers", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddManager", args: [{id: 7, pid: 5}]},
                {className: "AppApi", method: "userAppRemoveManager", args: [{id: 7, pid: 5}]},
            ]);
        });

        it("adds and removes groups of a player (the group ID as the pid parameter)", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Player", contentType: "groups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "PlayerApi", method: "showById", args: [{id: 7}]},
                {className: "GroupApi", method: "addMember", args: [{id: 9, pid: 7}]},
                {className: "GroupApi", method: "removeMember", args: [{id: 9, pid: 7}]},
            ]);
        });

        it("adds and removes corporations of a group (corporation ID as first parameter)", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(21, "add");
            wrapper.vm.addOrRemoveEntityToEntity(21, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "corporations", args: [{id: 7}]},
                {className: "CorporationApi", method: "userCorporationAddGroup", args: [{id: 21, gid: 7}]},
                {className: "CorporationApi", method: "userCorporationRemoveGroup", args: [{id: 21, gid: 7}]},
            ]);
        });

        it("adds and removes alliances of a group (alliance ID as first parameter)", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "alliances"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(31, "add");
            wrapper.vm.addOrRemoveEntityToEntity(31, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "alliances", args: [{id: 7}]},
                {className: "AllianceApi", method: "addGroup", args: [{id: 31, gid: 7}]},
                {className: "AllianceApi", method: "removeGroup", args: [{id: 31, gid: 7}]},
            ]);
        });

        it("adds and removes required groups of a group", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "requiredGroups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "GroupApi", method: "requiredGroups", args: [{id: 7}]},
                {className: "GroupApi", method: "addRequiredGroup", args: [{id: 7, groupId: 9}]},
                {className: "GroupApi", method: "removeRequiredGroup", args: [{id: 7, groupId: 9}]},
            ]);
        });

        it("adds and removes forbidden groups of a group", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "forbiddenGroups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "GroupApi", method: "userGroupForbiddenGroups", args: [{id: 7}]},
                {className: "GroupApi", method: "userGroupAddForbiddenGroup", args: [{id: 7, groupId: 9}]},
                {className: "GroupApi", method: "userGroupRemoveForbiddenGroup", args: [{id: 7, groupId: 9}]},
            ]);
        });

        it("adds and removes managers of a group", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "managers"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(5, "add");
            wrapper.vm.addOrRemoveEntityToEntity(5, "remove");

            expect(calls).toEqual([
                {className: "PlayerApi", method: "groupManagers", args: []},
                {className: "GroupApi", method: "userGroupManagers", args: [{id: 7}]},
                {className: "GroupApi", method: "userGroupAddManager", args: [{id: 7, pid: 5}]},
                {className: "GroupApi", method: "userGroupRemoveManager", args: [{id: 7, pid: 5}]},
            ]);
        });

        it("adds and removes tracking groups of a corporation", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Corporation", contentType: "groups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "CorporationApi", method: "getGroupsTracking", args: [{id: 7}]},
                {className: "CorporationApi", method: "corporationTrackingDirector", args: [{id: 7}]},
                {className: "CorporationApi", method: "addGroupTracking", args: [{id: 7, groupId: 9}]},
                {className: "CorporationApi", method: "removeGroupTracking", args: [{id: 7, groupId: 9}]},
            ]);
        });

        it("adds and removes groups of a watchlist", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Watchlist", contentType: "groups"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "WatchlistApi", method: "watchlistGroupList", args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistGroupAdd", args: [{id: 7, group: 9}]},
                {className: "WatchlistApi", method: "watchlistGroupRemove", args: [{id: 7, group: 9}]},
            ]);
        });

        it("adds and removes manager groups of a watchlist", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Watchlist", contentType: "groupsManage"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "WatchlistApi", method: "watchlistManagerGroupList", args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistManagerGroupAdd", args: [{id: 7, group: 9}]},
                {className: "WatchlistApi", method: "watchlistManagerGroupRemove", args: [{id: 7, group: 9}]},
            ]);
        });

        it("adds and removes alliances of a watchlist", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Watchlist", contentType: "alliances"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(31, "add");
            wrapper.vm.addOrRemoveEntityToEntity(31, "remove");

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistAllianceList", args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistAllianceAdd", args: [{id: 7, alliance: 31}]},
                {className: "WatchlistApi", method: "watchlistAllianceRemove", args: [{id: 7, alliance: 31}]},
            ]);
        });

        it("adds and removes corporations of a watchlist", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Watchlist", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(21, "add");
            wrapper.vm.addOrRemoveEntityToEntity(21, "remove");

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistCorporationList", args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistCorporationAdd", args: [{id: 7, corporation: 21}]},
                {className: "WatchlistApi", method: "watchlistCorporationRemove", args: [{id: 7, corporation: 21}]},
            ]);
        });

        it("adds and removes alliances of the kicklist", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "WatchlistKicklist", contentType: "alliances"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(31, "add");
            wrapper.vm.addOrRemoveEntityToEntity(31, "remove");

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistKicklistAllianceList", args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistKicklistAllianceAdd", args: [{id: 7, alliance: 31}]},
                {className: "WatchlistApi", method: "watchlistKicklistAllianceRemove", args: [{id: 7, alliance: 31}]},
            ]);
        });

        it("adds and removes corporations of the kicklist", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "WatchlistKicklist", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(21, "add");
            wrapper.vm.addOrRemoveEntityToEntity(21, "remove");

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistKicklistCorporationList", args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistKicklistCorporationAdd",
                    args: [{id: 7, corporation: 21}]},
                {className: "WatchlistApi", method: "watchlistKicklistCorporationRemove",
                    args: [{id: 7, corporation: 21}]},
            ]);
        });

        it("adds and removes alliances of the allowlist", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "WatchlistAllowlist", contentType: "alliances"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(31, "add");
            wrapper.vm.addOrRemoveEntityToEntity(31, "remove");

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistAllowlistAllianceList", args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistAllowlistAllianceAdd", args: [{id: 7, alliance: 31}]},
                {className: "WatchlistApi", method: "watchlistAllowlistAllianceRemove", args: [{id: 7, alliance: 31}]},
            ]);
        });

        it("adds and removes corporations of the allowlist", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "WatchlistAllowlist", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(21, "add");
            wrapper.vm.addOrRemoveEntityToEntity(21, "remove");

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistAllowlistCorporationList", args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistAllowlistCorporationAdd",
                    args: [{id: 7, corporation: 21}]},
                {className: "WatchlistApi", method: "watchlistAllowlistCorporationRemove",
                    args: [{id: 7, corporation: 21}]},
            ]);
        });

        it("adds and removes required groups of a role (type name as first parameter)", async () => {
            respondApi("Error", null, 403);
            const {wrapper} = mountEntityRelationEdit({type: "Role", contentType: "requiredGroups"});

            await wrapper.setProps({typeName: "user-chars"});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "RoleApi", method: "userRoleRequiredGroups", args: [{roleName: "user-chars"}]},
                {className: "RoleApi", method: "userRoleAddRequiredGroup",
                    args: [{roleName: "user-chars", groupId: 9}]},
                {className: "RoleApi", method: "userRoleRemoveRequiredGroup",
                    args: [{roleName: "user-chars", groupId: 9}]},
            ]);
        });

        it("refreshes the table after a successful add", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "App", contentType: "groups"});
            const playerChanges = collectPlayerChanges(emitter);
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {groups: groupsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddGroup", args: [{id: 7, gid: 9}]},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]}, // via getTableContent()
            ]);
            expect(playerChanges).toEqual([]);
        });

        it("reloads the with-groups list and the table after a successful add (Group corporations)", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "corporations"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(21, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "corporations", args: [{id: 7}]},
                {className: "CorporationApi", method: "userCorporationAddGroup", args: [{id: 21, gid: 7}]},
                {className: "CorporationApi", method: "userCorporationWithGroups", args: []}, // via getWithGroups()
                {className: "GroupApi", method: "corporations", args: [{id: 7}]},
            ]);
        });

        it("reloads the with-groups list and the table after a successful add (Group alliances)", async () => {
            respondApi(null, alliancesData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "alliances"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(31, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "alliances", args: [{id: 7}]},
                {className: "AllianceApi", method: "addGroup", args: [{id: 31, gid: 7}]},
                {className: "AllianceApi", method: "withGroups", args: []}, // getWithGroups()
                {className: "GroupApi", method: "alliances", args: [{id: 7}]},
            ]);
        });

        it("emits playerChange after adding a tracking group (Corporation)", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Corporation", contentType: "groups"});
            const playerChanges = collectPlayerChanges(emitter);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "CorporationApi", method: "getGroupsTracking", args: [{id: 7}]},
                {className: "CorporationApi", method: "corporationTrackingDirector", args: [{id: 7}]},
                {className: "CorporationApi", method: "addGroupTracking", args: [{id: 7, groupId: 9}]},
                {className: "CorporationApi", method: "getGroupsTracking", args: [{id: 7}]},
            ]);
            expect(playerChanges).toEqual(["playerChange"]);
        });

        it("emits playerChange after adding a watchlist group (Watchlist)", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Watchlist", contentType: "groups"});
            const playerChanges = collectPlayerChanges(emitter);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "WatchlistApi", method: "watchlistGroupList", args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistGroupAdd", args: [{id: 7, group: 9}]},
                {className: "WatchlistApi", method: "watchlistGroupList", args: [{id: 7}]},
            ]);
            expect(playerChanges).toEqual(["playerChange"]);
        });

        it("emits playerChange when the own player is edited (Player)", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Player", contentType: "groups"}, {
                player: {
                    id: 7, name: "", hasPassword: false, status: "", roles: [], characters: [],
                    groups: [], managerGroups: [], managerApps: [],
                },
            });
            const playerChanges = collectPlayerChanges(emitter);
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {groups: groupsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "PlayerApi", method: "showById", args: [{id: 7}]},
                {className: "GroupApi", method: "addMember", args: [{id: 9, pid: 7}]},
                {className: "PlayerApi", method: "showById", args: [{id: 7}]},
            ]);
            expect(playerChanges).toEqual(["playerChange"]);
        });

        it("does not emit playerChange when another player is edited (Player)", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Player", contentType: "groups"});
            const playerChanges = collectPlayerChanges(emitter);
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {groups: groupsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            await flushPromises();

            expect(calls.length).toBe(4);
            expect(playerChanges).toEqual([]);
        });

        it("emits playerChange when the own account is added as manager (Group)", async () => {
            respondApi(null, managersData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Group", contentType: "managers"}, {
                player: {
                    id: 9, name: "", hasPassword: false, status: "", roles: [], characters: [],
                    groups: [], managerGroups: [], managerApps: [],
                },
            });
            const playerChanges = collectPlayerChanges(emitter);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "PlayerApi", method: "groupManagers", args: []},
                {className: "GroupApi", method: "userGroupManagers", args: [{id: 7}]},
                {className: "GroupApi", method: "userGroupAddManager", args: [{id: 7, pid: 9}]},
                {className: "GroupApi", method: "userGroupManagers", args: [{id: 7}]},
            ]);
            expect(playerChanges).toEqual(["playerChange"]);
        });

        it("does not emit playerChange when another account is added as manager (Group)", async () => {
            respondApi(null, managersData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Group", contentType: "managers"}, {
                player: {
                    id: 9, name: "", hasPassword: false, status: "", roles: [], characters: [],
                    groups: [], managerGroups: [], managerApps: [],
                },
            });
            const playerChanges = collectPlayerChanges(emitter);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(5, "add");
            await flushPromises();

            expect(calls.length).toBe(4);
            expect(playerChanges).toEqual([]);
        });

        it("shows the required-forbidden-group warning on 400 when adding a player", async () => {
            respondApi("Error", null, 400);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Player", contentType: "groups"});
            const messages = collectMessages(emitter);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "PlayerApi", method: "showById", args: [{id: 7}]},
                {className: "GroupApi", method: "addMember", args: [{id: 9, pid: 7}]},
            ]);
            expect(messages).toEqual([
                {text: Data.messages.errorRequiredForbiddenGroup, type: "warning", timeout: null},
            ]);
        });

        it("shows the role-required-group warning on 400 when adding a group manager", async () => {
            respondApi("Error", null, 400);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Group", contentType: "managers"});
            const messages = collectMessages(emitter);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "PlayerApi", method: "groupManagers", args: []},
                {className: "GroupApi", method: "userGroupManagers", args: [{id: 7}]},
                {className: "GroupApi", method: "userGroupAddManager", args: [{id: 7, pid: 9}]},
            ]);
            expect(messages).toEqual([
                {text: Data.messages.errorRoleRequiredGroup, type: "warning", timeout: null},
            ]);
        });

        it("shows the role-required-group warning on 400 when adding an app manager", async () => {
            respondApi("Error", null, 400);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "App", contentType: "managers"});
            const messages = collectMessages(emitter);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");
            await flushPromises();

            expect(calls).toEqual([
                {className: "PlayerApi", method: "appManagers", args: []},
                {className: "AppApi", method: "userAppManagers", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddManager", args: [{id: 7, pid: 9}]},
            ]);
            expect(messages).toEqual([
                {text: Data.messages.errorRoleRequiredGroup, type: "warning", timeout: null},
            ]);
        });

        it("stays silent on 400 when removing a player", async () => {
            respondApi("Error", null, 400);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "Player", contentType: "groups"});
            const messages = collectMessages(emitter);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "remove");
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "PlayerApi", method: "showById", args: [{id: 7}]},
                {className: "GroupApi", method: "removeMember", args: [{id: 9, pid: 7}]},
            ]);
            expect(messages).toEqual([]);
        });

        it("makes no API call for unsupported combinations", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "groupsManage"});

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            wrapper.vm.addOrRemoveEntityToEntity(9, "add");

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
            ]);
            expect(wrapper.vm.tableContent).toEqual([]);
        });
    });

    /**
     * Characterisation tests for addAllGroupsToApp() in
     * src/components/EntityRelationEdit.vue.
     *
     * They pin down the current behaviour: the method only runs for an App
     * with a typeId, adds every option from currentSelectContent (a copy —
     * the list itself stays untouched) one after another via
     * userAppAddGroup (typeId, group ID, in list order), and always finishes
     * with a table refresh via getTableContent() — silently after all adds
     * succeeded, and with a warning after a failed add (specific message for
     * 429, generic message with the status for any other error).
     *
     * The component is mounted with type/contentType, typeId is set
     * afterwards, so currentSelectContent holds the select options that are
     * not yet in the table (via removeSelectedOptions). Group One (id 9) is
     * already in the table, so the chain starts with Group Two (id 10).
     */
    describe("addAllGroupsToApp()", () => {

        it("adds all remaining groups one after another and refreshes the table", async () => {
            respondApi(null, selectData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "groups"});
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {groups: groupsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            await flushPromises();
            wrapper.vm.addAllGroupsToApp();
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddGroup", args: [{id: 7, gid: 10}]},
                {className: "AppApi", method: "userAppAddGroup", args: [{id: 7, gid: 11}]},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
            ]);
            expect(wrapper.vm.currentSelectContent).toEqual([
                {id: 10, name: "Group Two"},
                {id: 11, name: "Group Three"},
            ]);
        });

        it("stops adding, warns about the status and still refreshes when an add fails", async () => {
            respondApi(null, selectData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "App", contentType: "groups"});
            const messages = collectMessages(emitter);
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {groups: groupsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            await flushPromises();
            respondApi("Error", null, 403);
            wrapper.vm.addAllGroupsToApp();
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddGroup", args: [{id: 7, gid: 10}]},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]}, // via getTableContent()
            ]);
            expect(messages).toEqual([{text: "Failed with status: 403", type: "warning", timeout: null}]);
        });

        it("stops adding and warns about too many requests when an add fails with 429", async () => {
            respondApi(null, selectData, 200);
            const {wrapper, emitter} = mountEntityRelationEdit({type: "App", contentType: "groups"});
            const messages = collectMessages(emitter);
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {groups: groupsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            await flushPromises();
            respondApi("Error", null, 429);
            wrapper.vm.addAllGroupsToApp();
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppAddGroup", args: [{id: 7, gid: 10}]},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]}, // via getTableContent()
            ]);
            expect(messages).toEqual([
                {text: "Too many requests. Reload the tab and try again.", type: "warning", timeout: null},
            ]);
        });

        it("refreshes the table without an add when nothing is left to add", async () => {
            respondApi(null, groupsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "groups"});
            // The table endpoint returns a different shape than the select endpoint.
            respondApi(null, {groups: groupsData}, 200);

            await wrapper.setProps({typeId: 7});
            await flushPromises();
            await flushPromises();
            expect(wrapper.vm.currentSelectContent).toEqual([]);
            wrapper.vm.addAllGroupsToApp();
            await flushPromises();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
                {className: "AppApi", method: "userAppShow", args: [{id: 7}]},
            ]);
        });

        it("makes no calls without a type ID", () => {
            respondApi(null, selectData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "groups"});

            wrapper.vm.addAllGroupsToApp();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
            ]);
        });

        it("makes no calls for a non-App type", () => {
            respondApi(null, selectData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "groups"});

            wrapper.vm.addAllGroupsToApp();

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: []},
            ]);
        });
    });

    /**
     * Characterisation tests for fetchDirector() in
     * src/components/EntityRelationEdit.vue: the remaining direct
     * neucore-js-client call site of the component. It requests
     * CorporationApi.corporationTrackingDirector only for the
     * type/contentType combination Corporation/groups (the other mount
     * calls already use the NeucoreApi wrapper). Success fills the
     * directors list, an error (usually 403) keeps it empty and stays
     * silent.
     */
    describe("fetchDirector()", () => {
        it("fetches the directors for a corporation's groups", async () => {
            queueResponses(
                {error: null, data: groupsData, statusCode: 200},
                {error: null, data: groupsData, statusCode: 200},
                {error: null, data: directorsData, statusCode: 200},
            );
            const {wrapper} = mountEntityRelationEdit({type: "Corporation", contentType: "groups", typeId: 5});
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupAll"],
                ["CorporationApi", "getGroupsTracking"],
                ["CorporationApi", "corporationTrackingDirector"],
            ]);
            expect(calls[2].args).toEqual([{id: 5}]);
            expect(wrapper.vm.directors).toEqual(directorsData);
            expect(wrapper.vm.tableContent).toEqual(groupsData);
            expect(wrapper.vm.selectContentLoaded).toEqual(groupsData);
        });

        it("keeps the directors empty and stays silent when the request fails", async () => {
            queueResponses(
                {error: null, data: groupsData, statusCode: 200},
                {error: null, data: groupsData, statusCode: 200},
                {error: "Error", data: null, statusCode: 403},
            );
            const {wrapper} = mountEntityRelationEdit({type: "Corporation", contentType: "groups", typeId: 5});
            await flushPromises();

            expect(calls.length).toBe(3);
            expect(wrapper.vm.directors).toEqual([]);
        });

        it("does not fetch directors for other type/contentType combinations", async () => {
            queueResponses(
                {error: null, data: groupsData, statusCode: 200},
                {error: null, data: {groups: []}, statusCode: 200},
            );
            const {wrapper} = mountEntityRelationEdit({type: "App", contentType: "groups", typeId: 5});
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupAll"],
                ["AppApi", "userAppShow"],
            ]);
            expect(wrapper.vm.directors).toEqual([]);
        });
    });
});
