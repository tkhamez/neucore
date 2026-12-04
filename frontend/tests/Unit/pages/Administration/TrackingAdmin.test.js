import {beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import TrackingAdmin from "../../../../src/pages/Administration/TrackingAdmin.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

function mountTrackingAdmin(options = {}) {
    return mountWithGlobals(TrackingAdmin, {
        props: {route: ["TrackingAdmin"]},
        global: {stubs: {Admin: true}},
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
 * src/pages/Administration/TrackingAdmin.vue: getCorporations() (on mount).
 * The <admin> component (EntityRelationEdit) is stubbed.
 */
describe("TrackingAdmin.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("getCorporations() (on mount)", () => {
        it("loads the tracked corporations on mount", async () => {
            const corporationData = [
                {id: 1, ticker: "CORP", name: "Corporation One"},
                {id: 2, ticker: "TWO", name: "Corporation Two"},
            ];
            respondApi(null, corporationData, 200);
            const {wrapper} = mountTrackingAdmin();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["CorporationApi", "corporationAllTrackedCorporations"],
            ]);
            expect(calls[0].args).toEqual([expect.any(Function)]);
            expect(wrapper.vm.corporations).toEqual(corporationData);
        });

        it("keeps corporations empty and stays silent when the request fails", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountTrackingAdmin();
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(1);
            expect(wrapper.vm.corporations).toEqual([]);
            expect(messages).toEqual([]);
        });
    });
});
