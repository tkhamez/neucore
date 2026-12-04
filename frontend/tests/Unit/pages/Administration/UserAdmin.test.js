import {nextTick} from "vue";
import {beforeEach, describe, expect, it, vi} from "vitest";
import UserAdmin from "../../../../src/pages/Administration/UserAdmin.vue";
import Data from "../../../../src/classes/Data.js";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const playerEditData = {
    id: 7,
    name: "Test Account",
    status: "active",
    roles: ["user"],
    characters: [{id: 900, name: "Test Character"}],
    groups: [],
    managerGroups: [],
    managerApps: [],
    serviceAccounts: [],
    removedCharacters: [],
    incomingCharacters: [],
};

function mountUserAdmin(options = {}) {
    return mountWithGlobals(UserAdmin, {
        props: {route: ["UserAdmin"], authChar: {id: 900, name: "Auth Character"}},
        global: {stubs: {CharacterSearch: true, CharacterNameChanges: true, EsiTokens: true}},
        ...options,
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

/**
 * Characterisation tests for getPlayers() and changePlayerAttribute() in
 * src/pages/Administration/UserAdmin.vue.
 *
 * They pin down the current behaviour of the dynamic API dispatch
 * (`api[method].apply(…)`): which PlayerApi method is called with which
 * arguments, and what the callbacks do (silent error handling, reload via
 * getPlayer(), the 400 special case for userPlayerAddRole and the
 * playerChange event). Both methods only receive values that originate from
 * this component (see the option values of the `activeList` select and the
 * addRole()/removeRole() wrappers).
 */
describe("UserAdmin.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("getPlayers()", () => {
        it("resets playersChars without an API call when the list is cleared", () => {
            respondApi(null, [], 200);
            const {wrapper} = mountUserAdmin();

            wrapper.vm.playersChars = [{id: 3, name: "Old Account"}];
            wrapper.vm.getPlayers("");

            expect(calls.length).toBe(1); // only the mount-time eveLogins call
            expect(wrapper.vm.playersChars).toEqual([]);
        });

        it("loads the list of players with characters", async () => {
            respondApi(null, [{id: 3, name: "With Characters"}], 200);
            const {wrapper} = mountUserAdmin();
            wrapper.vm.activeRole = "tracking";
            wrapper.vm.playersRole = [{id: 9, name: "Role Account"}];
            wrapper.vm.searchResult = [{id: 8, name: "Search Account"}];

            wrapper.vm.getPlayers("withCharacters");
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "withCharacters"],
            ]);
            expect(calls[1].args).toEqual([expect.any(Function)]);
            expect(wrapper.vm.playersChars).toEqual([{id: 3, name: "With Characters"}]);
            expect(wrapper.vm.activeRole).toBe("");
            expect(wrapper.vm.playersRole).toEqual([]);
            expect(wrapper.vm.searchResult).toEqual([]);
        });

        it("loads the list of players without characters", async () => {
            respondApi(null, [{id: 4, name: "Without Characters"}], 200);
            const {wrapper} = mountUserAdmin();

            wrapper.vm.getPlayers("withoutCharacters");
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "withoutCharacters"],
            ]);
            expect(wrapper.vm.playersChars).toEqual([{id: 4, name: "Without Characters"}]);
        });

        it("keeps the previous list and stays silent when the request fails", async () => {
            respondApi(null, [{id: 3, name: "With Characters"}], 200);
            const {wrapper, emitter} = mountUserAdmin();
            wrapper.vm.playersChars = [{id: 3, name: "With Characters"}];
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            wrapper.vm.getPlayers("withCharacters");
            await nextTick();

            expect(calls.length).toBe(2);
            expect(wrapper.vm.playersChars).toEqual([{id: 3, name: "With Characters"}]);
            expect(messages).toEqual([]);
        });
    });

    /**
     * These tests mount with route ["UserAdmin", "7"], so mounted() derives
     * playerId = 7 and the playerId watcher loads the player via getPlayer()
     * (showById + groupsDisabledById) — that pair is part of the baseline call
     * sequence in the tests below.
     */
    describe("changePlayerAttribute()", () => {
        it("makes no API call without a player to edit", () => {
            respondApi(null, [], 200);
            const {wrapper} = mountUserAdmin();
            expect(wrapper.vm.playerEdit).toBeNull();

            wrapper.vm.changePlayerAttribute("userPlayerAddRole", "tracking");

            expect(calls.length).toBe(1); // only the mount-time eveLogins call
        });

        it("adds a role, then reloads the player", async () => {
            const {wrapper, emitter} = mountUserAdmin({
                props: {route: ["UserAdmin", "7"], authChar: {id: 900, name: "Auth Character"}},
            });
            const playerChanges = collectPlayerChanges(emitter);
            respondApi(null, {...playerEditData, name: "Reloaded"}, 200);
            await nextTick(); // let the route-based getPlayer() finish
            wrapper.vm.playerEdit = {...playerEditData};

            wrapper.vm.changePlayerAttribute("userPlayerAddRole", "tracking");
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "showById"],
                ["PlayerApi", "groupsDisabledById"],
                ["PlayerApi", "userPlayerAddRole"],
                ["PlayerApi", "showById"],
                ["PlayerApi", "groupsDisabledById"],
            ]);
            // the mutation and the reload both target the player from the route
            expect(calls[3].args[0]).toBe(7);
            expect(calls[3].args[1]).toBe("tracking");
            expect(calls[4].args[0]).toBe(7);
            expect(wrapper.vm.playerEdit.name).toBe("Reloaded");
            expect(playerChanges).toEqual([]); // logged-in player (id 0) is not affected
        });

        it("removes a role via userPlayerRemoveRole", async () => {
            const {wrapper} = mountUserAdmin({
                props: {route: ["UserAdmin", "7"], authChar: {id: 900, name: "Auth Character"}},
            });
            respondApi(null, playerEditData, 200);
            await nextTick(); // let the route-based getPlayer() finish
            wrapper.vm.playerEdit = {...playerEditData};

            wrapper.vm.changePlayerAttribute("userPlayerRemoveRole", "tracking");
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "showById"],
                ["PlayerApi", "groupsDisabledById"],
                ["PlayerApi", "userPlayerRemoveRole"],
                ["PlayerApi", "showById"],
                ["PlayerApi", "groupsDisabledById"],
            ]);
            expect(calls[3].args[0]).toBe(7);
            expect(calls[3].args[1]).toBe("tracking");
        });

        it("warns about required groups on 400 and still reloads", async () => {
            const {wrapper, emitter} = mountUserAdmin({
                props: {route: ["UserAdmin", "7"], authChar: {id: 900, name: "Auth Character"}},
            });
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);
            await nextTick(); // let the route-based getPlayer() finish
            wrapper.vm.playerEdit = {...playerEditData};

            wrapper.vm.changePlayerAttribute("userPlayerAddRole", "tracking");
            await nextTick();

            expect(calls.map(call => call.method)).toEqual([
                "userSettingsEveLoginList",
                "showById",
                "groupsDisabledById",
                "userPlayerAddRole",
                "showById",
                "groupsDisabledById",
            ]);
            expect(messages).toEqual([{text: Data.messages.errorRoleRequiredGroup, type: "warning", timeout: null}]);
            expect(wrapper.vm.playerEdit).toBeNull(); // showById got the 400, too
        });

        it("skips the reload when the request fails with any other status", async () => {
            const {wrapper, emitter} = mountUserAdmin({
                props: {route: ["UserAdmin", "7"], authChar: {id: 900, name: "Auth Character"}},
            });
            const messages = collectMessages(emitter);
            const playerChanges = collectPlayerChanges(emitter);
            respondApi("Error", null, 500);
            await nextTick(); // let the route-based getPlayer() finish
            wrapper.vm.playerEdit = {...playerEditData};

            wrapper.vm.changePlayerAttribute("userPlayerAddRole", "tracking");
            await nextTick();

            expect(calls.map(call => call.method)).toEqual([
                "userSettingsEveLoginList",
                "showById",
                "groupsDisabledById",
                "userPlayerAddRole",
            ]);
            expect(wrapper.vm.playerEdit.name).toBe(playerEditData.name);
            expect(messages).toEqual([]);
            expect(playerChanges).toEqual([]);
        });

        it("emits playerChange when the logged-in player was changed", async () => {
            const {wrapper, emitter} = mountUserAdmin({
                props: {route: ["UserAdmin", "7"], authChar: {id: 900, name: "Auth Character"}},
                store: {
                    player: {
                        id: 7, name: "Test", hasPassword: true, status: "active", roles: [],
                        characters: [], groups: [], managerGroups: [], managerApps: [],
                    },
                },
            });
            const playerChanges = collectPlayerChanges(emitter);
            wrapper.vm.playerEdit = {...playerEditData};
            respondApi(null, playerEditData, 200);

            wrapper.vm.changePlayerAttribute("userPlayerAddRole", "tracking");
            await nextTick();

            expect(playerChanges).toEqual(["playerChange"]);
        });
    });
});
