import {beforeEach, describe, expect, it, vi} from "vitest";
import {createNanoEvents} from "nanoevents";
import {nextTick} from "vue";
import Home from "../../../src/pages/Home.vue";
import {mountWithGlobals} from "../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

const loginsData = [
    {id: 1, name: "core.default", description: "", esiScopes: "openid", eveRoles: []},
    {
        id: 2,
        name: "core.tracking",
        description: "",
        esiScopes: "esi-characters.read_corporation_roles.v1",
        eveRoles: [],
    },
];

const playerData = {
    id: 1,
    name: "Player One",
    hasPassword: false,
    status: "",
    roles: [],
    characters: [],
    groups: [],
    managerGroups: [],
    managerApps: [],
};

function mountHome(options = {}) {
    // the component emits "playerChange" during mounted(), so the listener
    // must be registered before the mount — use a custom emitter
    const emitter = createNanoEvents();
    const playerChanges = [];
    emitter.on("playerChange", () => playerChanges.push("playerChange"));
    const messages = [];
    emitter.on("message", message => messages.push(message));
    const result = mountWithGlobals(Home, {
        global: {
            stubs: {EsiTokens: true, TitleLogo: true},
            config: {globalProperties: {emitter}},
        },
        ...options,
    });
    return {...result, emitter, playerChanges, messages};
}

/**
 * Characterisation tests for the API call sites in src/pages/Home.vue:
 * getEveLogins() (on mount), makeMain() (PlayerApi.setMain, silent on
 * error), passwordLoginSubmit() (AuthApi.userAuthPasswordLogin, 204 →
 * 'Success' + page reload, anything else → 'Login failed.') and
 * checkDeactivated() (PlayerApi.groupsDisabled, driven by the player()
 * watcher — the test store's setPlayer() setter triggers it; the readonly
 * state exposure only blocks direct state assignments). The
 * esi-tokens and title-logo sub-components are stubbed.
 */
describe("Home.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("getEveLogins() (on mount)", () => {
        it("emits the player change and loads the EVE logins", async () => {
            respondApi(null, loginsData, 200);
            const {wrapper, playerChanges} = mountHome();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
            ]);
            expect(playerChanges).toEqual(["playerChange"]);
            expect(wrapper.vm.eveLogins).toEqual(loginsData);
        });

        it("keeps the logins null and stays silent when the request fails", () => {
            respondApi("Error", null, 403);
            const {wrapper, messages} = mountHome();

            expect(calls.length).toBe(1);
            expect(wrapper.vm.eveLogins).toBeNull();
            expect(messages).toEqual([]);
        });
    });

    describe("makeMain()", () => {
        it("sets the main character and emits the player change", async () => {
            respondApi(null, null, 200);
            const {wrapper, playerChanges} = mountHome();

            await wrapper.vm.makeMain(7);
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "setMain"],
            ]);
            expect(calls[1].args).toEqual([7, expect.any(Function)]);
            expect(playerChanges).toEqual(["playerChange", "playerChange"]);
        });

        it("stays silent and does not emit on error", async () => {
            respondApi(null, null, 200); // mount
            const {wrapper, playerChanges, messages} = mountHome();
            respondApi("Error", null, 403);

            await wrapper.vm.makeMain(7);

            expect(calls.length).toBe(2);
            expect(playerChanges).toEqual(["playerChange"]); // only the one from mount
            expect(messages).toEqual([]);
        });
    });

    describe("passwordLoginSubmit()", () => {
        it("reloads the page on a 204", async () => {
            const reloadSpy = vi.spyOn(window.location, "reload").mockImplementation(() => {});
            respondApi(null, null, 200); // mount
            const {wrapper} = mountHome();
            respondApi(null, null, 204);

            wrapper.vm.passwordLoginAccountId = "123";
            wrapper.vm.passwordLoginPassword = "secret";
            await wrapper.vm.passwordLoginSubmit();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["AuthApi", "userAuthPasswordLogin"],
            ]);
            expect(calls[1].args).toEqual(["123", "secret", expect.any(Function)]);
            expect(wrapper.vm.passwordLoginMessage).toBe("Success");
            expect(reloadSpy).toHaveBeenCalledTimes(1);
            reloadSpy.mockRestore();
        });

        it("reports 'Login failed.' on any other status", async () => {
            const reloadSpy = vi.spyOn(window.location, "reload").mockImplementation(() => {});
            respondApi(null, null, 200); // mount
            const {wrapper} = mountHome();
            respondApi("Error", null, 401);

            wrapper.vm.passwordLoginAccountId = "123";
            wrapper.vm.passwordLoginPassword = "secret";
            await wrapper.vm.passwordLoginSubmit();

            expect(wrapper.vm.passwordLoginMessage).toBe("Login failed.");
            expect(reloadSpy).not.toHaveBeenCalled();
            reloadSpy.mockRestore();
        });
    });

    describe("checkDeactivated() (player watcher)", () => {
        it("checks the disabled groups when the player changes", async () => {
            respondApi(null, loginsData, 200); // mount
            const {wrapper, store} = mountHome();
            respondApi(null, {withoutDelay: true}, 200);

            store.setPlayer(playerData);
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["PlayerApi", "groupsDisabled"],
            ]);
            expect(calls[1].args).toEqual([expect.any(Function)]);
            expect(wrapper.vm.deactivated).toEqual({withoutDelay: true});
        });

        it("keeps the deactivated data empty and stays silent when the request fails", async () => {
            respondApi(null, loginsData, 200); // mount
            const {wrapper, store, messages} = mountHome();
            respondApi("Error", null, 403);

            store.setPlayer(playerData);
            await nextTick();

            expect(calls.length).toBe(2);
            expect(wrapper.vm.deactivated).toEqual({});
            expect(messages).toEqual([]);
        });

        it("does not request the disabled groups when the player is null", async () => {
            respondApi(null, loginsData, 200); // mount
            const {wrapper, store} = mountHome();

            store.setPlayer(null);
            await nextTick();

            expect(calls.length).toBe(1); // the guard returns before the API call
            expect(wrapper.vm.deactivated).toEqual({});
        });
    });
});
