import {beforeEach, describe, expect, it, vi} from "vitest";
import EntityRelationEdit from "../../../src/components/EntityRelationEdit.vue";
import {mountWithGlobals} from "../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

const managersData = [{id: 5, name: "Manager One"}];
const groupsData = [{id: 9, name: "Group One"}];
const eveLoginsData = [{id: 77, login: "test.login", characterName: "Test Character"}];

function mountEntityRelationEdit(props) {
    return mountWithGlobals(EntityRelationEdit, {
        props: {
            type: "",
            contentType: "",
            ...props,
        },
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

describe("EntityRelationEdit.vue", () => {
    beforeEach(() => {
        resetApiMock();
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
        it("loads the group managers for Group", () => {
            respondApi(null, managersData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Group", contentType: "managers"});

            expect(calls).toEqual([
                {className: "PlayerApi", method: "groupManagers", args: [expect.any(Function)]},
            ]);
            expect(wrapper.vm.selectContentLoaded).toEqual(managersData);
        });

        it("loads the app managers for App", () => {
            respondApi(null, managersData, 200);
            mountEntityRelationEdit({type: "App", contentType: "managers"});

            expect(calls).toEqual([
                {className: "PlayerApi", method: "appManagers", args: [expect.any(Function)]},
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
                {className: "GroupApi", method: "userGroupAll", args: [expect.any(Function)]},
            ]);
        });

        it("loads all groups for Watchlist groupsManage", () => {
            respondApi(null, groupsData, 200);
            mountEntityRelationEdit({type: "Watchlist", contentType: "groupsManage"});

            expect(calls).toEqual([
                {className: "GroupApi", method: "userGroupAll", args: [expect.any(Function)]},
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
                {id: "app-esi-login", name: "app-esi-login"},
                {id: "app-esi-proxy", name: "app-esi-proxy"},
                {id: "app-esi-token", name: "app-esi-token"},
                {id: "app-mcp", name: "app-mcp"},
            ]);
        });

        it("loads the EVE logins for eveLogins", () => {
            respondApi(null, eveLoginsData, 200);
            const {wrapper} = mountEntityRelationEdit({type: "Corporation", contentType: "eveLogins"});

            expect(calls).toEqual([
                {className: "SettingsApi", method: "userSettingsEveLoginList", args: [expect.any(Function)]},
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
});
