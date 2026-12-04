import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import CharacterSearch from "../../../src/components/CharacterSearch.vue";
import {mountWithGlobals} from "../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

const charData = [{id: 123, name: "Test Character", main: true}];

function mountSearch(options = {}) {
    return mountWithGlobals(CharacterSearch, options);
}

/**
 * Characterisation tests for the API call sites in
 * src/components/CharacterSearch.vue: the debounced (250 ms, module-level)
 * search calls CharacterApi.findCharacter (admin, with currentOnly/plugin
 * options) or CharacterApi.findPlayer (non-admin). The results are emitted
 * via the "result" event; short input emits an empty result without an API
 * call, and a failed search emits an empty result silently.
 */
describe("components/CharacterSearch.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    afterEach(() => {
        vi.clearAllTimers();
        vi.useRealTimers();
    });

    describe("findCharacter() (short input)", () => {
        it("emits an empty result without an API call", () => {
            const {wrapper} = mountSearch();

            wrapper.vm.findCharacter("ab");

            expect(calls.length).toBe(0);
            // emitted() returns an array of argument tuples
            expect(wrapper.emitted("result")).toEqual([[[]]]);
        });
    });

    describe("findCharacter() (admin search)", () => {
        it("finds the character after the debounce delay", async () => {
            vi.useFakeTimers();
            respondApi(null, charData, 200);
            const {wrapper} = mountSearch({props: {admin: true}});

            wrapper.vm.findCharacter("Test Char");
            expect(calls.length).toBe(0); // not before the delay

            vi.advanceTimersByTime(250);
            await Promise.resolve();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["CharacterApi", "findCharacter"],
            ]);
            expect(calls[0].args).toEqual([
                "Test Char",
                {currentOnly: "false", plugin: "false"},
                expect.any(Function),
            ]);
            expect(wrapper.emitted("result")).toEqual([[charData]]);
        });

        it("emits an empty result when the search fails", async () => {
            vi.useFakeTimers();
            respondApi("Error", null, 500);
            const {wrapper} = mountSearch({props: {admin: true}});

            wrapper.vm.findCharacter("Test Char");
            vi.advanceTimersByTime(250);
            await Promise.resolve();

            expect(calls.length).toBe(1);
            expect(wrapper.emitted("result")).toEqual([[[]]]);
        });

        it("re-searches with the updated options when the plugin flag changes", async () => {
            vi.useFakeTimers();
            respondApi(null, charData, 200);
            const {wrapper} = mountSearch({props: {admin: true, currentOnly: true, optionPlugin: true}});

            wrapper.vm.findCharacter("Test Char");
            vi.advanceTimersByTime(250);
            await Promise.resolve();

            wrapper.vm.plugin = true;
            // the watcher is pre-flush: it only registers the debounced call
            // after the scheduler has run
            await nextTick();
            vi.advanceTimersByTime(250);
            await Promise.resolve();

            expect(calls.length).toBe(2);
            expect(calls[1].args).toEqual([
                "Test Char",
                {currentOnly: "true", plugin: "true"},
                expect.any(Function),
            ]);
        });
    });

    describe("findCharacter() (non-admin search)", () => {
        it("finds the player after the debounce delay", async () => {
            vi.useFakeTimers();
            respondApi(null, [{id: 7, name: "Test Player"}], 200);
            const {wrapper} = mountSearch({props: {admin: false}});

            wrapper.vm.findCharacter("Test Pla");
            vi.advanceTimersByTime(250);
            await Promise.resolve();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["CharacterApi", "findPlayer"],
            ]);
            expect(calls[0].args).toEqual(["Test Pla", expect.any(Function)]);
            expect(wrapper.emitted("result")).toEqual([[[{id: 7, name: "Test Player"}]]]);
        });
    });
});
