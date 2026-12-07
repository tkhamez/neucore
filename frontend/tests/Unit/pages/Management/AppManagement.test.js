import {beforeEach, describe, expect, it, vi} from "vitest";
import AppManagement from "../../../../src/pages/Management/AppManagement.vue";
import {flushPromises, mountWithGlobals} from "../../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const managedApp = {id: 20, name: "Test App"};

const appData = {
    id: 20,
    name: "Test App",
    roles: ["app", "user"],
    groups: [],
    corporations: [],
    accessGroups: [],
};

function mountAppManagement(options = {}) {
    return mountWithGlobals(AppManagement, {
        props: {route: ["AppManagement"]},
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
 * src/pages/Management/AppManagement.vue — getApp() via the route watcher
 * (the player() watcher calls the same setRoute() after App.vue reloaded
 * the store player, which cannot be triggered in a unit test because the
 * test store is readonly) and generateSecret().
 */
describe("AppManagement.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    async function mountWithAppLoaded(options = {}) {
        respondApi(null, appData, 200);
        const {wrapper, emitter} = mountAppManagement({
            store: {player: {id: 0, managerApps: [managedApp]}},
            ...options,
        });
        await wrapper.setProps({route: ["AppManagement", "20"]});
        await flushPromises();
        return {wrapper, emitter};
    }

    describe("setRoute() (via the route watcher)", () => {
        it("makes no API call without an app id in the route", () => {
            respondApi(null, appData, 200);
            const {wrapper} = mountAppManagement({
                store: {player: {id: 0, managerApps: [managedApp]}},
            });

            expect(calls.length).toBe(0);
            expect(wrapper.vm.app).toBeNull();
        });

        it("loads the app from the route when the player manages it", async () => {
            const {wrapper} = await mountWithAppLoaded();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AppApi", "userAppShow"],
            ]);
            expect(calls[0].args).toEqual([{id: 20}]);
            expect(wrapper.vm.app).toEqual(appData);
        });

        it("does not load an app the player does not manage", async () => {
            respondApi(null, appData, 200);
            const {wrapper} = mountAppManagement({
                store: {player: {id: 0, managerApps: [managedApp]}},
            });

            await wrapper.setProps({route: ["AppManagement", "99"]});
            await flushPromises();

            expect(calls.length).toBe(0);
            expect(wrapper.vm.app).toBeNull();
        });

        it("resets the app without an API call when the route no longer contains an app", async () => {
            const {wrapper} = await mountWithAppLoaded();
            expect(wrapper.vm.app).toEqual(appData);

            await wrapper.setProps({route: ["AppManagement"]});
            await flushPromises();

            expect(calls.length).toBe(1); // no further calls
            expect(wrapper.vm.app).toBeNull();
        });

        it("keeps the app null and stays silent when the request fails", async () => {
            const {wrapper, emitter} = mountAppManagement({
                store: {player: {id: 0, managerApps: [managedApp]}},
            });
            const messages = collectMessages(emitter);
            respondApi("Error", null, 403);

            await wrapper.setProps({route: ["AppManagement", "20"]});
            await flushPromises();

            expect(calls.length).toBe(1);
            expect(wrapper.vm.app).toBeNull();
            expect(messages).toEqual([]);
        });
    });

    describe("generateSecret()", () => {
        it("generates a new secret", async () => {
            const {wrapper} = await mountWithAppLoaded();
            respondApi(null, "new-secret", 200);

            await wrapper.vm.generateSecret();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AppApi", "userAppShow"],
                ["AppApi", "userAppChangeSecret"],
            ]);
            expect(calls[1].args).toEqual([{id: 20}]);
            expect(wrapper.vm.secret).toBe("new-secret");
        });

        it("keeps the secret null and stays silent when the request fails", async () => {
            const {wrapper, emitter} = await mountWithAppLoaded();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 403);

            wrapper.vm.generateSecret();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["AppApi", "userAppShow"],
                ["AppApi", "userAppChangeSecret"],
            ]);
            expect(wrapper.vm.secret).toBeNull();
            expect(messages).toEqual([]);
        });
    });
});
