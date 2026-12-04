import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import Watchlist from "../../../../src/pages/MemberData/Watchlist.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const watchlistsData = [
    {id: 3, name: "Watchlist Three"},
    {id: 4, name: "Watchlist Four"},
];

const manageData = [
    {id: 3, name: "Watchlist Three"},
];

function mountWatchlist(options = {}) {
    return mountWithGlobals(Watchlist, {
        props: {route: ["Watchlist"]},
        global: {stubs: {WatchlistLists: true, WatchlistSettings: true}},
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
 * src/pages/MemberData/Watchlist.vue: getWatchlists() (on mount —
 * watchlistListAvailable + watchlistListAvailableManage) and setTab() (from
 * the route and the route watcher). The sub-tab components are stubbed.
 *
 * Notable quirk: on a fresh mount setTab() runs inside the
 * watchlistListAvailable callback, i.e. before watchlistListAvailableManage
 * delivered the manage IDs — so the "settings" tab is downgraded to
 * "warnings" on a fresh mount even if the player may manage the list. The
 * selectedId watcher then re-appends the tab from the route to the hash
 * afterwards, so URL and rendered tab can diverge.
 */
describe("MemberData/Watchlist.vue", () => {
    let originalHash;

    beforeEach(() => {
        resetApiMock();
        originalHash = window.location.hash;
    });

    afterEach(() => {
        window.location.hash = originalHash;
    });

    describe("getWatchlists() (on mount)", () => {
        it("loads the available watchlists and the manageable IDs", async () => {
            queueResponses(
                {error: null, data: watchlistsData, statusCode: 200},
                {error: null, data: manageData, statusCode: 200},
            );
            const {wrapper} = mountWatchlist();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["WatchlistApi", "watchlistListAvailable"],
                ["WatchlistApi", "watchlistListAvailableManage"],
            ]);
            expect(wrapper.vm.watchlists).toEqual(watchlistsData);
            expect(wrapper.vm.manageIds).toEqual([3]);
            expect(wrapper.vm.currentWatchlist).toBeNull();
            expect(wrapper.vm.selectedId).toBe("");
        });

        it("keeps the lists empty and stays silent when the requests fail", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountWatchlist();
            const messages = collectMessages(emitter);
            await nextTick();

            expect(calls.length).toBe(2);
            expect(wrapper.vm.watchlists).toEqual([]);
            expect(wrapper.vm.manageIds).toEqual([]);
            expect(messages).toEqual([]);
        });
    });

    describe("setTab() (on mount)", () => {
        it("selects the watchlist and the tab from the route", async () => {
            queueResponses(
                {error: null, data: watchlistsData, statusCode: 200},
                {error: null, data: manageData, statusCode: 200},
            );
            const {wrapper} = mountWatchlist({props: {route: ["Watchlist", "4", "kick"]}});
            await nextTick();
            await nextTick();

            expect(wrapper.vm.currentWatchlist).toEqual(watchlistsData[1]);
            expect(wrapper.vm.selectedId).toBe(4);
            expect(wrapper.vm.tab).toBe("kick");
            expect(window.location.hash).toBe("#Watchlist/4/kick");
        });

        it("downgrades the settings tab to warnings when mounted directly", async () => {
            queueResponses(
                {error: null, data: watchlistsData, statusCode: 200},
                {error: null, data: manageData, statusCode: 200},
            );
            const {wrapper} = mountWatchlist({props: {route: ["Watchlist", "3", "settings"]}});
            await nextTick();
            await nextTick();

            // the manage IDs are not loaded yet when setTab() runs, so the
            // settings tab is rejected; the selectedId watcher then re-appends
            // the route tab to the hash, so URL and rendered tab diverge
            expect(wrapper.vm.currentWatchlist).toEqual(watchlistsData[0]);
            expect(wrapper.vm.tab).toBe("warnings");
            expect(wrapper.vm.manageIds).toEqual([3]);
            expect(window.location.hash).toBe("#Watchlist/3/settings");
        });

        it("resets the selection when the route has no valid watchlist", async () => {
            queueResponses(
                {error: null, data: watchlistsData, statusCode: 200},
                {error: null, data: manageData, statusCode: 200},
            );
            const {wrapper} = mountWatchlist({props: {route: ["Watchlist", "99"]}});
            await nextTick();

            expect(wrapper.vm.currentWatchlist).toBeNull();
            expect(wrapper.vm.selectedId).toBe("");
            expect(wrapper.vm.tab).toBe("");
        });
    });

    describe("setTab() (route watcher)", () => {
        it("selects the settings tab once the manageable IDs are loaded", async () => {
            queueResponses(
                {error: null, data: watchlistsData, statusCode: 200},
                {error: null, data: manageData, statusCode: 200},
            );
            const {wrapper} = mountWatchlist();
            await nextTick();

            await wrapper.setProps({route: ["Watchlist", "3", "settings"]});
            await nextTick();

            expect(wrapper.vm.currentWatchlist).toEqual(watchlistsData[0]);
            expect(wrapper.vm.tab).toBe("settings");
        });

        it("falls back to warnings but keeps the unknown tab in the hash", async () => {
            queueResponses(
                {error: null, data: watchlistsData, statusCode: 200},
                {error: null, data: manageData, statusCode: 200},
            );
            const {wrapper} = mountWatchlist();
            await nextTick();

            await wrapper.setProps({route: ["Watchlist", "4", "bogus"]});
            await nextTick();

            expect(wrapper.vm.currentWatchlist).toEqual(watchlistsData[1]);
            expect(wrapper.vm.tab).toBe("warnings");
            // the selectedId watcher re-appends the raw route tab to the hash
            expect(window.location.hash).toBe("#Watchlist/4/bogus");
        });
    });
});
