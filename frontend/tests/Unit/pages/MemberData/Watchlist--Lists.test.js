import {nextTick} from "vue";
import {beforeEach, describe, expect, it, vi} from "vitest";
import WatchlistLists from "../../../../src/pages/MemberData/Watchlist--Lists.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const playerData = [
    {id: 42, name: "Player One", ticker: "PLR", autoAllowlist: false, alliance: null},
];

function mountLists(props) {
    return mountWithGlobals(WatchlistLists, {
        props: {
            id: null,
            tab: "allow",
            manageIds: [],
            ...props,
        },
    });
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

describe("Watchlist--Lists.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    /**
     * Pins the loadList baseline: the removeFromAllowlist tests assert the
     * full call sequence, which includes these mount-time calls.
     */
    describe("mounted()", () => {
        it("loads the exemption list, alliance list and corporation list in the allow tab", () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({id: 7});

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistExemptionList",
                    args: [7, expect.any(Function)]},
                {className: "WatchlistApi", method: "watchlistAllowlistAllianceList",
                    args: [7, expect.any(Function)]},
                {className: "WatchlistApi", method: "watchlistAllowlistCorporationList",
                    args: [7, expect.any(Function)]},
            ]);
            expect(wrapper.vm.listContent.Player).toEqual(playerData);
        });

        it("makes no API call without a watchlist id", () => {
            const {wrapper} = mountLists({});

            expect(calls.length).toBe(0);
            expect(wrapper.vm.listContent.Player).toEqual([]);
        });
    });

    /**
     * Characterisation tests for removeFromAllowlist() in
     * src/pages/MemberData/Watchlist--Lists.vue.
     *
     * They pin down the current behaviour of the dynamic API dispatch
     * (`api[method].apply(…)`): which method of which API class is called with
     * which arguments for each type, and that the remove callback ignores its
     * arguments and always reloads the player list (onlyPlayers, because the
     * Remove button only exists in the "allow" tab).
     */
    describe("removeFromAllowlist()", () => {
        it("removes the selected player via the remove button and reloads only the player list", async () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({id: 7, manageIds: [7]});

            expect(calls.length).toBe(3);
            respondApi(null, [], 200);
            await nextTick();
            await wrapper.find("button").trigger("click");
            await nextTick();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistExemptionList",
                "watchlistAllowlistAllianceList",
                "watchlistAllowlistCorporationList",
                "watchlistExemptionRemove",
                "watchlistExemptionList",
            ]);
            expect(calls[3].args).toEqual([7, 42, expect.any(Function)]);
            expect(wrapper.vm.listContent.Player).toEqual([]);
        });

        it("reloads the player list even if the removal failed", async () => {
            respondApi(null, playerData, 200);
            const {wrapper, emitter} = mountLists({id: 7, manageIds: [7]});
            const messages = collectMessages(emitter);

            respondApi("Error", null, 500);
            wrapper.vm.removeFromAllowlist("Players", 42);
            await nextTick();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistExemptionList",
                "watchlistAllowlistAllianceList",
                "watchlistAllowlistCorporationList",
                "watchlistExemptionRemove",
                "watchlistExemptionList",
            ]);
            expect(wrapper.vm.listContent.Player).toEqual([]);
            expect(messages).toEqual([{text: "Failed to load list.", type: "danger", timeout: null}]);
        });

        it("removes an alliance via watchlistAllowlistAllianceRemove", async () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({id: 7});

            wrapper.vm.removeFromAllowlist("Alliances", 100);
            await nextTick();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistExemptionList",
                "watchlistAllowlistAllianceList",
                "watchlistAllowlistCorporationList",
                "watchlistAllowlistAllianceRemove",
                "watchlistExemptionList",
            ]);
            expect(calls[3].args).toEqual([7, 100, expect.any(Function)]);
        });

        it("removes a corporation via watchlistAllowlistCorporationRemove", async () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({id: 7});

            wrapper.vm.removeFromAllowlist("Corporations", 100);
            await nextTick();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistExemptionList",
                "watchlistAllowlistAllianceList",
                "watchlistAllowlistCorporationList",
                "watchlistAllowlistCorporationRemove",
                "watchlistExemptionList",
            ]);
            expect(calls[3].args).toEqual([7, 100, expect.any(Function)]);
        });

        it("makes no API call for an unknown type", () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({id: 7});

            wrapper.vm.removeFromAllowlist("Alli", 100);

            expect(calls.length).toBe(3);
        });

        it("makes no API call without a watchlist id", () => {
            const {wrapper} = mountLists({});

            wrapper.vm.removeFromAllowlist("Players", 42);

            expect(calls.length).toBe(0);
        });
    });
});
