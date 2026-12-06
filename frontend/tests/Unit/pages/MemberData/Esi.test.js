// noinspection DuplicatedCode

import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import Esi from "../../../../src/pages/MemberData/Esi.vue";
import {flushMicrotasks, flushPromises, mountWithGlobals} from "../../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const loginsData = [
    {name: "core.default", description: ""},
    {name: "core.tracking", description: ""},
];

const charSearchData = [
    {characterId: 123, characterName: "Test Character"},
];

function mountEsi(options = {}) {
    return mountWithGlobals(Esi, {
        global: {stubs: {Multiselect: true}},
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
 * src/pages/MemberData/Esi.vue: getEveLogin() (on mount), charSearchDelayed()
 * (debounced CharacterApi.findCharacter) and request() (ESIApi.requestGetRaw
 * for GET, ESIApi.requestPostRaw for POST). The response of request() is read from
 * the raw response text (JSON parsed manually, the raw text is kept when it
 * is not JSON). The path files are loaded via window.fetch (stubbed here,
 * empty result), the <multiselect> components are stubbed.
 */
describe("MemberData/Esi.vue", () => {
    beforeEach(() => {
        resetApiMock();
        // getPaths() fetches the ESI path files, the tests do not need them
        vi.spyOn(window, "fetch").mockImplementation(
            () => Promise.resolve({json: () => Promise.resolve([])})
        );
    });

    afterEach(() => {
        vi.clearAllTimers();
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    describe("getEveLogin() (on mount)", () => {
        it("loads the EVE logins and selects the default login", async () => {
            respondApi(null, loginsData, 200);
            const {wrapper} = mountEsi();
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
            ]);
            expect(wrapper.vm.eveLogins).toEqual(loginsData);
            expect(wrapper.vm.selectedLoginName).toBe("core.default");
        });

        it("keeps the logins empty and stays silent when the request fails", () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountEsi();
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(1);
            expect(wrapper.vm.eveLogins).toEqual([]);
            expect(wrapper.vm.selectedLoginName).toBe("");
            expect(messages).toEqual([]);
        });
    });

    describe("charSearch()", () => {
        it("finds the character after the debounce delay", async () => {
            vi.useFakeTimers();
            respondApi(null, charSearchData, 200);
            const {wrapper} = mountEsi();

            wrapper.vm.charSearch("Test Character");
            expect(calls.length).toBe(1); // not before the delay

            vi.advanceTimersByTime(250);
            await flushMicrotasks();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["CharacterApi", "findCharacter"],
            ]);
            expect(calls[1].args).toEqual([{name: "Test Character", currentOnly: "true"}]);
            expect(wrapper.vm.charSearchResult).toEqual(charSearchData);
            expect(wrapper.vm.charSearchIsLoading).toBe(false);
        });

        it("ignores searches with less than three characters", async () => {
            vi.useFakeTimers();
            const {wrapper} = mountEsi();

            wrapper.vm.charSearch("ab");
            vi.advanceTimersByTime(250);
            await flushMicrotasks();

            expect(calls.length).toBe(1); // only the eveLogins call from mount
        });

        it("keeps the result empty when the search fails", async () => {
            vi.useFakeTimers();
            respondApi(null, loginsData, 200); // mount
            const {wrapper, emitter} = mountEsi();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 404);

            wrapper.vm.charSearch("Test Character");
            vi.advanceTimersByTime(250);
            await flushMicrotasks();

            expect(calls.length).toBe(2);
            expect(wrapper.vm.charSearchResult).toEqual([]);
            expect(wrapper.vm.charSearchIsLoading).toBe(false);
            expect(messages).toEqual([]);
        });
    });

    describe("request()", () => {
        it("sends a GET request with the character, login and route", async () => {
            respondApi(null, loginsData, 200); // mount
            const {wrapper} = mountEsi();

            wrapper.vm.selectedCharacter = {characterId: 123, characterName: "Test Character"};
            wrapper.vm.selectedLoginName = "core.default";
            wrapper.vm.esiRoute = "/characters/123";
            wrapper.vm.httpMethod = "GET";
            respondApi(null, {body: {result: 1}, headers: [["X-Pages", "3"]]}, 200);

            await wrapper.vm.request();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["SettingsApi", "userSettingsEveLoginList"],
                ["ESIApi", "requestGetRaw"],
            ]);
            expect(calls[1].args).toEqual([
                {character: 123, login: "core.default", route: "/characters/123", debug: "false"},
            ]);
            expect(wrapper.vm.status).toBe(200);
            expect(wrapper.vm.body).toEqual({result: 1});
            expect(wrapper.vm.headers).toEqual([["X-Pages", "3"]]);
        });

        it("sends a POST request with the body, character, login and route", () => {
            respondApi(null, loginsData, 200); // mount
            const {wrapper} = mountEsi();

            wrapper.vm.selectedCharacter = {characterId: 123, characterName: "Test Character"};
            wrapper.vm.selectedLoginName = "core.default";
            wrapper.vm.esiRoute = "/characters/123/post";
            wrapper.vm.httpMethod = "POST";
            wrapper.vm.requestBody = "the body";
            respondApi(null, {body: {}}, 200);

            wrapper.vm.request();

            expect(calls[1].method).toBe("requestPostRaw");
            expect(calls[1].args).toEqual([
                {
                    body: "the body",
                    character: 123,
                    login: "core.default",
                    route: "/characters/123/post",
                    debug: "false",
                },
            ]);
        });

        it("keeps the raw text when the response is not JSON", async () => {
            respondApi(null, loginsData, 200); // mount
            const {wrapper} = mountEsi();

            wrapper.vm.selectedCharacter = {characterId: 123, characterName: "Test Character"};
            wrapper.vm.selectedLoginName = "core.default";
            wrapper.vm.esiRoute = "/characters/123";
            wrapper.vm.httpMethod = "GET";
            respondApi(null, "not json", 200);

            await wrapper.vm.request();

            expect(wrapper.vm.status).toBe(200);
            expect(wrapper.vm.body).toBe("not json");
            expect(wrapper.vm.headers).toEqual([]);
        });

        it("does nothing without a character or a route", () => {
            respondApi(null, loginsData, 200); // mount
            const {wrapper} = mountEsi();

            wrapper.vm.request();

            expect(calls.length).toBe(1); // only the eveLogins call from mount
        });
    });
});
