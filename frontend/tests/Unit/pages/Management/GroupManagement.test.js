import {beforeEach, describe, expect, it, vi} from "vitest";
import GroupManagement from "../../../../src/pages/Management/GroupManagement.vue";
import Data from "../../../../src/classes/Data.js";
import {flushPromises, mountWithGlobals} from "../../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const managedGroup = {
    id: 10,
    name: "Test Group",
    description: "The test group.",
    visibility: "member",
    autoAccept: false,
};

const playerWithGroup = {id: 0, managerGroups: [managedGroup], roles: []};

const listData = [
    {id: 100, name: "Entry", characterId: 900, corporationName: "Corporation", allianceName: null},
];

const applicationData = [
    {id: 5, player: {id: 42, name: "Player One"}, status: "pending",
        created: new Date("2024-01-01T00:00:00Z")},
];

function mountGroupManagement(options = {}) {
    return mountWithGlobals(GroupManagement, {
        props: {route: ["GroupManagement"]},
        global: {stubs: {CharacterSearch: true, CharacterResult: true}},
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
 * src/pages/Management/GroupManagement.vue — the private module functions
 * (getMembers, getRequiredGroups, getForbiddenGroups, getGroupManager,
 * getApplications) via the route watcher, and the methods addPlayer(),
 * removePlayer(), accept() and deny(). The player() watcher calls the same
 * getData() after App.vue reloaded the store player, which cannot be
 * triggered in a unit test (the test store is readonly).
 */
describe("GroupManagement.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    /**
     * Mounts the component and loads the member data for the managed group,
     * so that the methods with a groupId guard can be tested.
     */
    async function mountWithMembersLoaded(store = {player: playerWithGroup}) {
        respondApi(null, listData, 200);
        const {wrapper, emitter} = mountGroupManagement({store});
        await wrapper.setProps({route: ["GroupManagement", "10", "members"]});
        await flushPromises();
        return {wrapper, emitter};
    }

    /**
     * Mounts the component and loads the applications of the managed group.
     */
    async function mountWithApplicationsLoaded(store = {player: playerWithGroup}) {
        respondApi(null, applicationData, 200);
        const {wrapper, emitter} = mountGroupManagement({store});
        await wrapper.setProps({route: ["GroupManagement", "10", "applications"]});
        await flushPromises();
        return {wrapper, emitter};
    }

    describe("getData() (via the route watcher)", () => {
        it("makes no API call without a group id in the route", () => {
            respondApi(null, listData, 200);
            const {wrapper} = mountGroupManagement({
                store: {player: playerWithGroup},
            });

            expect(calls.length).toBe(0);
            expect(wrapper.vm.groupId).toBeNull();
        });

        it("does not load a group the player does not manage", async () => {
            respondApi(null, listData, 200);
            const {wrapper} = mountGroupManagement({
                store: {player: playerWithGroup},
            });

            await wrapper.setProps({route: ["GroupManagement", "99", "members"]});
            await flushPromises();

            expect(calls.length).toBe(0);
            expect(wrapper.vm.groupId).toBeNull();
        });

        it("loads the member data for a managed group", async () => {
            respondApi(null, listData, 200);
            const {wrapper} = mountGroupManagement({
                store: {player: playerWithGroup},
            });

            await wrapper.setProps({route: ["GroupManagement", "10", "members"]});
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "userGroupMembers",
                "requiredGroups",
                "userGroupForbiddenGroups",
                "userGroupManagers",
            ]);
            expect(calls[0].args).toEqual([{id: 10}]);
            expect(wrapper.vm.groupName).toBe("Test Group");
            expect(wrapper.vm.groupDescription).toBe("The test group.");
            expect(wrapper.vm.groupMembers).toEqual(listData);
            expect(wrapper.vm.groupMembersLoaded).toBe(true);
            expect(wrapper.vm.requiredGroups).toEqual(listData);
            expect(wrapper.vm.forbiddenGroups).toEqual(listData);
            expect(wrapper.vm.groupManagers).toEqual(listData);
        });

        it("loads the applications for the applications tab", async () => {
            respondApi(null, applicationData, 200);
            const {wrapper} = mountGroupManagement({
                store: {player: playerWithGroup},
            });

            await wrapper.setProps({route: ["GroupManagement", "10", "applications"]});
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual(["applications"]);
            expect(calls[0].args).toEqual([{id: 10}]);
            expect(wrapper.vm.groupApplications).toEqual(applicationData);
            expect(wrapper.vm.groupMembers).toEqual([]); // not loaded in this tab
        });

        it("resets the data and makes no API call when the route no longer contains a group", async () => {
            respondApi(null, listData, 200);
            const {wrapper} = mountGroupManagement({
                store: {player: playerWithGroup},
            });
            await wrapper.setProps({route: ["GroupManagement", "10", "members"]});
            await flushPromises();
            expect(wrapper.vm.groupId).toBe(10);

            await wrapper.setProps({route: ["GroupManagement"]});
            await flushPromises();

            expect(calls.length).toBe(4); // no further calls
            expect(wrapper.vm.groupId).toBeNull();
            expect(wrapper.vm.groupName).toBe("");
            expect(wrapper.vm.groupMembers).toEqual([]);
            expect(wrapper.vm.groupMembersLoaded).toBe(false);
        });

        it("keeps the lists empty and stays silent when the requests fail", async () => {
            const {wrapper, emitter} = mountGroupManagement({
                store: {player: playerWithGroup},
            });
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.setProps({route: ["GroupManagement", "10", "members"]});
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "userGroupMembers",
                "requiredGroups",
                "userGroupForbiddenGroups",
                "userGroupManagers",
            ]);
            expect(wrapper.vm.groupId).toBe(10); // the group is still selected
            expect(wrapper.vm.groupMembers).toEqual([]);
            expect(wrapper.vm.groupMembersLoaded).toBe(false);
            expect(wrapper.vm.requiredGroups).toEqual([]);
            expect(wrapper.vm.forbiddenGroups).toEqual([]);
            expect(wrapper.vm.groupManagers).toEqual([]);
            expect(messages).toEqual([]);
        });
    });

    describe("addPlayer()", () => {
        it("adds the player and reloads the member list", async () => {
            const {wrapper} = await mountWithMembersLoaded();
            respondApi(null, [{id: 42, name: "New Member"}], 200);

            await wrapper.vm.addPlayer(42);

            expect(calls.map(call => call.method)).toEqual([
                "userGroupMembers",
                "requiredGroups",
                "userGroupForbiddenGroups",
                "userGroupManagers",
                "addMember",
                "userGroupMembers",
            ]);
            expect(calls[4].args).toEqual([{id: 10, pid: 42}]);
            expect(wrapper.vm.groupMembers).toEqual([{id: 42, name: "New Member"}]);
        });

        it("emits playerChange instead of a reload when the own player is added", async () => {
            const {wrapper, emitter} = await mountWithMembersLoaded({
                player: {...playerWithGroup, id: 42},
            });
            const playerChanges = collectPlayerChanges(emitter);
            respondApi(null, [], 200);

            await wrapper.vm.addPlayer(42);

            expect(calls.map(call => call.method)).toEqual([
                "userGroupMembers",
                "requiredGroups",
                "userGroupForbiddenGroups",
                "userGroupManagers",
                "addMember",
            ]);
            expect(playerChanges).toEqual(["playerChange"]);
            expect(wrapper.vm.groupMembers).toEqual(listData); // not reloaded
        });

        it("warns about required or forbidden groups on 400 and skips the reload", async () => {
            const {wrapper, emitter} = await mountWithMembersLoaded();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.addPlayer(42);

            expect(messages).toEqual([
                {text: Data.messages.errorRequiredForbiddenGroup, type: "warning", timeout: null},
            ]);
            expect(calls.map(call => call.method)).toEqual([
                "userGroupMembers",
                "requiredGroups",
                "userGroupForbiddenGroups",
                "userGroupManagers",
                "addMember",
            ]);
            expect(wrapper.vm.groupMembers).toEqual(listData); // not reloaded
        });

        it("makes no API call without a loaded group", async () => {
            const {wrapper} = mountGroupManagement();

            await wrapper.vm.addPlayer(42);

            expect(calls.length).toBe(0);
        });
    });

    describe("removePlayer()", () => {
        it("removes the player and reloads the member list", async () => {
            const {wrapper} = await mountWithMembersLoaded();
            respondApi(null, [], 200);

            await wrapper.vm.removePlayer(42);

            expect(calls.map(call => call.method)).toEqual([
                "userGroupMembers",
                "requiredGroups",
                "userGroupForbiddenGroups",
                "userGroupManagers",
                "removeMember",
                "userGroupMembers",
            ]);
            expect(calls[4].args).toEqual([{id: 10, pid: 42}]);
            expect(wrapper.vm.groupMembers).toEqual([]);
        });

        it("emits playerChange instead of a reload when the own player is removed", async () => {
            const {wrapper, emitter} = await mountWithMembersLoaded({
                player: {...playerWithGroup, id: 42},
            });
            const playerChanges = collectPlayerChanges(emitter);
            respondApi(null, [], 200);

            await wrapper.vm.removePlayer(42);

            expect(calls.map(call => call.method)).toEqual([
                "userGroupMembers",
                "requiredGroups",
                "userGroupForbiddenGroups",
                "userGroupManagers",
                "removeMember",
            ]);
            expect(playerChanges).toEqual(["playerChange"]);
            expect(wrapper.vm.groupMembers).toEqual(listData); // not reloaded
        });

        it("stays silent and skips the reload when the removal fails", async () => {
            const {wrapper, emitter} = await mountWithMembersLoaded();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.removePlayer(42);

            expect(calls.map(call => call.method)).toEqual([
                "userGroupMembers",
                "requiredGroups",
                "userGroupForbiddenGroups",
                "userGroupManagers",
                "removeMember",
            ]);
            expect(messages).toEqual([]);
            expect(wrapper.vm.groupMembers).toEqual(listData); // not reloaded
        });

        it("makes no API call without a loaded group", async () => {
            const {wrapper} = mountGroupManagement();

            await wrapper.vm.removePlayer(42);

            expect(calls.length).toBe(0);
        });
    });

    describe("accept()", () => {
        it("accepts the application and reloads the applications", async () => {
            const {wrapper} = await mountWithApplicationsLoaded();
            respondApi(null, [{id: 5, player: {id: 42, name: "Player One"}, status: "accepted",
                created: new Date("2024-01-01T00:00:00Z")}], 200);

            await wrapper.vm.accept(5, 42);
            await flushPromises(); // accept() starts the getApplications() reload without awaiting it

            expect(calls.map(call => call.method)).toEqual([
                "applications",
                "acceptApplication",
                "applications",
            ]);
            expect(calls[1].args).toEqual([{id: 5}]);
            expect(wrapper.vm.groupApplications[0].status).toBe("accepted");
        });

        it("emits playerChange when the own player was accepted", async () => {
            const {wrapper, emitter} = await mountWithApplicationsLoaded({
                player: {...playerWithGroup, id: 42},
            });
            const playerChanges = collectPlayerChanges(emitter);
            respondApi(null, [], 200);

            await wrapper.vm.accept(5, 42);

            expect(calls.map(call => call.method)).toEqual([
                "applications",
                "acceptApplication",
                "applications",
            ]);
            expect(playerChanges).toEqual(["playerChange"]);
        });

        it("warns about required or forbidden groups on 400 and skips the reload", async () => {
            const {wrapper, emitter} = await mountWithApplicationsLoaded();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.accept(5, 42);

            expect(messages).toEqual([
                {text: Data.messages.errorRequiredForbiddenGroup, type: "warning", timeout: null},
            ]);
            expect(calls.map(call => call.method)).toEqual([
                "applications",
                "acceptApplication",
            ]);
            expect(wrapper.vm.groupApplications).toEqual(applicationData); // not reloaded
        });

        it("stays silent and skips the reload on any other error", async () => {
            const {wrapper, emitter} = await mountWithApplicationsLoaded();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 403);

            await wrapper.vm.accept(5, 42);

            expect(messages).toEqual([]);
            expect(calls.map(call => call.method)).toEqual([
                "applications",
                "acceptApplication",
            ]);
        });
    });

    describe("deny()", () => {
        it("denies the application and reloads the applications", async () => {
            const {wrapper} = await mountWithApplicationsLoaded();
            respondApi(null, [{id: 5, player: {id: 42, name: "Player One"}, status: "denied",
                created: new Date("2024-01-01T00:00:00Z")}], 200);

            await wrapper.vm.deny(5);

            expect(calls.map(call => call.method)).toEqual([
                "applications",
                "denyApplication",
                "applications",
            ]);
            expect(calls[1].args).toEqual([{id: 5}]);
            expect(wrapper.vm.groupApplications[0].status).toBe("denied");
        });

        it("reloads the applications even if the denial failed", async () => {
            const {wrapper, emitter} = await mountWithApplicationsLoaded();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.deny(5);

            expect(calls.map(call => call.method)).toEqual([
                "applications",
                "denyApplication",
                "applications",
            ]);
            expect(messages).toEqual([]); // the failed reload is silent, too
            expect(wrapper.vm.groupApplications).toEqual(applicationData); // kept
        });
    });
});
