import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import {createNanoEvents} from "nanoevents";
import {nextTick} from "vue";
import App from "../../src/App.vue";
import {mountWithGlobals} from "../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../mocks/neucoreJsClient.js"));

const settingsData = [
    {name: "esiHost", value: "https://esi.evetech.net"},
    {name: "customization_document_title", value: "Test Title"},
    {name: "customization_footer_text", value: "Footer text"},
    {name: "repository", value: "https://github.com/example"},
    {name: "navigationGeneralPlugins", value: "[1, 2]"},
];

const charData = {id: 42, name: "Auth Character"};

const playerData = {
    id: 7,
    name: "Player Seven",
    hasPassword: true,
    status: "Active",
    roles: ["user"],
    characters: [],
    groups: [],
    managerGroups: [],
    managerApps: [],
};

function mountApp(options = {}) {
    // the login handler emits the message during created(), so the listener
    // must be registered before the mount — use a custom emitter
    /** @type {import("nanoevents").Emitter<{message: (payload: any) => void}>} */
    const emitter = createNanoEvents();
    const messages = [];
    emitter.on("message", message => messages.push(message));
    const result = mountWithGlobals(App, {
        global: {
            stubs: {
                NavBar: true,
                PlayerModal: true,
                CopyText: true,
                Home: true,
                Groups: true,
                Service: true,
            },
            config: {globalProperties: {emitter}},
        },
        ...options,
    });
    return {...result, emitter, messages};
}

/**
 * Characterisation tests for the API call sites in src/App.vue:
 * getSettings() (SettingsApi.systemList, the values are mapped to an
 * object and the navigation* values are JSON-parsed), getCsrfHeader()
 * (AuthApi.authCsrfToken), getAuthenticatedCharacter()
 * (CharacterApi.userCharacterShow) and getPlayer()
 * (PlayerApi.userPlayerShow — skipped for the pages that emit
 * playerChange themselves), logout() (AuthApi.logout, hash reset + page
 * reload) and updateRoute() (AuthApi.result for the login routes). The
 * NavBar/PlayerModal/CopyText and page components are stubbed.
 */
