import {beforeEach, describe, expect, it, vi} from "vitest";
import Characters from "../../../../src/pages/MemberData/Characters.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const listResult = [
    {player_id: 7, characters: [{name: "Main Char"}, {name: "Alt One"}]},
    {player_id: null, characters: [{name: "Orphan Char"}]},
];

function mountCharacters(options = {}) {
    return mountWithGlobals(Characters, {
        global: {stubs: {CharacterSearch: true, CharacterResult: true}},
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
 * src/pages/MemberData/Characters.vue: find() via
 * PlayerApi.playerGroupCharactersByAccount (the pasted character names are
 * sent as-is, the result is grouped by account). The CharacterSearch and
 * CharacterResult components are stubbed.
 */
describe("MemberData/Characters.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("find()", () => {
        it("groups the characters by account", async () => {
            respondApi(null, listResult, 200);
            const {wrapper} = mountCharacters();

            wrapper.vm.input = "Main Char\nAlt One";
            await wrapper.vm.find();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["PlayerApi", "playerGroupCharactersByAccount"],
            ]);
            expect(calls[0].args).toEqual(["Main Char\nAlt One", expect.any(Function)]);
            expect(wrapper.vm.listResult).toEqual(listResult);
        });

        it("keeps the result empty and stays silent when the request fails", () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountCharacters();
            const messages = collectMessages(emitter);

            wrapper.vm.input = "Main Char";
            wrapper.vm.find();

            expect(calls.length).toBe(1);
            expect(wrapper.vm.listResult).toEqual([]);
            expect(messages).toEqual([]);
        });
    });
});
