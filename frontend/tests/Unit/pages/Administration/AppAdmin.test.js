import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import AppAdmin from "../../../../src/pages/Administration/AppAdmin.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const appListData = [
    {id: 5, name: "App Five"},
    {id: 6, name: "App Six"},
];

function mountAppAdmin(options = {}) {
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
    const result = mountWithGlobals(AppAdmin, {
        props: {route: ["AppAdmin"]},
        global: {stubs: {Edit: editStub, Admin: true}},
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
 * src/pages/Administration/AppAdmin.vue: getApps() (on mount), create(),
 * deleteIt() and rename(). The <edit> component (EntityEdit) is stubbed and
 * records its hideModal() calls; the <admin> component (EntityRelationEdit)
 * is stubbed. The success paths set window.location.hash, which is restored
 * after each test.
 */
describe("AppAdmin.vue", () => {
    let originalHash;

    beforeEach(() => {
        resetApiMock();
        originalHash = window.location.hash;
    });

    afterEach(() => {
        window.location.hash = originalHash;
    });

    describe("getApps() (on mount)", () => {
        it("loads the apps on mount and sets the name of the app from the route", async () => {
            respondApi(null, appListData, 200);
            const {wrapper} = mountAppAdmin({props: {route: ["AppAdmin", "5", "groups"]}});
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AppApi", "userAppAll"],
            ]);
            expect(calls[0].args).toEqual([expect.any(Function)]);
            expect(wrapper.vm.apps).toEqual(appListData);
            expect(wrapper.vm.appId).toBe(5);
            expect(wrapper.vm.appName).toBe("App Five");
            expect(wrapper.vm.contentType).toBe("groups");
        });

        it("keeps apps empty and stays silent when the request fails", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountAppAdmin();
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(1);
            expect(wrapper.vm.apps).toEqual([]);
            expect(wrapper.vm.appName).toBe("");
            expect(messages).toEqual([]);
        });
    });

    describe("create()", () => {
        it("creates the app, closes the modal and reloads the apps", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter, editCalls} = mountAppAdmin();
            const messages = collectMessages(emitter);
            queueResponses(
                {error: null, data: {id: 99}, statusCode: 200}, // create
                {error: null, data: appListData, statusCode: 200}, // reload via getApps
            );

            await wrapper.vm.create("My App");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AppApi", "userAppAll"],
                ["AppApi", "create"],
                ["AppApi", "userAppAll"],
            ]);
            expect(calls[1].args).toEqual(["My App", expect.any(Function)]);
            expect(messages).toEqual([{text: "App created.", type: "success", timeout: 1500}]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(window.location.hash).toBe("#AppAdmin/99");
        });

        it("reports an existing app name as an error", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter, editCalls} = mountAppAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 409);

            await wrapper.vm.create("App Five");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AppApi", "userAppAll"],
                ["AppApi", "create"],
            ]);
            expect(messages).toEqual([
                {text: "An app with this name already exists.", type: "danger", timeout: null},
            ]);
            expect(editCalls).toEqual([]);
        });

        it("reports an invalid name as an error", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter} = mountAppAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.create("My App");

            expect(messages).toEqual([{text: "Invalid name.", type: "danger", timeout: null}]);
        });

        it("reports any other error", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter} = mountAppAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.create("My App");

            expect(messages).toEqual([{text: "Error creating app.", type: "danger", timeout: null}]);
        });
    });

    describe("deleteIt()", () => {
        it("deletes the app, closes the modal and reloads the apps", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter, editCalls} = mountAppAdmin({
                props: {route: ["AppAdmin", "5"]},
            });
            const messages = collectMessages(emitter);
            const playerChanges = collectPlayerChanges(emitter);
            respondApi(null, [], 200);

            await wrapper.vm.deleteIt(5);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AppApi", "userAppAll"],
                ["AppApi", "callDelete"],
                ["AppApi", "userAppAll"],
            ]);
            expect(calls[1].args).toEqual([5, expect.any(Function)]);
            expect(messages).toEqual([{text: "App deleted.", type: "success", timeout: 1500}]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(playerChanges).toEqual(["playerChange"]);
            expect(window.location.hash).toBe("#AppAdmin");
            expect(wrapper.vm.appId).toBeNull();
            expect(wrapper.vm.contentType).toBe("");
        });

        it("reports a deletion failure and keeps the app", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter, editCalls} = mountAppAdmin({
                props: {route: ["AppAdmin", "5"]},
            });
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.deleteIt(5);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AppApi", "userAppAll"],
                ["AppApi", "callDelete"],
            ]);
            expect(messages).toEqual([{text: "Error deleting app", type: "danger", timeout: null}]);
            expect(editCalls).toEqual([]);
            expect(wrapper.vm.appId).toBe(5);
        });
    });

    describe("rename()", () => {
        it("renames the app, closes the modal and reloads the apps", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter, editCalls} = mountAppAdmin();
            const messages = collectMessages(emitter);
            const playerChanges = collectPlayerChanges(emitter);
            queueResponses(
                {error: null, data: null, statusCode: 200}, // rename
                {error: null, data: appListData, statusCode: 200}, // reload via getApps
            );

            await wrapper.vm.rename(5, "New Name");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AppApi", "userAppAll"],
                ["AppApi", "rename"],
                ["AppApi", "userAppAll"],
            ]);
            expect(calls[1].args).toEqual([5, "New Name", expect.any(Function)]);
            expect(messages).toEqual([{text: "App renamed.", type: "success", timeout: 1500}]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(playerChanges).toEqual(["playerChange"]);
        });

        it("reports an existing app name as an error", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter} = mountAppAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 409);

            await wrapper.vm.rename(5, "App Six");

            expect(messages).toEqual([
                {text: "An app with this name already exists.", type: "danger", timeout: null},
            ]);
        });

        it("reports an invalid app name as an error", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter} = mountAppAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.rename(5, "New Name");

            expect(messages).toEqual([{text: "Invalid app name.", type: "danger", timeout: null}]);
        });

        it("reports any other error", async () => {
            respondApi(null, appListData, 200);
            const {wrapper, emitter} = mountAppAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.rename(5, "New Name");

            expect(messages).toEqual([{text: "Error renaming app.", type: "danger", timeout: null}]);
        });
    });
});
