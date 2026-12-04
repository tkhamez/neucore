import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import PluginAdmin from "../../../../src/pages/Administration/PluginAdmin.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const pluginListData = [
    {id: 3, name: "Plugin Three"},
    {id: 4, name: "Plugin Four"},
];

const groupsData = [
    {id: 1, name: "Group One"},
    {id: 2, name: "Group Two"},
];

const configurationsData = [
    {
        directoryName: "config-three",
        name: "Config Three",
        types: ["service"],
        URLs: [],
        textTop: "",
        textAccount: "",
        textRegister: "",
        textPending: "",
        configurationData: "",
    },
];

const pluginData = {
    id: 3,
    name: "Plugin Three",
    configurationFile: {types: ["service"]},
    configurationDatabase: {
        directoryName: "config-three",
        active: true,
        URLs: [],
        textTop: "",
        textAccount: "",
        textRegister: "",
        textPending: "",
        configurationData: "data",
        requiredGroups: [1],
    },
};

const playerWithRole = {
    id: 0,
    roles: ["plugin-admin"],
    characters: [],
    groups: [],
    managerGroups: [],
    managerApps: [],
};

function mountPluginAdmin(options = {}) {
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
    const result = mountWithGlobals(PluginAdmin, {
        props: {route: ["PluginAdmin"]},
        global: {stubs: {Edit: editStub, MarkdownHelpModal: true, Multiselect: true}},
        ...options,
    });
    return {...result, editCalls};
}

