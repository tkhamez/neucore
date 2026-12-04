import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import GroupAdmin from "../../../../src/pages/Administration/GroupAdmin.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const groupData = [
    {id: 4, name: "Group Four", description: "The group.", visibility: "member",
        autoAccept: false, isDefault: false},
];

function mountGroupAdmin(options = {}) {
    const editCalls = [];
    const editStub = {
        template: "<div class='edit-stub'></div>",
        methods: {
            hideModal() { editCalls.push("hideModal"); },
            showCreateModal() { editCalls.push("showCreateModal"); },
            showDeleteModal() { editCalls.push("showDeleteModal"); },
            showEditModal() { editCalls.push("showEditModal"); },
        },
    };
    const result = mountWithGlobals(GroupAdmin, {
        props: {route: ["GroupAdmin"]},
        global: {stubs: {Edit: editStub, AddEntity: true, Admin: true}},
        ...options,
    });
    return {...result, editCalls};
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
 * src/pages/Administration/GroupAdmin.vue: getGroups() (on mount and on
 * route change), fetchMembers() (members content type), create(), deleteIt(),
 * rename() and changeDescriptionDelayed() (debounced description update).
 * The <edit> component (EntityEdit) is stubbed and records its hideModal()
 * calls; <add-entity> and <admin> are stubbed. The success paths set
 * window.location.hash, which is restored after each test.
 */
describe("GroupAdmin.vue", () => {
    let originalHash;

    beforeEach(() => {
        resetApiMock();
        originalHash = window.location.hash;
    });

    afterEach(() => {
        window.location.hash = originalHash;
        vi.clearAllTimers();
        vi.useRealTimers();
    });

    describe("getGroups() (on mount)", () => {
        it("loads the groups on mount and sets the data of the group from the route", async () => {
            respondApi(null, groupData, 200);
            const {wrapper} = mountGroupAdmin({props: {route: ["GroupAdmin", "4", "managers"]}});
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupAll"],
            ]);
            expect(calls[0].args).toEqual([expect.any(Function)]);
            expect(wrapper.vm.groups).toEqual(groupData);
            expect(wrapper.vm.groupName).toBe("Group Four");
            expect(wrapper.vm.groupDescription).toBe("The group.");
            expect(wrapper.vm.contentType).toBe("managers");
        });

        it("loads the members for the members content type", async () => {
            respondApi(null, groupData, 200);
            const {wrapper} = mountGroupAdmin({props: {route: ["GroupAdmin", "4", "members"]}});
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupAll"],
                ["GroupApi", "userGroupMembers"],
            ]);
            expect(calls[1].args).toEqual([4, expect.any(Function)]);
            expect(wrapper.vm.members).toEqual(groupData);
            expect(wrapper.vm.membersLoaded).toBe(true);
        });

        it("keeps groups empty and stays silent when the request fails", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountGroupAdmin();
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(1);
            expect(wrapper.vm.groups).toEqual([]);
            expect(wrapper.vm.groupName).toBe("");
            expect(messages).toEqual([]);
        });
    });

    describe("create()", () => {
        it("creates the group, closes the modal and reloads the groups", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter, editCalls} = mountGroupAdmin();
            const messages = collectMessages(emitter);
            queueResponses(
                {error: null, data: {id: 9}, statusCode: 200}, // create
                {error: null, data: groupData, statusCode: 200}, // reload
            );

            await wrapper.vm.create("My Group");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupAll"],
                ["GroupApi", "userGroupCreate"],
                ["GroupApi", "userGroupAll"],
            ]);
            expect(calls[1].args).toEqual(["My Group", expect.any(Function)]);
            expect(messages).toEqual([{text: "Group created.", type: "success", timeout: 1500}]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(window.location.hash).toBe("#GroupAdmin/9");
        });

        it("reports an existing group name as an error", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter} = mountGroupAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 409);

            await wrapper.vm.create("Group Four");

            expect(messages).toEqual([
                {text: "A group with this name already exists.", type: "danger", timeout: null},
            ]);
        });

        it("reports an invalid name as an error", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter} = mountGroupAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.create("My Group");

            expect(messages).toEqual([{text: "Invalid name.", type: "danger", timeout: null}]);
        });

        it("reports any other error", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter} = mountGroupAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.create("My Group");

            expect(messages).toEqual([{text: "Error creating group.", type: "danger", timeout: null}]);
        });
    });

    describe("deleteIt()", () => {
        it("deletes the group, closes the modal and reloads the groups", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter, editCalls} = mountGroupAdmin({
                props: {route: ["GroupAdmin", "4"]},
            });
            const messages = collectMessages(emitter);
            const playerChanges = collectPlayerChanges(emitter);
            respondApi(null, [], 200);

            await wrapper.vm.deleteIt(4);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupAll"],
                ["GroupApi", "userGroupDelete"],
                ["GroupApi", "userGroupAll"],
            ]);
            expect(calls[1].args).toEqual([4, expect.any(Function)]);
            expect(messages).toEqual([{text: "Group deleted.", type: "success", timeout: 1500}]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(playerChanges).toEqual(["playerChange"]);
            expect(window.location.hash).toBe("#GroupAdmin");
            expect(wrapper.vm.groupId).toBeNull();
            expect(wrapper.vm.contentType).toBe("");
            expect(wrapper.vm.groupDescription).toBe("");
            // the reloaded list no longer contains the group, so the name
            // is not reset by setActiveGroupData()
            expect(wrapper.vm.groupName).toBe("Group Four");
        });

        it("reports a deletion failure and keeps the group", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter, editCalls} = mountGroupAdmin({
                props: {route: ["GroupAdmin", "4"]},
            });
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.deleteIt(4);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupAll"],
                ["GroupApi", "userGroupDelete"],
            ]);
            expect(messages).toEqual([{text: "Error deleting group", type: "danger", timeout: null}]);
            expect(editCalls).toEqual([]);
            expect(wrapper.vm.groupId).toBe(4);
        });
    });

    describe("rename()", () => {
        it("renames the group, closes the modal and reloads the groups", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter, editCalls} = mountGroupAdmin();
            const messages = collectMessages(emitter);
            const playerChanges = collectPlayerChanges(emitter);
            queueResponses(
                {error: null, data: null, statusCode: 200}, // rename
                {error: null, data: groupData, statusCode: 200}, // reload
            );

            await wrapper.vm.rename(4, "New Name");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupAll"],
                ["GroupApi", "userGroupRename"],
                ["GroupApi", "userGroupAll"],
            ]);
            expect(calls[1].args).toEqual([4, "New Name", expect.any(Function)]);
            expect(messages).toEqual([{text: "Group renamed.", type: "success", timeout: 1500}]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(playerChanges).toEqual(["playerChange"]);
        });

        it("reports an existing group name as an error", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter} = mountGroupAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 409);

            await wrapper.vm.rename(4, "Group Four");

            expect(calls.map(call => call.method)).toEqual(["userGroupAll", "userGroupRename"]); // no reload
            expect(messages).toEqual([{text: "A group with this name already exists.", type: "danger", timeout: null}]);
        });

        it("reports an invalid group name as an error", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter} = mountGroupAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.rename(4, "New Name");

            expect(messages).toEqual([{text: "Invalid group name.", type: "danger", timeout: null}]);
        });

        it("reports any other error", async () => {
            respondApi(null, groupData, 200);
            const {wrapper, emitter} = mountGroupAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.rename(4, "New Name");

            expect(messages).toEqual([{text: "Error renaming group.", type: "danger", timeout: null}]);
        });
    });

    describe("changeDescriptionDelayed()", () => {
        it("sends the description after the debounce delay", async () => {
            vi.useFakeTimers();
            respondApi(null, groupData, 200);
            const {wrapper, emitter} = mountGroupAdmin({props: {route: ["GroupAdmin", "4"]}});
            const messages = collectMessages(emitter);

            wrapper.vm.changeDescriptionDelayed("New description");
            expect(calls.length).toBe(1); // only the mount-time userGroupAll

            vi.advanceTimersByTime(250);
            await Promise.resolve(); // let the debounced function finish

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupAll"],
                ["GroupApi", "userGroupUpdateDescription"],
            ]);
            expect(calls[1].args).toEqual([4, "New description", expect.any(Function)]);
            expect(messages).toEqual([]);
        });

        it("reports an unauthorized change as an error", async () => {
            vi.useFakeTimers();
            respondApi(null, groupData, 200);
            const {wrapper, emitter} = mountGroupAdmin({props: {route: ["GroupAdmin", "4"]}});
            const messages = collectMessages(emitter);
            respondApi("Error", null, 403);

            wrapper.vm.changeDescriptionDelayed("New description");
            vi.advanceTimersByTime(250);
            await Promise.resolve(); // let the debounced function finish

            expect(messages).toEqual([{text: "Unauthorized.", type: "danger", timeout: null}]);
        });

        it("stays silent on any other error", async () => {
            vi.useFakeTimers();
            respondApi(null, groupData, 200);
            const {wrapper, emitter} = mountGroupAdmin({props: {route: ["GroupAdmin", "4"]}});
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            wrapper.vm.changeDescriptionDelayed("New description");
            vi.advanceTimersByTime(250);
            await Promise.resolve(); // let the debounced function finish

            expect(messages).toEqual([]);
        });
    });
});
