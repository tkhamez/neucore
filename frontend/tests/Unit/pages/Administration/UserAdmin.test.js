// noinspection DuplicatedCode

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
 * Characterisation tests for the API call sites in
 * src/pages/Administration/UserAdmin.vue — the converted methods (getPlayers,
 * changePlayerAttribute) and the direct neucore-js-client calls
 * (getPlayerByRole, getPlayer, getEveLogins, addCharacter). The sub-suites
 * pin down which API method is called with which arguments and how the
 * results are handled (silent errors, reloads, status-code specific
 * messages, the playerChange event).
 */
describe("UserAdmin.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    /**
     * Characterisation tests for getPlayerByRole() in
     * src/pages/Administration/UserAdmin.vue: which PlayerApi method is called
     * with which arguments, and how the success/error results are handled.
     * The other player lists (activeList, playersChars, searchResult) are
     * reset before the request; the select value (activeRole) is kept.
     */
    describe("getPlayerByRole()", () => {
        it("resets playersRole without an API call when the role is cleared", async () => {
            respondApi(null, [], 200);
            const {wrapper} = mountUserAdmin();
            wrapper.vm.playersRole = [{id: 9, name: "Old Account"}];

            await wrapper.vm.getPlayerByRole("");

            expect(calls.length).toBe(1); // only the mount-time eveLogins call
            expect(wrapper.vm.playersRole).toEqual([]);
        });

        it("loads the players with the given role and resets the other lists", async () => {
            respondApi(null, [{id: 9, name: "Role Account"}], 200);
            const {wrapper} = mountUserAdmin();
            wrapper.vm.activeRole = "tracking";
            wrapper.vm.playersChars = [{id: 3, name: "List Account"}];
            wrapper.vm.searchResult = [{id: 8, name: "Search Account"}];
            wrapper.vm.playersRole = [{id: 1, name: "Old Account"}];

            await wrapper.vm.getPlayerByRole("tracking");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "withRole"],
            ]);
            expect(calls[1].args).toEqual(["tracking", expect.any(Function)]);
            expect(wrapper.vm.playersRole).toEqual([{id: 9, name: "Role Account"}]);
            expect(wrapper.vm.playersChars).toEqual([]);
            expect(wrapper.vm.searchResult).toEqual([]);
            expect(wrapper.vm.activeRole).toBe("tracking"); // the select value is kept
        });

        it("keeps the previous list and stays silent when the request fails", async () => {
            respondApi(null, [], 200);
            const {wrapper, emitter} = mountUserAdmin();
            const messages = collectMessages(emitter);
            wrapper.vm.playersRole = [{id: 9, name: "Role Account"}];
            respondApi("Error", null, 500);

            await wrapper.vm.getPlayerByRole("tracking");

            expect(calls.length).toBe(2);
            expect(wrapper.vm.playersRole).toEqual([{id: 9, name: "Role Account"}]);
            expect(messages).toEqual([]);
        });
    });

    describe("getPlayers()", () => {
        it("resets playersChars without an API call when the list is cleared", async () => {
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
        it("makes no API call without a player to edit", async () => {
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
            await nextTick(); // ...including the hop-2 .catch of the failed showById
            wrapper.vm.playerEdit = {...playerEditData};

            wrapper.vm.changePlayerAttribute("userPlayerAddRole", "tracking");
            await nextTick();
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

    /**
     * Characterisation tests for the getPlayer() module function in
     * src/pages/Administration/UserAdmin.vue. The function is private, so the
     * tests drive it via the route watcher: changing the route to a player ID
     * (setProps after the default mount) derives playerId and loads the
     * player via showById + groupsDisabledById.
     */
    describe("getPlayer() (via the route)", () => {
        it("loads the player from the route and builds the character movements", async () => {
            const player = {
                ...playerEditData,
                removedCharacters: [
                    {characterId: 100, characterName: "Moved Away", removedDate: new Date("2024-01-01T00:00:00Z"),
                        reason: "moved", newPlayerId: 8, newPlayerName: "New Owner"},
                    {characterId: 101, characterName: "Lost Access", removedDate: new Date("2024-01-02T00:00:00Z"),
                        reason: "deleted-lost-access"},
                ],
                incomingCharacters: [
                    {characterId: 102, characterName: "Moved In", removedDate: new Date("2024-01-03T00:00:00Z"),
                        reason: "moved", player: {id: 8, name: "New Owner"}},
                ],
            };
            respondApi(null, [], 200);
            const {wrapper} = mountUserAdmin();
            respondApi(null, player, 200);

            await wrapper.setProps({route: ["UserAdmin", "7"]});
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "showById"],
                ["PlayerApi", "groupsDisabledById"],
            ]);
            expect(calls[1].args).toEqual([7, expect.any(Function)]);
            expect(calls[2].args).toEqual([7, expect.any(Function)]);
            expect(wrapper.vm.playerEdit).toEqual(player);
            expect(wrapper.vm.playerEditDeactivated).toEqual(player);
            // the movement objects are the original response objects, mutated
            // in place (the source fields are kept)
            expect(wrapper.vm.characterMovements).toEqual([
                {characterId: 100, characterName: "Moved Away", removedDate: new Date("2024-01-01T00:00:00Z"),
                    reason: "removed", newPlayerId: 8, newPlayerName: "New Owner",
                    playerId: 8, playerName: "New Owner"},
                {characterId: 101, characterName: "Lost Access", removedDate: new Date("2024-01-02T00:00:00Z"),
                    reason: "deleted-lost-access"},
                {characterId: 102, characterName: "Moved In", removedDate: new Date("2024-01-03T00:00:00Z"),
                    reason: "incoming", player: {id: 8, name: "New Owner"},
                    playerId: 8, playerName: "New Owner"},
            ]);
        });

        it("sets playerEdit to null and stays silent when the player request fails", async () => {
            respondApi(null, [], 200);
            const {wrapper, emitter} = mountUserAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.setProps({route: ["UserAdmin", "7"]});
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "showById"],
                ["PlayerApi", "groupsDisabledById"],
            ]);
            expect(calls[1].args).toEqual([7, expect.any(Function)]);
            expect(wrapper.vm.playerEdit).toBeNull();
            expect(wrapper.vm.playerEditDeactivated).toEqual({}); // no assignment on error
            expect(messages).toEqual([]);
        });

        it("keeps the deactivated data from a previous load when the reload fails", async () => {
            respondApi(null, [], 200);
            const {wrapper, emitter} = mountUserAdmin();
            const messages = collectMessages(emitter);
            respondApi(null, playerEditData, 200);

            await wrapper.setProps({route: ["UserAdmin", "7"]});
            await nextTick();
            expect(wrapper.vm.playerEditDeactivated).toEqual(playerEditData);

            respondApi("Error", null, 500);
            await wrapper.setProps({route: ["UserAdmin", "8"]});
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "showById"],
                ["PlayerApi", "groupsDisabledById"],
                ["PlayerApi", "showById"],
                ["PlayerApi", "groupsDisabledById"],
            ]);
            expect(calls[3].args[0]).toBe(8);
            expect(calls[4].args[0]).toBe(8);
            expect(wrapper.vm.playerEdit).toBeNull();
            expect(wrapper.vm.playerEditDeactivated).toEqual(playerEditData); // kept
            expect(messages).toEqual([]);
        });
    });

    /**
     * Characterisation tests for the getEveLogins() module function in
     * src/pages/Administration/UserAdmin.vue (called once in mounted()).
     */
    describe("getEveLogins() (on mount)", () => {
        it("loads the EVE logins on mount", async () => {
            const logins = [{id: 1, name: "Main Login"}];
            respondApi(null, logins, 200);
            const {wrapper} = mountUserAdmin();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
            ]);
            expect(calls[0].args).toEqual([expect.any(Function)]);
            expect(wrapper.vm.eveLogins).toEqual(logins);
        });

        it("keeps eveLogins null when the request fails", async () => {
            respondApi("Error", null, 500);
            const {wrapper} = mountUserAdmin();
            await nextTick();

            expect(wrapper.vm.eveLogins).toBeNull();
        });
    });

    /**
     * Characterisation tests for addCharacter() in
     * src/pages/Administration/UserAdmin.vue. The method passes the character
     * ID from the add-character modal (a string from the text input) to
     * CharacterApi.userCharacterAdd and reacts to the HTTP status code of the
     * response; only 201 hides the modal. The `text` of a 500 response is
     * parsed as JSON and shown as a danger message.
     */
    describe("addCharacter()", () => {
        function mountWithAddModal() {
            respondApi(null, [], 200);
            const {wrapper, emitter} = mountUserAdmin();
            const hide = vi.fn();
            wrapper.vm.addCharModal = {hide};
            return {wrapper, emitter, hide};
        }

        it("creates the account on 201 and hides the modal", async () => {
            const {wrapper, emitter, hide} = mountWithAddModal();
            const messages = collectMessages(emitter);
            respondApi(null, null, 201);

            await wrapper.vm.addCharacter("999");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["CharacterApi", "userCharacterAdd"],
            ]);
            expect(calls[1].args).toEqual(["999", expect.any(Function)]);
            expect(messages).toEqual([{text: "Account with character created.", type: "success", timeout: 2500}]);
            expect(hide).toHaveBeenCalledOnce();
        });

        it("reports a forbidden request as a warning", async () => {
            const {wrapper, emitter, hide} = mountWithAddModal();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 403);

            await wrapper.vm.addCharacter("999");

            expect(messages).toEqual([{text: "Forbidden.", type: "warning", timeout: null}]);
            expect(hide).not.toHaveBeenCalled();
        });

        it("reports a missing character as a warning", async () => {
            const {wrapper, emitter, hide} = mountWithAddModal();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 404);

            await wrapper.vm.addCharacter("999");

            expect(messages).toEqual([{text: "Character not found.", type: "warning", timeout: null}]);
            expect(hide).not.toHaveBeenCalled();
        });

        it("reports an existing character as a warning", async () => {
            const {wrapper, emitter, hide} = mountWithAddModal();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 409);

            await wrapper.vm.addCharacter("999");

            expect(messages).toEqual([{text: "The character already exists.", type: "warning", timeout: null}]);
            expect(hide).not.toHaveBeenCalled();
        });

        it("reports the JSON error text of a 500 response as a danger message", async () => {
            const {wrapper, emitter, hide} = mountWithAddModal();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500, '"ESI error."');

            await wrapper.vm.addCharacter("999");

            // the 'danger' type is not one of error/info/warning, so the
            // default branch of Helper.message() applies a 1500 ms timeout
            expect(messages).toEqual([{text: "ESI error.", type: "danger", timeout: 1500}]);
            expect(hide).not.toHaveBeenCalled();
        });

        it("stays silent and keeps the modal open on any other status", async () => {
            const {wrapper, emitter, hide} = mountWithAddModal();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 503);

            await wrapper.vm.addCharacter("999");

            expect(messages).toEqual([]);
            expect(hide).not.toHaveBeenCalled();
        });
    });
});