function mountWithPluginLoaded(options = {}) {
    queueResponses(
        {error: null, data: pluginListData, statusCode: 200},
        {error: null, data: groupsData, statusCode: 200},
        {error: null, data: configurationsData, statusCode: 200},
        {error: null, data: pluginData, statusCode: 200},
    );
    return mountPluginAdmin({
        props: {route: ["PluginAdmin", "3"]},
        store: {player: playerWithRole},
        ...options,
    });
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

/**
 * Characterisation tests for the API call sites in
 * src/pages/Administration/PluginAdmin.vue: getList(), getGroups(),
 * getConfigurations() and getPlugin() (on mount), create(), deleteIt(),
 * rename() and saveConfiguration(). The <edit> component (EntityEdit) is
 * stubbed and records its hideModal() calls. The mount order is significant:
 * getPlugin() only runs once both getGroups() and getConfigurations()
 * delivered their data. The success paths set window.location.hash, which is
 * restored after each test.
 */
describe("PluginAdmin.vue", () => {
    let originalHash;

    beforeEach(() => {
        resetApiMock();
        originalHash = window.location.hash;
    });

    afterEach(() => {
        window.location.hash = originalHash;
    });

    describe("on mount", () => {
        it("loads the plugin list, groups and configurations on mount", async () => {
            queueResponses(
                {error: null, data: pluginListData, statusCode: 200},
                {error: null, data: groupsData, statusCode: 200},
                {error: null, data: configurationsData, statusCode: 200},
            );
            const {wrapper} = mountPluginAdmin();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["PluginAdminApi", "pluginAdminList"],
                ["GroupApi", "userGroupAll"],
                ["PluginAdminApi", "pluginAdminConfigurations"],
            ]);
            expect(wrapper.vm.plugins).toEqual(pluginListData);
            expect(wrapper.vm.allGroups).toEqual(groupsData);
            expect(wrapper.vm.configurations).toEqual(configurationsData);
            expect(wrapper.vm.activePlugin).toBeNull();
        });

        it("loads the plugin from the route when the player has the plugin-admin role", async () => {
            const {wrapper} = mountWithPluginLoaded();
            await nextTick();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["PluginAdminApi", "pluginAdminList"],
                ["GroupApi", "userGroupAll"],
                ["PluginAdminApi", "pluginAdminConfigurations"],
                ["PluginAdminApi", "pluginAdminGet"],
            ]);
            expect(calls[3].args).toEqual(["3", expect.any(Function)]);
            expect(wrapper.vm.activePlugin).toEqual(pluginData);
            expect(wrapper.vm.isService).toBe(true);
            expect(wrapper.vm.requiredGroups).toEqual([groupsData[0]]);
            expect(wrapper.vm.URLs).toEqual([]);
        });

        it("does not load the plugin without the plugin-admin role", async () => {
            queueResponses(
                {error: null, data: pluginListData, statusCode: 200},
                {error: null, data: groupsData, statusCode: 200},
                {error: null, data: configurationsData, statusCode: 200},
                {error: null, data: pluginData, statusCode: 200},
            );
            const {wrapper} = mountPluginAdmin({
                props: {route: ["PluginAdmin", "3"]},
                store: {player: {...playerWithRole, roles: []}},
            });

            expect(calls.length).toBe(3);
            expect(wrapper.vm.activePlugin).toBeNull();
        });

        it("keeps the data empty and stays silent when the requests fail", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountPluginAdmin();
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(3);
            expect(wrapper.vm.plugins).toEqual([]);
            expect(wrapper.vm.allGroups).toBeNull();
            expect(wrapper.vm.configurations).toBeNull();
            expect(wrapper.vm.activePlugin).toBeNull();
            expect(messages).toEqual([]);
        });
    });

    describe("create()", () => {
        it("creates the plugin and reloads the list", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter, editCalls} = mountPluginAdmin();
            const messages = collectMessages(emitter);
            const settingsChanges = [];
            emitter.on("settingsChange", () => settingsChanges.push("settingsChange"));

            queueResponses(
                {error: null, data: {id: 7}, statusCode: 200}, // create
                {error: null, data: pluginListData, statusCode: 200}, // getList reload
            );
            await wrapper.vm.create("my plugin");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["PluginAdminApi", "pluginAdminList"],
                ["GroupApi", "userGroupAll"],
                ["PluginAdminApi", "pluginAdminConfigurations"],
                ["PluginAdminApi", "pluginAdminCreate"],
                ["PluginAdminApi", "pluginAdminList"],
            ]);
            expect(calls[3].args).toEqual(["my plugin", expect.any(Function)]);
            expect(window.location.hash).toBe("#PluginAdmin/7");
            expect(editCalls).toEqual(["hideModal"]);
            expect(settingsChanges).toEqual(["settingsChange"]);
            expect(messages).toEqual([{text: "Plugin created.", type: "success", timeout: 1500}]);
            expect(wrapper.vm.plugins).toEqual(pluginListData);
        });

        it("reports a 400 as 'Missing name.'", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountPluginAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.create("my plugin");

            expect(calls.length).toBe(4); // no reload
            expect(messages).toEqual([{text: "Missing name.", type: "danger", timeout: null}]);
        });

        it("reports other errors as 'Error creating plugin.'", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountPluginAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.create("my plugin");

            expect(calls.length).toBe(4); // no reload
            expect(messages).toEqual([{text: "Error creating plugin.", type: "danger", timeout: null}]);
        });
    });

    describe("deleteIt()", () => {
        it("deletes the plugin and reloads the list", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter, editCalls} = mountPluginAdmin();
            const messages = collectMessages(emitter);
            const settingsChanges = [];
            emitter.on("settingsChange", () => settingsChanges.push("settingsChange"));
            respondApi(null, pluginListData, 200);

            await wrapper.vm.deleteIt(3);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["PluginAdminApi", "pluginAdminList"],
                ["GroupApi", "userGroupAll"],
                ["PluginAdminApi", "pluginAdminConfigurations"],
                ["PluginAdminApi", "pluginAdminDelete"],
                ["PluginAdminApi", "pluginAdminList"],
            ]);
            expect(calls[3].args).toEqual([3, expect.any(Function)]);
            expect(window.location.hash).toBe("#PluginAdmin");
            expect(editCalls).toEqual(["hideModal"]);
            expect(settingsChanges).toEqual(["settingsChange"]);
            expect(messages).toEqual([{text: "Plugin deleted.", type: "success", timeout: 1500}]);
        });

        it("keeps the list on error", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountPluginAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 404);

            await wrapper.vm.deleteIt(3);

            expect(calls.length).toBe(4); // no reload
            expect(messages).toEqual([{text: "Error deleting plugin", type: "danger", timeout: null}]);
            expect(wrapper.vm.plugins).toEqual([]);
        });
    });

    describe("rename()", () => {
        it("renames the plugin and reloads the list and the plugin", async () => {
            const {wrapper, emitter, editCalls} = mountWithPluginLoaded();
            await nextTick();
            const messages = collectMessages(emitter);

            queueResponses(
                {error: null, data: null, statusCode: 200}, // rename
                {error: null, data: pluginListData, statusCode: 200}, // getList
                {error: null, data: pluginData, statusCode: 200}, // getPlugin
            );
            await wrapper.vm.rename(3, "New Name");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["PluginAdminApi", "pluginAdminList"],
                ["GroupApi", "userGroupAll"],
                ["PluginAdminApi", "pluginAdminConfigurations"],
                ["PluginAdminApi", "pluginAdminGet"],
                ["PluginAdminApi", "pluginAdminRename"],
                ["PluginAdminApi", "pluginAdminList"],
                ["PluginAdminApi", "pluginAdminGet"],
            ]);
            expect(calls[4].args).toEqual([3, "New Name", expect.any(Function)]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(messages).toEqual([{text: "Plugin renamed.", type: "success", timeout: 1500}]);
        });

        it("reports a 400 as 'Missing name.'", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountPluginAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.rename(3, "New Name");

            expect(calls.length).toBe(4); // no reload
            expect(messages).toEqual([{text: "Missing name.", type: "danger", timeout: null}]);
        });

        it("reports other errors as 'Error renaming plugin.'", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountPluginAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.rename(3, "New Name");

            expect(calls.length).toBe(4); // no reload
            expect(messages).toEqual([{text: "Error renaming plugin.", type: "danger", timeout: null}]);
        });
    });

    describe("saveConfiguration()", () => {
        it("saves the configuration and reloads the list and the plugin", async () => {
            const {wrapper, emitter, editCalls} = mountWithPluginLoaded();
            await nextTick();
            await nextTick();
            const messages = collectMessages(emitter);

            wrapper.vm.URLs = [
                {url: "", title: "", target: ""},
                {url: "https://example.com", title: "Example", target: "_blank"},
            ];
            queueResponses(
                {error: null, data: null, statusCode: 200}, // saveConfiguration
                {error: null, data: pluginListData, statusCode: 200}, // getList
                {error: null, data: pluginData, statusCode: 200}, // getPlugin
            );
            await wrapper.vm.saveConfiguration();

            // empty URLs are filtered out, requiredGroups is reduced to the group IDs
            const expectedConfiguration = {
                directoryName: "config-three",
                active: true,
                URLs: [{url: "https://example.com", title: "Example", target: "_blank"}],
                textTop: "",
                textAccount: "",
                textRegister: "",
                textPending: "",
                configurationData: "data",
                requiredGroups: [1],
            };
            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["PluginAdminApi", "pluginAdminList"],
                ["GroupApi", "userGroupAll"],
                ["PluginAdminApi", "pluginAdminConfigurations"],
                ["PluginAdminApi", "pluginAdminGet"],
                ["PluginAdminApi", "pluginAdminSaveConfiguration"],
                ["PluginAdminApi", "pluginAdminList"],
                ["PluginAdminApi", "pluginAdminGet"],
            ]);
            expect(calls[4].args).toEqual([
                3,
                {configuration: JSON.stringify(expectedConfiguration)},
                expect.any(Function),
            ]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(messages).toEqual([{text: "Configuration updated.", type: "success", timeout: 1500}]);
        });

        it("reports a 400 as 'Missing name.' (same message as create/rename)", async () => {
            const {wrapper, emitter} = mountWithPluginLoaded();
            await nextTick();
            await nextTick();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.saveConfiguration();

            expect(calls.length).toBe(5); // no reload
            expect(messages).toEqual([{text: "Missing name.", type: "danger", timeout: null}]);
        });

        it("reports other errors as 'Error updating configuration.'", async () => {
            const {wrapper, emitter} = mountWithPluginLoaded();
            await nextTick();
            await nextTick();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.saveConfiguration();

            expect(calls.length).toBe(5); // no reload
            expect(messages).toEqual([{text: "Error updating configuration.", type: "danger", timeout: null}]);
        });
    });
});
