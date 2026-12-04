import {beforeEach, describe, expect, it, vi} from "vitest";
import Character from "../../../src/classes/Character.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

function createVm() {
    const events = [];
    return {
        emitter: {emit: (name, payload) => events.push({name, payload})},
        globalStore: {state: {player: {id: 0}}},
        events,
    };
}

function collectMessages(vm) {
    return vm.events.filter(event => event.name === "message").map(event => event.payload);
}

/**
 * Characterisation tests for updateCharacter() and deleteCharacter() in
 * src/classes/Character.js.
 *
 * They pin down the behaviour of the direct neucore-js-client usage: which
 * API method is called with which arguments, and how the response is handled
 * (the 204 special case, success/error messages with their types and
 * timeouts, and the callback handling).
 */
describe("Character.js", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("updateCharacter()", () => {
        it("updates the character and reports success", async () => {
            const vm = createVm();
            respondApi(null, null, 200);
            const callback = vi.fn();

            await new Character(vm).updateCharacter(900, callback);

            expect(calls).toEqual([
                {className: "CharacterApi", method: "update", args: [900, expect.any(Function)]},
            ]);
            expect(collectMessages(vm)).toEqual([
                {text: "Character updated.", type: "success", timeout: 1500},
            ]);
            expect(callback).toHaveBeenCalledOnce();
        });

        it("uses the provided success message", async () => {
            const vm = createVm();
            respondApi(null, null, 200);

            await new Character(vm).updateCharacter(900, undefined, "Character 2/2 updated.");

            expect(collectMessages(vm)).toEqual([
                {text: "Character 2/2 updated.", type: "success", timeout: 1500},
            ]);
        });

        it("reports the removal when the response is 204 and still calls the callback", async () => {
            const vm = createVm();
            respondApi(null, null, 204);
            const callback = vi.fn();

            await new Character(vm).updateCharacter(900, callback);

            expect(collectMessages(vm)).toEqual([{
                text: "The character was removed because it was deleted or" +
                    " no longer belongs to the same EVE account.",
                type: "info",
                timeout: null,
            }]);
            expect(callback).toHaveBeenCalledOnce();
        });

        it("reports the error message and skips the callback", async () => {
            const vm = createVm();
            respondApi({message: "Something went wrong"}, null, 500);
            const callback = vi.fn();

            await new Character(vm).updateCharacter(900, callback);

            expect(collectMessages(vm)).toEqual([
                {text: "Something went wrong", type: "danger", timeout: null},
            ]);
            expect(callback).not.toHaveBeenCalled();
        });

        it("stays silent on an error without a message", async () => {
            const vm = createVm();
            respondApi("Error", null, 500);
            const callback = vi.fn();

            await new Character(vm).updateCharacter(900, callback);

            expect(collectMessages(vm)).toEqual([]);
            expect(callback).not.toHaveBeenCalled();
        });
    });

    describe("deleteCharacter()", () => {
        it("deletes the character, reports success and calls the callback", async () => {
            const vm = createVm();
            respondApi(null, null, 200);
            const callback = vi.fn();

            await new Character(vm).deleteCharacter(900);

            expect(calls).toEqual([
                {className: "PlayerApi", method: "deleteCharacter",
                    args: [900, {adminReason: ""}, expect.any(Function)]},
            ]);
            expect(collectMessages(vm)).toEqual([
                {text: "Deleted character.", type: "success", timeout: 1500},
            ]);
        });

        it("passes the admin reason to the API and calls the callback", async () => {
            const vm = createVm();
            respondApi(null, null, 200);
            const callback = vi.fn();

            await new Character(vm).deleteCharacter(900, "Test reason", callback);

            expect(calls).toEqual([
                {className: "PlayerApi", method: "deleteCharacter",
                    args: [900, {adminReason: "Test reason"}, expect.any(Function)]},
            ]);
            expect(callback).toHaveBeenCalledOnce();
        });

        it("reports the denial and skips the callback", async () => {
            const vm = createVm();
            respondApi("Error", null, 403);
            const callback = vi.fn();

            await new Character(vm).deleteCharacter(900, undefined, callback);

            expect(collectMessages(vm)).toEqual([
                {text: "Deletion denied.", type: "danger", timeout: null},
            ]);
            expect(callback).not.toHaveBeenCalled();
        });
    });
});
