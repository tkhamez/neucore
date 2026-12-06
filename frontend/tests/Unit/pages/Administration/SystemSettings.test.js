import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import SystemSettings from "../../../../src/pages/Administration/SystemSettings.vue";
import {flushMicrotasks, mountWithGlobals} from "../../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

function mountSystemSettings(options = {}) {
    return mountWithGlobals(SystemSettings, {
        props: {route: ["SystemSettings"]},
        global: {stubs: {Customization: true, Features: true, Mails: true}},
        ...options,
    });
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

/**
 * Characterisation tests for the API call site in
 * src/pages/Administration/SystemSettings.vue: changeSetting() (direct and
 * debounced via changeSettingDelayed()). The sub-tab components are stubbed,
 * so only the settings change calls of this component are recorded.
 */
describe("SystemSettings.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    afterEach(() => {
        vi.clearAllTimers();
        vi.useRealTimers();
    });

    describe("changeSetting()", () => {
        it("sends the setting change via systemChange", async () => {
            respondApi(null, null, 200);
            const {wrapper, emitter} = mountSystemSettings();
            const messages = collectMessages(emitter);

            await wrapper.vm.changeSetting("esi_host", "https://esi.evetech.net");
            await flushMicrotasks();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "systemChange"],
            ]);
            expect(calls[0].args).toEqual([{name: "esi_host", value: "https://esi.evetech.net"}]);
            expect(messages).toEqual([]);
        });

        it("reports an unauthorized change as an error", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountSystemSettings();
            const messages = collectMessages(emitter);

            await wrapper.vm.changeSetting("esi_host", "https://esi.evetech.net");
            await flushMicrotasks();

            expect(messages).toEqual([{text: "Unauthorized.", type: "danger", timeout: null}]);
        });

        it("stays silent on any other error", async () => {
            respondApi("Error", null, 500);
            const {wrapper, emitter} = mountSystemSettings();
            const messages = collectMessages(emitter);

            await wrapper.vm.changeSetting("esi_host", "https://esi.evetech.net");
            await flushMicrotasks();

            expect(messages).toEqual([]);
        });
    });

    describe("changeSettingDelayed()", () => {
        it("sends the change after the debounce delay", async () => {
            vi.useFakeTimers();
            respondApi(null, null, 200);
            const {wrapper} = mountSystemSettings();

            wrapper.vm.changeSettingDelayed("esi_host", "https://esi.evetech.net");
            expect(calls.length).toBe(0); // not before the delay

            vi.advanceTimersByTime(250);
            await flushMicrotasks();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "systemChange"],
            ]);
            expect(calls[0].args).toEqual([{name: "esi_host", value: "https://esi.evetech.net"}]);
        });

        it("uses the value of the last call when the input changed repeatedly", async () => {
            vi.useFakeTimers();
            respondApi(null, null, 200);
            const {wrapper} = mountSystemSettings();

            wrapper.vm.changeSettingDelayed("esi_host", "first");
            vi.advanceTimersByTime(100);
            wrapper.vm.changeSettingDelayed("esi_host", "second");
            vi.advanceTimersByTime(250);
            await flushMicrotasks();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "systemChange"],
            ]);
            expect(calls[0].args).toEqual([{name: "esi_host", value: "second"}]);
        });
    });
});