describe("App.vue", () => {
    let originalHash;

    beforeEach(() => {
        resetApiMock();
        originalHash = window.location.hash;
    });

    afterEach(() => {
        window.location.hash = originalHash;
        vi.restoreAllMocks();
    });

    describe("created()", () => {
        it("loads the settings, the CSRF token and the authenticated character", async () => {
            queueResponses(
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
            );
            const {wrapper, store} = mountApp();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "systemList"],
                ["AuthApi", "authCsrfToken"],
                ["CharacterApi", "userCharacterShow"],
            ]);
            // the navigation* values are JSON-parsed, the others kept as-is
            expect(store.state.settings.esiHost).toBe("https://esi.evetech.net");
            expect(store.state.settings.navigationGeneralPlugins).toEqual([1, 2]);
            expect(wrapper.vm.csrfToken).toBe("csrf-token");
            expect(wrapper.vm.authChar).toEqual(charData);
            expect(wrapper.vm.authLoaded).toBe(true);
            expect(wrapper.vm.settingsLoaded).toBe(true);
            // the settings watcher sets the document title
            expect(document.title).toBe("Test Title");
        });

        it("keeps the app unauthenticated when the settings request fails", async () => {
            respondApi("Error", null, 500);
            const {wrapper} = mountApp();
            await nextTick();

            expect(calls.length).toBe(1); // the callback never runs
            expect(wrapper.vm.settingsLoaded).toBe(false);
            expect(wrapper.vm.csrfToken).toBe("");
            expect(wrapper.vm.authChar).toBeNull();
            expect(wrapper.vm.authLoaded).toBe(false);
        });
    });

    describe("mounted()", () => {
        it("does not request the player for the home page", async () => {
            queueResponses(
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
            );
            mountApp();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "systemList"],
                ["AuthApi", "authCsrfToken"],
                ["CharacterApi", "userCharacterShow"],
            ]);
        });

        it("requests the player for pages without a built-in player change", async () => {
            window.location.hash = "#Service";
            queueResponses(
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
                {error: null, data: playerData, statusCode: 200},
            );
            const {store} = mountApp();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "systemList"],
                ["AuthApi", "authCsrfToken"],
                ["CharacterApi", "userCharacterShow"],
                ["PlayerApi", "userPlayerShow"],
            ]);
            expect(store.state.player).toEqual(playerData);
        });

        it("clears the player and the authenticated character when the player request fails", async () => {
            window.location.hash = "#Service";
            queueResponses(
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
            );
            respondApi("Error", null, 403);
            const {wrapper, store} = mountApp();
            await nextTick();

            expect(calls.length).toBe(4);
            expect(store.state.player).toBeNull();
            expect(wrapper.vm.authChar).toBeNull();
        });
    });

    describe("logout()", () => {
        it("resets the hash and reloads the page", async () => {
            const reloadSpy = vi.spyOn(window.location, "reload").mockImplementation(() => {});
            queueResponses(
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
            );
            const {wrapper} = mountApp();
            await nextTick();

            await wrapper.vm.logout();

            expect(calls[calls.length - 1]).toEqual({
                className: "AuthApi",
                method: "logout",
                args: [expect.any(Function)],
            });
            expect(window.location.hash).toBe("");
            expect(reloadSpy).toHaveBeenCalledTimes(1);
        });
    });

    describe("updateRoute() (login routes)", () => {
        it("requests the login result and clears the hash without a message for the login route", async () => {
            window.location.hash = "#login";
            queueResponses(
                {error: null, data: {success: true, message: "Logged in."}, statusCode: 200},
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
                {error: null, data: playerData, statusCode: 200},
            );
            const {messages} = mountApp();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AuthApi", "result"],
                ["SettingsApi", "systemList"],
                ["AuthApi", "authCsrfToken"],
                ["CharacterApi", "userCharacterShow"],
                ["PlayerApi", "userPlayerShow"],
            ]);
            expect(window.location.hash).toBe("");
            expect(messages).toEqual([]);
        });

        it("reports a failed login as an error", async () => {
            window.location.hash = "#login";
            queueResponses(
                {error: null, data: {success: false, message: "Invalid code."}, statusCode: 200},
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
                {error: null, data: playerData, statusCode: 200},
            );
            const {messages} = mountApp();
            await nextTick();

            expect(messages).toEqual([{text: "Invalid code.", type: "danger", timeout: null}]);
        });

        it("reports a successful login-alt with the success message", async () => {
            window.location.hash = "#login-alt";
            queueResponses(
                {error: null, data: {success: true, message: "Logged in."}, statusCode: 200},
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
                {error: null, data: playerData, statusCode: 200},
            );
            const {messages} = mountApp();
            await nextTick();

            expect(messages).toEqual([{text: "Logged in.", type: "success", timeout: 5000}]);
        });

        it("redirects the login-mail route to the mail settings without a result request", async () => {
            window.location.hash = "#login-mail";
            queueResponses(
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
                {error: null, data: playerData, statusCode: 200},
            );
            mountApp();
            await nextTick();

            expect(window.location.hash).toBe("#SystemSettings/Mails");
            expect(calls.map(call => call.method)).not.toContain("result");
        });
    });

    describe("showMessage() (message event)", () => {
        it("shows the message and clears it after the timeout", () => {
            vi.useFakeTimers();
            queueResponses(
                {error: null, data: settingsData, statusCode: 200},
                {error: null, data: "csrf-token", statusCode: 200},
                {error: null, data: charData, statusCode: 200},
            );
            const {wrapper, emitter} = mountApp();

            emitter.emit("message", {text: "Hello", type: "info", timeout: 1000});
            expect(wrapper.vm.messageTxt).toBe("Hello");
            expect(wrapper.vm.messageType).toBe("alert-info");

            vi.advanceTimersByTime(1000);
            expect(wrapper.vm.messageTxt).toBe("");
        });
    });
});
