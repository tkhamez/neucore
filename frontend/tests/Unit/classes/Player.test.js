import {beforeEach, describe, expect, it, vi} from "vitest";
import Player from "../../../src/classes/Player.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

function createVm(playerOverrides = {}) {
    const events = [];
    return {
        emitter: {emit: (name, payload) => events.push({name, payload})},
        globalStore: {state: {player: {id: 0, ...playerOverrides}}},
        events,
    };
}

function collectMessages(vm) {
    return vm.events.filter(event => event.name === "message").map(event => event.payload);
}

function collectPlayerChanges(vm) {
    return vm.events.filter(event => event.name === "playerChange");
}

/**
 * Characterisation tests for updateServices() in src/classes/Player.js.
 *
 * They pin down the behaviour of the direct neucore-js-client usage: which
 * API method is called with which argument, and how the response is handled
 * (success message with the updated count and its timeout, error message,
 * the callback and the playerChange event for the own player).
 *
 * updatePlayer() is not tested here: it contains no direct neucore-js-client
 * usage and delegates to Character.updateCharacter() (tested separately).
 */
describe("Player.js", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("updateServices()", () => {
        it("updates the service accounts and reports the number", async () => {
            const vm = createVm();
            respondApi(null, 3, 200);
            const callback = vi.fn();

            await new Player(vm).updateServices({id: 7}, callback);

            expect(calls).toEqual([
                {className: "ServiceApi", method: "serviceUpdateAllAccounts",
                    args: [7, expect.any(Function)]},
            ]);
            expect(collectMessages(vm)).toEqual([
                {text: "Updated 3 service account(s).", type: "success", timeout: 3000},
            ]);
            expect(callback).toHaveBeenCalledOnce();
            expect(collectPlayerChanges(vm)).toEqual([]);
        });

        it("emits playerChange when the own player is updated", async () => {
            const vm = createVm({id: 7});
            respondApi(null, 0, 200);
            const callback = vi.fn();

            await new Player(vm).updateServices({id: 7}, callback);

            expect(callback).toHaveBeenCalledOnce();
            expect(collectPlayerChanges(vm)).toHaveLength(1);
        });

        it("reports the failure and skips the callback", async () => {
            const vm = createVm({id: 7});
            respondApi("Error", null, 500);
            const callback = vi.fn();

            await new Player(vm).updateServices({id: 7}, callback);

            expect(collectMessages(vm)).toEqual([
                {text: "Failed to update the service accounts.", type: "danger", timeout: null},
            ]);
            expect(callback).not.toHaveBeenCalled();
            expect(collectPlayerChanges(vm)).toEqual([]);
        });
    });
});
