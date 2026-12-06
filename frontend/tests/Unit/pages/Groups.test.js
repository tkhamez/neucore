import {beforeEach, describe, expect, it, vi} from "vitest";
import {createNanoEvents} from "nanoevents";
import Groups from "../../../src/pages/Groups.vue";
import {flushPromises, mountWithGlobals} from "../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

const publicGroupsData = [
    {id: 1, name: "Group One", description: "Open group.", autoAccept: true, isAutoManaged: false},
    {id: 2, name: "Group Two", description: "Managed group.", autoAccept: false, isAutoManaged: true},
];

const applicationsData = [
    {group: {id: 2}, status: "pending"},
];

const player = {
    id: 0,
    name: "",
    hasPassword: false,
    status: "",
    roles: [],
    characters: [],
    groups: [{id: 1}],
    managerGroups: [],
    managerApps: [],
};

function mountGroups(options = {}) {
    // the component emits "playerChange" during mounted(), so the listener
    // must be registered before the mount — use a custom emitter
    const emitter = createNanoEvents();
    const playerChanges = [];
    emitter.on("playerChange", () => playerChanges.push("playerChange"));
    const messages = [];
    emitter.on("message", message => messages.push(message));
    const result = mountWithGlobals(Groups, {
        store: {player},
        global: {config: {globalProperties: {emitter}}},
        ...options,
    });
    return {...result, emitter, playerChanges, messages};
}

/**
 * Characterisation tests for the API call sites in src/pages/Groups.vue:
 * getPublicGroups() and getApplications() (on mount, errors keep the data
 * null instead of empty), apply(), cancel() and leave() (their callbacks
 * ignore errors and always reload the applications). The bootstrap Modal is
 * a no-op double (the test alias for the bootstrap package).
 */
describe("Groups.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("on mount", () => {
        it("emits the player change and loads the public groups and the applications", async () => {
            queueResponses(
                {error: null, data: publicGroupsData, statusCode: 200},
                {error: null, data: applicationsData, statusCode: 200},
            );
            const {wrapper, playerChanges} = mountGroups();
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupPublic"],
                ["PlayerApi", "showApplications"],
            ]);
            expect(playerChanges).toEqual(["playerChange"]);
            expect(wrapper.vm.groups).toEqual(publicGroupsData);
            expect(wrapper.vm.applications).toEqual(applicationsData);
        });

        it("keeps groups and applications null and stays silent when the requests fail", () => {
            respondApi("Error", null, 403);
            const {wrapper, messages} = mountGroups();

            expect(calls.length).toBe(2);
            expect(wrapper.vm.groups).toBeNull();
            expect(wrapper.vm.applications).toBeNull();
            expect(messages).toEqual([]);
        });
    });

    describe("apply()", () => {
        it("applies for the group and reloads the applications", async () => {
            queueResponses(
                {error: null, data: publicGroupsData, statusCode: 200},
                {error: null, data: applicationsData, statusCode: 200},
            );
            const {wrapper, playerChanges} = mountGroups();

            await wrapper.vm.apply(2);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupPublic"],
                ["PlayerApi", "showApplications"],
                ["PlayerApi", "addApplication"],
                ["PlayerApi", "showApplications"],
            ]);
            expect(calls[2].args).toEqual([{gid: 2}]);
            expect(playerChanges).toEqual(["playerChange", "playerChange"]);
        });
    });

    describe("cancel()", () => {
        it("removes the application and reloads the applications", async () => {
            queueResponses(
                {error: null, data: publicGroupsData, statusCode: 200},
                {error: null, data: applicationsData, statusCode: 200},
            );
            const {wrapper, playerChanges} = mountGroups();

            await wrapper.vm.cancel(2);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupPublic"],
                ["PlayerApi", "showApplications"],
                ["PlayerApi", "removeApplication"],
                ["PlayerApi", "showApplications"],
            ]);
            expect(calls[2].args).toEqual([{gid: 2}]);
            // unlike apply(), cancel() does not emit the player change
            expect(playerChanges).toEqual(["playerChange"]);
        });
    });

    describe("askLeave()/leave()", () => {
        it("leaves directly for an auto-accept group", async () => {
            queueResponses(
                {error: null, data: publicGroupsData, statusCode: 200},
                {error: null, data: applicationsData, statusCode: 200},
            );
            const {wrapper, playerChanges} = mountGroups();

            await wrapper.vm.askLeave(1, "Group One", true);
            // askLeave() starts leave() without awaiting it; let that chain settle
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupPublic"],
                ["PlayerApi", "showApplications"],
                ["PlayerApi", "leaveGroup"],
                ["PlayerApi", "showApplications"],
            ]);
            expect(calls[2].args).toEqual([{gid: 1}]);
            expect(wrapper.vm.groupToLeave).toBeNull();
            expect(playerChanges).toEqual(["playerChange", "playerChange"]);
        });

        it("leaves after the confirmation modal for a regular group", async () => {
            queueResponses(
                {error: null, data: publicGroupsData, statusCode: 200},
                {error: null, data: applicationsData, statusCode: 200},
            );
            const {wrapper, playerChanges} = mountGroups();

            wrapper.vm.askLeave(2, "Group Two", false);
            expect(wrapper.vm.groupToLeave).toEqual({id: 2, name: "Group Two"});
            expect(calls.length).toBe(2); // no API call before confirmation

            await wrapper.vm.leave();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupPublic"],
                ["PlayerApi", "showApplications"],
                ["PlayerApi", "leaveGroup"],
                ["PlayerApi", "showApplications"],
            ]);
            expect(calls[2].args).toEqual([{gid: 2}]);
            expect(wrapper.vm.groupToLeave).toBeNull();
            expect(playerChanges).toEqual(["playerChange", "playerChange"]);
        });
    });
});
