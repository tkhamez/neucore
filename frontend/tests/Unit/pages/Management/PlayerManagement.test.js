import {nextTick} from "vue";
import {beforeEach, describe, expect, it, vi} from "vitest";
import PlayerManagement from "../../../../src/pages/Management/PlayerManagement.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

function mountPlayerManagement(options = {}) {
    const adminCalls = [];
    const adminStub = {
        template: "<div class='admin-stub'></div>",
        methods: {
            getSelectContent() { adminCalls.push("getSelectContent"); },
            getTableContent() { adminCalls.push("getTableContent"); },
        },
    };
    const result = mountWithGlobals(PlayerManagement, {
        props: {route: ["PlayerManagement"]},
        global: {stubs: {Admin: adminStub, CharacterSearch: true}},
        ...options,
    });
    return {...result, adminCalls};
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

function collectPlayerChanges(emitter) {
    const events = [];
    emitter.on("playerChange", () => events.push("playerChange"));
    return events;
}

/**
 * Sets up the current player so that setAccountStatus() can be tested and
 * lets the <admin> stub render, so that $refs.admin exists.
 */
async function setupPlayer(wrapper) {
    wrapper.vm.playerId = 7;
    wrapper.vm.playerData = {id: 7, name: "Test", status: "managed"};
    await nextTick(); // render the <admin> stub so that $refs.admin exists
}

/**
 * Characterisation tests for the API call sites in
 * src/pages/Management/PlayerManagement.vue: getPLayers() (on mount) and
 * setAccountStatus() (success path: reload of the player list + refresh of
 * the embedded admin component; failure path: silent). The <admin> component
 * (EntityRelationEdit) is stubbed and records its getSelectContent()/
 * getTableContent() calls.
 */
describe("PlayerManagement.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("getPLayers() (on mount)", () => {
        it("loads the managed players on mount", async () => {
            respondApi(null, [{id: 7, name: "Managed Player"}], 200);
            const {wrapper} = mountPlayerManagement();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["PlayerApi", "withStatus"],
            ]);
            expect(calls[0].args).toEqual(["managed", expect.any(Function)]);
            expect(wrapper.vm.players).toEqual([{id: 7, name: "Managed Player"}]);
        });

        it("keeps players empty and stays silent when the request fails", () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountPlayerManagement();
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(1);
            expect(wrapper.vm.players).toEqual([]);
            expect(messages).toEqual([]);
        });
    });

    describe("setAccountStatus()", () => {
        it("sets the status and refreshes the lists", async () => {
            const {wrapper, adminCalls} = mountPlayerManagement();
            await setupPlayer(wrapper);
            respondApi(null, [], 200);

            await wrapper.vm.setAccountStatus();

            expect(calls.map(call => call.method)).toEqual([
                "withStatus",
                "setStatus",
                "withStatus",
            ]);
            expect(calls[1].args).toEqual([7, "managed", expect.any(Function)]);
            expect(adminCalls).toEqual(["getSelectContent", "getTableContent"]);
        });

        it("emits playerChange when the own player was changed", async () => {
            const {wrapper, emitter} = mountPlayerManagement({
                store: {player: {id: 7, managerGroups: [], managerApps: [], characters: [], roles: []}},
            });
            const playerChanges = collectPlayerChanges(emitter);
            await setupPlayer(wrapper);
            respondApi(null, [], 200);

            await wrapper.vm.setAccountStatus();

            expect(playerChanges).toEqual(["playerChange"]);
        });

        it("stays silent and skips the refresh when the request fails", async () => {
            const {wrapper, emitter, adminCalls} = mountPlayerManagement();
            const messages = collectMessages(emitter);
            await setupPlayer(wrapper);
            respondApi("Error", null, 500);

            await wrapper.vm.setAccountStatus();

            expect(calls.map(call => call.method)).toEqual([
                "withStatus",
                "setStatus",
            ]);
            expect(adminCalls).toEqual([]);
            expect(messages).toEqual([]);
        });
    });
});
