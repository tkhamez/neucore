import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import WatchlistAdmin from "../../../../src/pages/Administration/WatchlistAdmin.vue";
import {flushPromises, mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const watchlistData = [
    {id: 3, name: "Watchlist Three", lockWatchlistSettings: false},
];

function mountWatchlistAdmin(options = {}) {
    const editCalls = [];
    const editStub = {
        template: "<div class='edit-stub'></div>",
        methods: {
            hideModal() { editCalls.push("hideModal"); },
            showCreateModal() { editCalls.push("showCreateModal"); },
            showDeleteModal() { editCalls.push("showDeleteModal"); },
            showEditModal() { editCalls.push("showEditModal"); },
        },
    };
    const result = mountWithGlobals(WatchlistAdmin, {
        props: {route: ["WatchlistAdmin"]},
        global: {stubs: {Edit: editStub, Admin: true}},
        ...options,
    });
    return {...result, editCalls};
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
 * Characterisation tests for the API call sites in
 * src/pages/Administration/WatchlistAdmin.vue: getWatchlists() (on mount),
 * create(), deleteIt(), rename() and saveLockWatchlistSettings(). The <edit>
 * component (EntityEdit) is stubbed and records its hideModal() calls; the
 * <admin> components (EntityRelationEdit) are stubbed. The success paths set
 * window.location.hash, which is restored after each test.
 */
describe("WatchlistAdmin.vue", () => {
    let originalHash;

    beforeEach(() => {
        resetApiMock();
        originalHash = window.location.hash;
    });

    afterEach(() => {
        window.location.hash = originalHash;
    });

    describe("getWatchlists() (on mount)", () => {
        it("loads the watchlists on mount and selects the one from the route", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper} = mountWatchlistAdmin({props: {route: ["WatchlistAdmin", "3", "setting"]}});
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["WatchlistApi", "watchlistListAll"],
            ]);
            expect(calls[0].args).toEqual([]);
            expect(wrapper.vm.watchlists).toEqual(watchlistData);
            expect(wrapper.vm.currentWatchlist).toEqual(watchlistData[0]);
            expect(wrapper.vm.contentType).toBe("setting");
        });

        it("keeps watchlists empty and stays silent when the request fails", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountWatchlistAdmin();
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(1);
            expect(wrapper.vm.watchlists).toEqual([]);
            expect(wrapper.vm.currentWatchlist).toBeNull();
            expect(messages).toEqual([]);
        });
    });

    describe("create()", () => {
        it("creates the watchlist, closes the modal and reloads the list", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper, emitter, editCalls} = mountWatchlistAdmin();
            const messages = collectMessages(emitter);
            queueResponses(
                {error: null, data: {id: 8}, statusCode: 200}, // create
                {error: null, data: watchlistData, statusCode: 200}, // reload
            );

            await wrapper.vm.create("My List");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["WatchlistApi", "watchlistListAll"],
                ["WatchlistApi", "watchlistCreate"],
                ["WatchlistApi", "watchlistListAll"],
            ]);
            expect(calls[1].args).toEqual([{name: "My List"}]);
            expect(messages).toEqual([{text: "Watchlist created.", type: "success", timeout: 1500}]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(window.location.hash).toBe("#WatchlistAdmin/8");
        });

        it("reports a missing name as an error", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper, emitter, editCalls} = mountWatchlistAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.create("");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["WatchlistApi", "watchlistListAll"],
                ["WatchlistApi", "watchlistCreate"],
            ]);
            expect(messages).toEqual([{text: "Missing name.", type: "danger", timeout: null}]);
            expect(editCalls).toEqual([]);
        });

        it("reports any other error", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper, emitter} = mountWatchlistAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.create("My List");

            expect(messages).toEqual([{text: "Error creating watchlist.", type: "danger", timeout: null}]);
        });
    });

    describe("deleteIt()", () => {
        it("deletes the watchlist, closes the modal and reloads the list", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper, emitter, editCalls} = mountWatchlistAdmin({
                props: {route: ["WatchlistAdmin", "3"]},
            });
            const messages = collectMessages(emitter);
            const playerChanges = collectPlayerChanges(emitter);
            respondApi(null, [], 200);

            await wrapper.vm.deleteIt(3);
            // deleteIt() starts the getWatchlists() reload without awaiting it
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["WatchlistApi", "watchlistListAll"],
                ["WatchlistApi", "watchlistDelete"],
                ["WatchlistApi", "watchlistListAll"],
            ]);
            expect(calls[1].args).toEqual([{id: 3}]);
            expect(messages).toEqual([{text: "Watchlist deleted.", type: "success", timeout: 1500}]);
            expect(editCalls).toEqual(["hideModal"]);
            expect(playerChanges).toEqual(["playerChange"]);
            expect(window.location.hash).toBe("#WatchlistAdmin");
            // the reload re-runs setWatchlistAndContentType() with the still set
            // route, and the empty list no longer contains the watchlist
            expect(wrapper.vm.currentWatchlist).toBeUndefined();
            expect(wrapper.vm.contentType).toBe("groups");
        });

        it("reports a deletion failure and keeps the watchlist", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper, emitter, editCalls} = mountWatchlistAdmin({
                props: {route: ["WatchlistAdmin", "3"]},
            });
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.deleteIt(3);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["WatchlistApi", "watchlistListAll"],
                ["WatchlistApi", "watchlistDelete"],
            ]);
            expect(messages).toEqual([{text: "Error deleting watchlist.", type: "danger", timeout: null}]);
            expect(editCalls).toEqual([]);
            expect(wrapper.vm.currentWatchlist).toEqual(watchlistData[0]);
        });
    });

    describe("rename()", () => {
        it("renames the watchlist, closes the modal and reloads the list", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper, emitter, editCalls} = mountWatchlistAdmin({
                props: {route: ["WatchlistAdmin", "3"]},
            });
            const messages = collectMessages(emitter);
            queueResponses(
                {error: null, data: null, statusCode: 200}, // rename
                {error: null, data: watchlistData, statusCode: 200}, // reload
            );

            await wrapper.vm.rename(3, "New Name");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["WatchlistApi", "watchlistListAll"],
                ["WatchlistApi", "watchlistRename"],
                ["WatchlistApi", "watchlistListAll"],
            ]);
            expect(calls[1].args).toEqual([{id: 3, name: "New Name"}]);
            expect(messages).toEqual([{text: "Watchlist renamed.", type: "success", timeout: 1500}]);
            expect(editCalls).toEqual(["hideModal"]);
        });

        it("reports a missing name as an error", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper, emitter} = mountWatchlistAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 400);

            await wrapper.vm.rename(3, "");

            expect(messages).toEqual([{text: "Missing name.", type: "danger", timeout: null}]);
        });

        it("reports any other error", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper, emitter} = mountWatchlistAdmin();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.rename(3, "New Name");

            expect(messages).toEqual([{text: "Error renaming watchlist.", type: "danger", timeout: null}]);
        });
    });

    describe("saveLockWatchlistSettings()", () => {
        it("locks the settings and updates the watchlist data", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper} = mountWatchlistAdmin({props: {route: ["WatchlistAdmin", "3", "setting"]}});
            await flushPromises();
            const lockedData = {id: 3, name: "Watchlist Three", lockWatchlistSettings: true};
            respondApi(null, lockedData, 200);

            await wrapper.vm.saveLockWatchlistSettings(true);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["WatchlistApi", "watchlistListAll"],
                ["WatchlistApi", "watchlistLockWatchlistSettings"],
            ]);
            expect(calls[1].args).toEqual([{id: 3, lock: "1"}]);
            expect(wrapper.vm.currentWatchlist).toEqual(lockedData);
            expect(wrapper.vm.watchlists).toEqual([lockedData]);
        });

        it("unlocks the settings (lock = '0')", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper} = mountWatchlistAdmin({props: {route: ["WatchlistAdmin", "3", "setting"]}});
            await flushPromises();
            const unlockedData = {id: 3, name: "Watchlist Three", lockWatchlistSettings: false};
            respondApi(null, unlockedData, 200);

            await wrapper.vm.saveLockWatchlistSettings(false);

            expect(calls[1].args).toEqual([{id: 3, lock: "0"}]);
            expect(wrapper.vm.currentWatchlist).toEqual(unlockedData);
        });

        it("reports a failure and keeps the watchlist data", async () => {
            respondApi(null, watchlistData, 200);
            const {wrapper, emitter} = mountWatchlistAdmin({props: {route: ["WatchlistAdmin", "3", "setting"]}});
            await flushPromises();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.saveLockWatchlistSettings(true);

            expect(messages).toEqual([{text: "Error.", type: "danger", timeout: null}]);
            expect(wrapper.vm.currentWatchlist).toEqual(watchlistData[0]);
            expect(wrapper.vm.watchlists).toEqual(watchlistData);
        });
    });
});
