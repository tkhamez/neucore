// noinspection DuplicatedCode

import {beforeEach, describe, expect, it, vi} from "vitest";
import WatchlistLists from "../../../../src/pages/MemberData/Watchlist--Lists.vue";
import {flushPromises, mountWithGlobals} from "../../../helpers.js";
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

    describe("table accessible names", () => {
        it("uses the existing headings as table labels", () => {
            const {wrapper} = mountLists({});

            const headings = wrapper.findAll("h5").slice(1);
            const tables = wrapper.findAll("table").slice(1);
            expect(tables.map(table => table.attributes("aria-labelledby"))).toEqual(
                headings.map(heading => heading.attributes("id"))
            );
            expect(headings[1].text()).toContain("(manually added)");
            expect(headings[2].text()).toContain("(automatically added*)");
        });
    });

    /**
     * Pins the loadList baseline: the removeFromAllowlist tests assert the
     * full call sequence, which includes these mount-time calls.
     */
    describe("mounted()", () => {
        it("loads the exemption list, alliance list and corporation list in the allow tab", async () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({id: 7});
            await flushPromises();

            expect(calls).toEqual([
                {className: "WatchlistApi", method: "watchlistExemptionList",
                    args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistAllowlistAllianceList",
                    args: [{id: 7}]},
                {className: "WatchlistApi", method: "watchlistAllowlistCorporationList",
                    args: [{id: 7}]},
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
            await flushPromises();
            await wrapper.find("button").trigger("click");
            // the remove and the reload run through the promise chain
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistExemptionList",
                "watchlistAllowlistAllianceList",
                "watchlistAllowlistCorporationList",
                "watchlistExemptionRemove",
                "watchlistExemptionList",
            ]);
            expect(calls[3].args).toEqual([{id: 7, player: 42}]);
            expect(wrapper.vm.listContent.Player).toEqual([]);
        });

        it("reloads the player list even if the removal failed", async () => {
            respondApi(null, playerData, 200);
            const {wrapper, emitter} = mountLists({id: 7, manageIds: [7]});
            const messages = collectMessages(emitter);

            respondApi("Error", null, 500);
            await wrapper.vm.removeFromAllowlist("Players", 42);
            // the reload after the failed removal runs through the promise chain
            await flushPromises();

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

            await wrapper.vm.removeFromAllowlist("Alliances", 100);
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistExemptionList",
                "watchlistAllowlistAllianceList",
                "watchlistAllowlistCorporationList",
                "watchlistAllowlistAllianceRemove",
                "watchlistExemptionList",
            ]);
            expect(calls[3].args).toEqual([{id: 7, alliance: 100}]);
        });

        it("removes a corporation via watchlistAllowlistCorporationRemove", async () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({id: 7});

            await wrapper.vm.removeFromAllowlist("Corporations", 100);
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistExemptionList",
                "watchlistAllowlistAllianceList",
                "watchlistAllowlistCorporationList",
                "watchlistAllowlistCorporationRemove",
                "watchlistExemptionList",
            ]);
            expect(calls[3].args).toEqual([{id: 7, corporation: 100}]);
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

    /**
     * Characterisation tests for addToAllowlist() in
     * src/pages/MemberData/Watchlist--Lists.vue: the callback of the add call
     * ignores its arguments and always finishes with a full reload via
     * loadList() (no onlyPlayers). The "Add to allowlist" button only exists
     * in the warnings/kick tabs, so the tests use the warnings tab.
     */
    describe("addToAllowlist()", () => {
        it("adds the player and reloads the warning list", async () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({id: 7, tab: "warnings", manageIds: [7]});
            await flushPromises();

            respondApi(null, [], 200);
            await wrapper.find("button").trigger("click");
            // the add and the full reload run through the promise chain
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistPlayers",
                "watchlistAllianceList",
                "watchlistCorporationList",
                "watchlistExemptionAdd",
                "watchlistPlayers",
                "watchlistAllianceList",
                "watchlistCorporationList",
            ]);
            expect(calls[3].args).toEqual([{id: 7, player: 42}]);
            expect(wrapper.vm.listContent.Player).toEqual([]);
        });

        it("reloads the list even if the request failed", async () => {
            respondApi(null, playerData, 200);
            const {wrapper, emitter} = mountLists({id: 7, tab: "warnings", manageIds: [7]});
            const messages = collectMessages(emitter);

            respondApi("Error", null, 500);
            await wrapper.vm.addToAllowlist(42);
            // the reload after the failed add runs through the promise chain
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistPlayers",
                "watchlistAllianceList",
                "watchlistCorporationList",
                "watchlistExemptionAdd",
                "watchlistPlayers",
                "watchlistAllianceList",
                "watchlistCorporationList",
            ]);
            expect(calls[3].args).toEqual([{id: 7, player: 42}]);
            expect(wrapper.vm.listContent.Player).toEqual([]);
            // the reload in the warnings tab fails on all three requests
            expect(messages).toEqual([
                {text: "Failed to load list.", type: "danger", timeout: null},
                {text: "Failed to load list.", type: "danger", timeout: null},
                {text: "Failed to load list.", type: "danger", timeout: null},
            ]);
        });

        it("makes no API call without a watchlist id", () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({tab: "warnings", manageIds: [7]});

            wrapper.vm.addToAllowlist(42);

            expect(calls.length).toBe(0);
        });
    });

    /**
     * Characterisation tests for the loadList() module function in
     * src/pages/MemberData/Watchlist--Lists.vue. The function is private, so
     * the tests drive it via mounted() (the initial tab) and via the id/tab
     * watchers (setProps). The "allow" tab baseline (success) is already
     * covered by the mounted() tests above.
     */
    describe("loadList() (via mount and the id/tab watchers)", () => {
        const entityData = [{id: 500, name: "Test Alliance", ticker: "TAL"}];

        it("loads the warning list, the alliance config and the corporation config", async () => {
            respondApi(null, entityData, 200);
            const {wrapper} = mountLists({id: 7, tab: "warnings"});
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistPlayers",
                "watchlistAllianceList",
                "watchlistCorporationList",
            ]);
            expect(calls[0].args).toEqual([{id: 7}]);
            expect(wrapper.vm.listContent.Player).toEqual(entityData);
            expect(wrapper.vm.alliances).toEqual(entityData);
            expect(wrapper.vm.corporations).toEqual(entityData);
        });

        it("loads the kicklist and its config", async () => {
            respondApi(null, entityData, 200);
            const {wrapper} = mountLists({id: 7, tab: "kick"});
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistPlayersKicklist",
                "watchlistKicklistAllianceList",
                "watchlistKicklistCorporationList",
            ]);
            expect(calls[0].args).toEqual([{id: 7}]);
            expect(wrapper.vm.listContent.Player).toEqual(entityData);
            expect(wrapper.vm.kicklistAlliances).toEqual(entityData);
            expect(wrapper.vm.kicklistCorporations).toEqual(entityData);
        });

        it("reloads the warning list when the id changes and reports the failed load", async () => {
            respondApi(null, playerData, 200);
            const {wrapper, emitter} = mountLists({id: 7, tab: "warnings"});
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);
            await flushPromises(); // let the initial loadList finish before the id change

            await wrapper.setProps({id: 8});
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistPlayers",
                "watchlistAllianceList",
                "watchlistCorporationList",
                "watchlistPlayers",
                "watchlistAllianceList",
                "watchlistCorporationList",
            ]);
            expect(calls[3].args).toEqual([{id: 8}]);
            expect(calls[4].args).toEqual([{id: 8}]);
            expect(calls[5].args).toEqual([{id: 8}]);
            expect(wrapper.vm.listContent.Player).toEqual([]);
            expect(wrapper.vm.alliances).toEqual([]);
            expect(wrapper.vm.corporations).toEqual([]);
            expect(messages).toEqual([
                {text: "Failed to load list.", type: "danger", timeout: null},
                {text: "Failed to load list.", type: "danger", timeout: null},
                {text: "Failed to load list.", type: "danger", timeout: null},
            ]);
        });

        it("reloads the list when the tab changes", async () => {
            respondApi(null, playerData, 200);
            const {wrapper} = mountLists({id: 7, tab: "warnings"});

            await wrapper.setProps({tab: "kick"});
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistPlayers",
                "watchlistAllianceList",
                "watchlistCorporationList",
                "watchlistPlayersKicklist",
                "watchlistKicklistAllianceList",
                "watchlistKicklistCorporationList",
            ]);
            expect(wrapper.vm.listContent.Player).toEqual(playerData);
        });

        it("reports a failed load for every failed request in the allow tab", async () => {
            respondApi(null, playerData, 200);
            const {wrapper, emitter} = mountLists({id: 7, tab: "warnings"});
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.setProps({tab: "allow"});
            await flushPromises();

            expect(calls.map(call => call.method)).toEqual([
                "watchlistPlayers",
                "watchlistAllianceList",
                "watchlistCorporationList",
                "watchlistExemptionList",
                "watchlistAllowlistAllianceList",
                "watchlistAllowlistCorporationList",
            ]);
            expect(wrapper.vm.listContent.Player).toEqual([]);
            expect(wrapper.vm.listContent.Alliance).toEqual([]);
            expect(wrapper.vm.listContent.Corporation).toEqual([]);
            expect(messages).toEqual([
                {text: "Failed to load list.", type: "danger", timeout: null},
                {text: "Failed to load list.", type: "danger", timeout: null},
                {text: "Failed to load list.", type: "danger", timeout: null},
            ]);
        });
    });
});
