import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import PlayerModal from "../../../src/components/PlayerModal.vue";
import {mountWithGlobals} from "../../helpers.js";
import {calls, queueResponses, resetApiMock} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

const playerData = {
    id: 7,
    name: "Player Seven",
    characters: [{id: 123, name: "Main Char", created: new Date("2020-01-01T00:00:00Z")}],
    removedCharacters: [
        {id: 1, name: "Old Char", removedDate: new Date("2021-01-01T00:00:00Z"), reason: "removed",
            playerName: "Old Player", playerId: 3},
    ],
    incomingCharacters: [
        {id: 2, name: "New Char", removedDate: new Date("2022-01-01T00:00:00Z"), reason: "moved",
            player: {id: 9, name: "Other Player"}},
    ],
};

// the "moved" entry is mutated in place (relabelled "incoming"), the original
// player object is kept on the entry
const expectedMovements = [
    {id: 1, name: "Old Char", removedDate: new Date("2021-01-01T00:00:00Z"), reason: "removed",
        playerName: "Old Player", playerId: 3},
    {id: 2, name: "New Char", removedDate: new Date("2022-01-01T00:00:00Z"), reason: "incoming",
        playerName: "Other Player", playerId: 9, player: {id: 9, name: "Other Player"}},
];

const containers = [];

function mountPlayerModal(options = {}) {
    const container = document.createElement("div");
    document.body.appendChild(container);
    containers.push(container);
    return mountWithGlobals(PlayerModal, {
        attachTo: container,
        global: {stubs: {CharacterNameChanges: true}},
        ...options,
    });
}

/**
 * Characterisation tests for the API call sites in
 * src/components/PlayerModal.vue: fetchCharacters() requests
 * PlayerApi.userPlayerCharacters (403 → unauthorised flag, success →
 * selectedPlayer + the character movements built from
 * removedCharacters/incomingCharacters — "moved" entries are relabelled) and
 * PlayerApi.groupsDisabledById (success → playerDeactivated, error keeps the
 * previous value). Both calls are independent. The component is attached to
 * the document because mounted() binds a listener on the modal element.
 */
describe("components/PlayerModal.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    afterEach(() => {
        for (const container of containers) {
            container.remove();
        }
        containers.length = 0;
    });

    describe("fetchCharacters()", () => {
        it("loads the player, the character movements and the deactivated data", async () => {
            queueResponses(
                {error: null, data: playerData, statusCode: 200},
                {error: null, data: {withoutDelay: true}, statusCode: 200},
            );
            const {wrapper} = mountPlayerModal();

            await wrapper.vm.fetchCharacters(7);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["PlayerApi", "userPlayerCharacters"],
                ["PlayerApi", "groupsDisabledById"],
            ]);
            expect(calls[0].args).toEqual([7, expect.any(Function)]);
            expect(calls[1].args).toEqual([7, expect.any(Function)]);
            expect(wrapper.vm.unauthorized).toBeNull();
            expect(wrapper.vm.selectedPlayer).toEqual(playerData);
            expect(wrapper.vm.characterMovements).toEqual(expectedMovements);
            expect(wrapper.vm.playerDeactivated).toEqual({withoutDelay: true});
        });

        it("marks the request as unauthorized on a 403 but still loads the deactivated data", async () => {
            // the previous selection is reset before the new request
            const {wrapper} = mountPlayerModal();
            wrapper.vm.selectedPlayer = {id: 99, name: "Previous Player"};

            queueResponses(
                {error: "Error", data: null, statusCode: 403},
                {error: null, data: {withoutDelay: false}, statusCode: 200},
            );
            await wrapper.vm.fetchCharacters(7);

            expect(calls.length).toBe(2);
            expect(wrapper.vm.unauthorized).toBe(true);
            expect(wrapper.vm.selectedPlayer).toBeNull();
            expect(wrapper.vm.characterMovements).toEqual([]);
            expect(wrapper.vm.playerDeactivated).toEqual({withoutDelay: false});
        });

        it("keeps the deactivated data unchanged when its request fails", async () => {
            const {wrapper} = mountPlayerModal();
            wrapper.vm.playerDeactivated = {withoutDelay: true};

            queueResponses(
                {error: null, data: playerData, statusCode: 200},
                {error: "Error", data: null, statusCode: 403},
            );
            await wrapper.vm.fetchCharacters(7);

            expect(wrapper.vm.unauthorized).toBeNull();
            expect(wrapper.vm.selectedPlayer).toEqual(playerData);
            expect(wrapper.vm.playerDeactivated).toEqual({withoutDelay: true});
        });
    });
});
