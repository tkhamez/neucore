import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import Tracking from "../../../../src/pages/MemberData/Tracking.vue";
import {flushMicrotasks, mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const {dataTableMocks} = vi.hoisted(() => ({dataTableMocks: {instance: null, searchInput: null}}));

vi.mock("datatables.net", () => {
    class DataTable {
        constructor(table) {
            this.clear = vi.fn();
            this.draw = vi.fn();
            this.destroy = vi.fn();
            this.search = vi.fn((...args) => (args.length > 0 ? this : ""));
            this.rows = {add: vi.fn()};
            dataTableMocks.instance = this;
            // Simulate the container structure that DataTables generates, including the search
            // field, because addSearchClearButton() looks it up in the real DOM.
            dataTableMocks.searchInput = null;
            if (table) {
                const container = document.createElement("div");
                container.className = "dt-container";
                const search = document.createElement("div");
                search.className = "dt-search";
                const input = document.createElement("input");
                input.type = "search";
                search.append(input);
                table.before(container);
                container.append(search, table);
                dataTableMocks.searchInput = input;
            }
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
            await flushMicrotasks();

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
            await flushMicrotasks();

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
            await flushMicrotasks();

            await wrapper.setProps({route: ["Tracking", "5", "7"]});
            await flushMicrotasks();
            expect(calls.length).toBe(1); // not before the delay
            // the null form options are stringified to "" by join()
            expect(window.location.hash).toBe("#Tracking/5/7/////");

            vi.advanceTimersByTime(400);
            await flushMicrotasks();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["CorporationApi", "corporationTrackedCorporations"],
                ["CorporationApi", "members"],
            ]);
            expect(calls[1].args).toEqual([{
                id: 5,
                inactive: "7",
                active: null,
                account: null,
                tokenStatus: null,
                tokenStatusChanged: null,
                mailCount: null,
            }]);
            expect(wrapper.vm.corporation).toEqual(corporationsData[0]);
            expect(dataTableMocks.instance.rows.add).toHaveBeenCalledWith(membersData);
        });

        it("reports a 403 member request as a warning", async () => {
            vi.useFakeTimers();
            queueResponses({error: null, data: corporationsData, statusCode: 200});
            respondApi("Forbidden", null, 403);
            const {wrapper, emitter} = mountTracking();
            const messages = collectMessages(emitter);
            await flushMicrotasks();

            await wrapper.setProps({route: ["Tracking", "5"]});
            vi.advanceTimersByTime(400);
            await flushMicrotasks();

            expect(calls.length).toBe(2);
            expect(messages).toEqual([{text: "Forbidden", type: "warning", timeout: 2000}]);
        });
    });

    describe("column search settings", () => {
        it("updates the searchable state and redraws the table on change", async () => {
            respondApi(null, corporationsData, 200);
            const {wrapper} = mountTracking();
            await flushMicrotasks();

            const checkbox = wrapper.find('.dropdown-menu input[type="checkbox"]');
            const drawsBefore = dataTableMocks.instance.draw.mock.calls.length;
            let searchableAtDraw;
            dataTableMocks.instance.draw.mockImplementation(() => {
                searchableAtDraw = wrapper.vm.columns[0].searchable;
            });

            await checkbox.setValue(false);

            expect(wrapper.vm.columns[0].searchable).toBe(false);
            expect(searchableAtDraw).toBe(false);
            expect(dataTableMocks.instance.draw.mock.calls.length).toBe(drawsBefore + 1);
        });
    });

    /**
     * Tests for the clear button that addSearchClearButton() adds to the search field that
     * DataTables generated (simulated by the DataTable mock above). Visibility is handled via the
     * "has-value" class on the wrapper, so that is asserted instead of computed styles.
     */
    describe("addSearchClearButton()", () => {
        it("shows the clear button only while the search field contains text", async () => {
            respondApi(null, corporationsData, 200);
            mountTracking();
            await flushMicrotasks();

            const input = dataTableMocks.searchInput;
            expect(input).not.toBeNull();
            const wrap = input.closest(".search-wrap");
            expect(wrap).not.toBeNull();
            expect(wrap.querySelector(".search-clear")).not.toBeNull();
            expect(wrap.classList.contains("has-value")).toBe(false);

            input.value = "abc";
            input.dispatchEvent(new Event("input"));
            expect(wrap.classList.contains("has-value")).toBe(true);

            input.value = "";
            input.dispatchEvent(new Event("input"));
            expect(wrap.classList.contains("has-value")).toBe(false);
        });

        it("empties the search field and resets the table search on click", async () => {
            respondApi(null, corporationsData, 200);
            mountTracking();
            await flushMicrotasks();

            const input = dataTableMocks.searchInput;
            const wrap = input.closest(".search-wrap");
            input.value = "abc";
            input.dispatchEvent(new Event("input"));
            const drawsBefore = dataTableMocks.instance.draw.mock.calls.length;

            wrap.querySelector(".search-clear").click();

            expect(dataTableMocks.instance.search).toHaveBeenCalledWith("");
            expect(dataTableMocks.instance.draw.mock.calls.length).toBe(drawsBefore + 1);
            expect(input.value).toBe("");
            expect(wrap.classList.contains("has-value")).toBe(false);
            expect(document.activeElement).toBe(input);
        });
    });
});
