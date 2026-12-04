import {beforeEach, describe, expect, it, vi} from "vitest";
import NavBar from "../../../src/components/NavBar.vue";
import {mountWithGlobals} from "../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

const settings = {
    esiHost: "",
    esiCompatibilityDate: "",
    repository: "",
    customization_document_title: "",
    customization_website: "",
    customization_nav_title: "",
    navigationShowGroups: "1",
    navigationServices: [],
    navigationGeneralPlugins: [],
};

const authChar = {id: 42, name: "Auth Character"};

function mountNavBar(options = {}) {
    return mountWithGlobals(NavBar, {
        store: {settings},
        props: {
            authChar,
            route: ["Home"],
            logout: vi.fn(),
        },
        ...options,
    });
}

/**
 * Characterisation tests for the API call site in
 * src/components/NavBar.vue: generatePassword() (AuthApi
 * userAuthPasswordGenerate — success stores the password and marks the
 * player as having one via store.setPlayer(), error reports
 * 'Error, please try again.'). The button-disabled flag is reset in both
 * branches. The navbar needs the navigation settings that are iterated on
 * mount, so the test store is overridden with those keys.
 */
describe("components/NavBar.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("generatePassword()", () => {
        it("stores the generated password and marks the player as having one", async () => {
            const {wrapper, store} = mountNavBar();
            respondApi(null, "generated-secret", 200);

            await wrapper.vm.generatePassword();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AuthApi", "userAuthPasswordGenerate"],
            ]);
            expect(calls[0].args).toEqual([expect.any(Function)]);
            expect(wrapper.vm.newPassword).toBe("generated-secret");
            expect(wrapper.vm.passwordError).toBe("");
            expect(wrapper.vm.generatePasswordButtonDisabled).toBe(false);
            expect(store.state.player.hasPassword).toBe(true);
            expect(store.state.player.id).toBe(0);
        });

        it("reports an error and keeps the player unchanged", async () => {
            const {wrapper, store} = mountNavBar();
            respondApi("Error", null, 500);

            await wrapper.vm.generatePassword();

            expect(calls.length).toBe(1);
            expect(wrapper.vm.newPassword).toBe("");
            expect(wrapper.vm.passwordError).toBe("Error, please try again.");
            expect(wrapper.vm.generatePasswordButtonDisabled).toBe(false);
            expect(store.state.player.hasPassword).toBe(false);
        });
    });
});
