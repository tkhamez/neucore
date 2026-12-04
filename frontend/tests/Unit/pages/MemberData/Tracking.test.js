import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import Tracking from "../../../../src/pages/MemberData/Tracking.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const {dataTableMocks} = vi.hoisted(() => ({dataTableMocks: {instance: null}}));

vi.mock("datatables.net", () => {
    class DataTable {
        constructor() {
            this.clear = vi.fn();
            this.draw = vi.fn();
            this.destroy = vi.fn();
            this.search = vi.fn(() => "");
            this.rows = {add: vi.fn()};
            dataTableMocks.instance = this;
        }
    }
    DataTable.ext = {search: []};
    return {default: DataTable};
});
vi.mock("datatables.net-bs5", () => ({default: {}}));

const containers = [];

const corporationsData = [
    {id: 5, name: "Corporation Five"},
];

const membersData = [
    {id: 101, name: "Member One", player: {id: 7, name: "Player Seven"}},
];

function mountTracking(options = {}) {
    // configureDataTable() looks the table up via document.querySelector
    const container = document.createElement("div");
    document.body.appendChild(container);
    containers.push(container);
    return mountWithGlobals(Tracking, {
        attachTo: container,
        props: {route: ["Tracking"]},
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
 * src/pages/MemberData/Tracking.vue: getCorporations() (on mount) and
 * getMembers() (debounced, from the route watcher). DataTables is mocked
 * (only the row additions are asserted), the component is attached to the
 * document because configureDataTable() uses document.querySelector().
 */
describe("MemberData/Tracking.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    afterEach(() => {
        while (containers.length > 0) {
            containers.pop().remove();
        }
        vi.clearAllTimers();
        vi.useRealTimers();
    });

    describe("getCorporations() (on mount)", () => {
        it("loads the tracked corporations", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountTracking();
            await nextTick();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["CorporationApi", "corporationTrackedCorporations"],
            ]);
            expect(wrapper.vm.corporations).toEqual(corporationsData);
            // no corporation selected, so no member request
            expect(calls.length).toBe(1);
        });

        it("keeps the list empty and stays silent when the request fails", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountTracking();
            const messages = collectMessages(emitter);
            await nextTick();

            expect(calls.length).toBe(1);
            expect(wrapper.vm.corporations).toEqual([]);
            expect(messages).toEqual([]);
        });
    });

    describe("getMembers() (route watcher)", () => {
        it("fetches the members after the debounce delay and updates the table", async () => {
            vi.useFakeTimers();
            queueResponses(
                {error: null, data: corporationsData, statusCode: 200},
                {error: null, data: membersData, statusCode: 200},
            );
            const {wrapper} = mountTracking();
            await nextTick();

            await wrapper.setProps({route: ["Tracking", "5", "7"]});
            await nextTick();
            expect(calls.length).toBe(1); // not before the delay
            // the null form options are stringified to "" by join()
            expect(window.location.hash).toBe("#Tracking/5/7/////");

            vi.advanceTimersByTime(400);
            await Promise.resolve(); // let the debounced function finish

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["CorporationApi", "corporationTrackedCorporations"],
                ["CorporationApi", "members"],
            ]);
            expect(calls[1].args).toEqual([
                5,
                {
                    inactive: "7",
                    active: null,
                    account: null,
                    tokenStatus: null,
                    tokenStatusChanged: null,
                    mailCount: null,
                },
                expect.any(Function),
            ]);
            expect(wrapper.vm.corporation).toEqual(corporationsData[0]);
            expect(dataTableMocks.instance.rows.add).toHaveBeenCalledWith(membersData);
        });

        it("reports a 403 member request as a warning", async () => {
            vi.useFakeTimers();
            queueResponses({error: null, data: corporationsData, statusCode: 200});
            respondApi("Forbidden", null, 403);
            const {wrapper, emitter} = mountTracking();
            const messages = collectMessages(emitter);
            await nextTick();

            await wrapper.setProps({route: ["Tracking", "5"]});
            vi.advanceTimersByTime(400);
            await Promise.resolve(); // let the debounced function finish

            expect(calls.length).toBe(2);
            expect(messages).toEqual([{text: "Forbidden", type: "warning", timeout: 2000}]);
        });
    });
});
