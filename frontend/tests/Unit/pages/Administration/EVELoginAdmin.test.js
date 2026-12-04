import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import EVELoginAdmin from "../../../../src/pages/Administration/EVELoginAdmin.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const loginData = [
    {id: 2, name: "EVE Login Two", description: "The second login.", esiScopes: "", eveRoles: []},
    {id: 3, name: "core.default", description: "", esiScopes: "", eveRoles: []},
];

const rolesData = ["alpha", "bravo"];

const tokensData = [
    {playerId: 7, playerName: "Player Seven", character: null, validToken: true, hasRoles: null},
];

function mountEveLoginAdmin(options = {}) {
    const editCalls = [];
    const editStub = {
        template: "<div class='edit-stub'></div>",
        methods: {
            hideModal() { editCalls.push("hideModal"); },
            showCreateModal() { editCalls.push("showCreateModal"); },
            showDeleteModal() { editCalls.push("showDeleteModal"); },
        },
    };
    const result = mountWithGlobals(EVELoginAdmin, {
        props: {route: ["EVELoginAdmin"]},
        global: {stubs: {Edit: editStub, Multiselect: true}},
        ...options,
    });
    return {...result, editCalls};
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

/**
 * Characterisation tests for the API call sites in
 * src/pages/Administration/EVELoginAdmin.vue: fetchLogins()/fetchRoles()
 * (on mount), fetchTokens() (route watcher), create(), deleteIt() and
 * update(). The <edit> component (EntityEdit) is stubbed and records its
 * hideModal() calls. The success paths set window.location.hash, which is
 * restored after each test.
 */
describe("EVELoginAdmin.vue", () => {
    let originalHash;

    beforeEach(() => {
        resetApiMock();
        originalHash = window.location.hash;
    });

    afterEach(() => {
        window.location.hash = originalHash;
    });

    describe("fetchLogins()/fetchRoles() (on mount)", () => {
        it("loads the logins and the roles on mount", () => {
            queueResponses(
                {error: null, data: loginData, statusCode: 200}, // fetchLogins
                {error: null, data: rolesData, statusCode: 200}, // fetchRoles
            );
            const {wrapper} = mountEveLoginAdmin();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["SettingsApi", "userSettingsEveLoginRoles"],
            ]);
            expect(calls[0].args).toEqual([expect.any(Function)]);
            expect(calls[1].args).toEqual([expect.any(Function)]);
            expect(wrapper.vm.logins).toEqual(loginData);
            expect(wrapper.vm.allEveRoles).toEqual(rolesData);
            expect(wrapper.vm.activeLogin).toBeNull();
            expect(wrapper.vm.contentType).toBe("login");
        });

        it("keeps the logins and roles empty and stays silent when the requests fail", () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(2);
            expect(wrapper.vm.logins).toEqual([]);
            expect(wrapper.vm.allEveRoles).toEqual([]);
            expect(messages).toEqual([]);
        });
    });

    describe("fetchTokens() (route watcher)", () => {
        it("loads the tokens when the route points to a login with the tokens tab", async () => {
            queueResponses(
                {error: null, data: loginData, statusCode: 200},
                {error: null, data: rolesData, statusCode: 200},
                {error: null, data: tokensData, statusCode: 200}, // fetchTokens
            );
            const {wrapper} = mountEveLoginAdmin();
            await nextTick();
            await wrapper.setProps({route: ["EVELoginAdmin", "2", "tokens"]});

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["SettingsApi", "userSettingsEveLoginRoles"],
                ["SettingsApi", "userSettingsEveLoginTokens"],
            ]);
            expect(calls[2].args).toEqual([2, expect.any(Function)]);
            expect(wrapper.vm.activeLogin).toEqual(loginData[0]);
            expect(wrapper.vm.contentType).toBe("tokens");
            // Data.envVars.backendHost is null in the test environment
            expect(wrapper.vm.loginUrl).toBe("null/login/EVE Login Two");
            expect(wrapper.vm.disabled).toBe(false);
            expect(wrapper.vm.tokens).toEqual(tokensData);
        });

        it("redirects to the login tab for the default login and does not load the tokens", async () => {
            queueResponses(
                {error: null, data: loginData, statusCode: 200},
                {error: null, data: rolesData, statusCode: 200},
            );
            const {wrapper} = mountEveLoginAdmin();
            await nextTick();
            await wrapper.setProps({route: ["EVELoginAdmin", "3", "tokens"]});

            // getLogin() redirects to the login tab (the browser prepends the
            // "#" when assigning to location.hash) and skips fetchTokens()
            // for the default login
            expect(window.location.hash).toBe("#EVELoginAdmin/3/login");
            expect(calls.length).toBe(2);
            expect(wrapper.vm.activeLogin).toEqual(loginData[1]);
            expect(wrapper.vm.tokens).toEqual([]);
        });

        it("keeps the tokens empty and stays silent when the request fails", async () => {
            queueResponses(
                {error: null, data: loginData, statusCode: 200},
                {error: null, data: rolesData, statusCode: 200},
            );
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);
            await nextTick();
            await wrapper.setProps({route: ["EVELoginAdmin", "2", "tokens"]});

            expect(calls.length).toBe(3);
            expect(wrapper.vm.tokens).toEqual([]);
            expect(messages).toEqual([]);
        });
    });

    describe("create()", () => {
        it("creates the login and reloads the list", () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter, editCalls} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);

            queueResponses(
                {error: null, data: {id: 8}, statusCode: 200}, // create
                {error: null, data: loginData, statusCode: 200}, // fetchLogins reload
            );
            wrapper.vm.create("my login");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["SettingsApi", "userSettingsEveLoginRoles"],
                ["SettingsApi", "userSettingsEveLoginCreate"],
                ["SettingsApi", "userSettingsEveLoginList"],
            ]);
            expect(calls[2].args).toEqual(["my login", expect.any(Function)]);
            expect(window.location.hash).toBe("#EVELoginAdmin/8");
            expect(editCalls).toEqual(["hideModal"]);
            expect(messages).toEqual([{text: "Login created.", type: "success", timeout: 1500}]);
            expect(wrapper.vm.logins).toEqual(loginData);
        });

        it("reports a 400 as 'Missing or invalid name.'", () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);
            respondApi(null, null, 400);

            wrapper.vm.create("my login");

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{text: "Missing or invalid name.", type: "danger", timeout: null}]);
        });

        it("reports other errors as 'Error creating login.'", () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            wrapper.vm.create("my login");

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{text: "Error creating login.", type: "danger", timeout: null}]);
        });
    });

    describe("deleteIt()", () => {
        it("deletes the login and reloads the list", () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter, editCalls} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);
            respondApi(null, loginData, 200);

            wrapper.vm.deleteIt(2);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["SettingsApi", "userSettingsEveLoginRoles"],
                ["SettingsApi", "userSettingsEveLoginDelete"],
                ["SettingsApi", "userSettingsEveLoginList"],
            ]);
            expect(calls[2].args).toEqual([2, expect.any(Function)]);
            expect(window.location.hash).toBe("#EVELoginAdmin");
            expect(editCalls).toEqual(["hideModal"]);
            expect(messages).toEqual([{text: "Login deleted.", type: "success", timeout: 1500}]);
            expect(wrapper.vm.logins).toEqual(loginData);
        });

        it("keeps the list on error", () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 404);

            wrapper.vm.deleteIt(2);

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{text: "Error deleting login", type: "danger", timeout: null}]);
            expect(wrapper.vm.logins).toEqual([]);
        });
    });

    describe("update()", () => {
        it("saves the active login and reloads the list", async () => {
            queueResponses(
                {error: null, data: loginData, statusCode: 200},
                {error: null, data: rolesData, statusCode: 200},
            );
            const {wrapper, emitter} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);
            await nextTick();
            await wrapper.setProps({route: ["EVELoginAdmin", "2", "login"]});
            respondApi(null, loginData, 200);

            wrapper.vm.update();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["SettingsApi", "userSettingsEveLoginRoles"],
                ["SettingsApi", "userSettingsEveLoginUpdate"],
                ["SettingsApi", "userSettingsEveLoginList"],
            ]);
            // the active login object itself is sent
            expect(calls[2].args[0]).toBe(wrapper.vm.activeLogin);
            expect(calls[2].args[1]).toBeTypeOf("function");
            expect(messages).toEqual([{text: "Login saved.", type: "success", timeout: 1500}]);
        });

        it("reports a 400 as 'Missing or invalid name.'", async () => {
            queueResponses(
                {error: null, data: loginData, statusCode: 200},
                {error: null, data: rolesData, statusCode: 200},
            );
            const {wrapper, emitter} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);
            await nextTick();
            await wrapper.setProps({route: ["EVELoginAdmin", "2", "login"]});
            respondApi(null, null, 400);

            wrapper.vm.update();

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{text: "Missing or invalid name.", type: "danger", timeout: null}]);
        });

        it("reports other errors as 'Error saving login.'", async () => {
            queueResponses(
                {error: null, data: loginData, statusCode: 200},
                {error: null, data: rolesData, statusCode: 200},
            );
            const {wrapper, emitter} = mountEveLoginAdmin();
            const messages = collectMessages(emitter);
            await nextTick();
            await wrapper.setProps({route: ["EVELoginAdmin", "2", "login"]});
            respondApi("Error", null, 500);

            wrapper.vm.update();

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{text: "Error saving login.", type: "danger", timeout: null}]);
        });
    });
});
