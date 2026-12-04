import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import Statistics from "../../../../src/pages/Administration/Statistics.vue";
import {mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const {echartsInit, echartsUse} = vi.hoisted(() => ({echartsInit: vi.fn(), echartsUse: vi.fn()}));

vi.mock("echarts/core", () => ({
    use: echartsUse,
    init: echartsInit,
}));
vi.mock("echarts/charts", () => ({LineChart: {}}));
vi.mock("echarts/components", () => ({
    TitleComponent: {},
    TooltipComponent: {},
    GridComponent: {},
    LegendComponent: {},
    ToolboxComponent: {},
    AxisPointerComponent: {},
}));
vi.mock("echarts/renderers", () => ({CanvasRenderer: {}}));

const containers = [];

function fakeChart() {
    return {setOption: vi.fn(), resize: vi.fn(), dispose: vi.fn()};
}

function mountStatistics(options = {}) {
    // the chart code looks the chart containers up via document.getElementById
    const container = document.createElement("div");
    document.body.appendChild(container);
    containers.push(container);
    return mountWithGlobals(Statistics, {attachTo: container, ...options});
}

function responseData() {
    return {
        playerLogins: [
            {year: 2026, month: 10, total_logins: 10, unique_logins: 5},
            {year: 2026, month: 11, total_logins: 12, unique_logins: 6},
        ],
        totalMonthlyApp: [
            {year: 2026, month: 10, requests: 100},
            {year: 2026, month: 11, requests: 120},
        ],
        monthlyAppRequests: [
            {year: 2026, month: 10, day_of_month: 1, hour: 0, app_id: 1, app_name: "App One", requests: 5},
            {year: 2026, month: 10, day_of_month: 1, hour: 0, app_id: 2, app_name: "App Two", requests: 7},
            {year: 2026, month: 11, day_of_month: 1, hour: 0, app_id: 1, app_name: "App One", requests: 9},
        ],
        totalDailyApp: [
            {year: 2026, month: 11, day_of_month: 3, requests: 30},
            {year: 2026, month: 11, day_of_month: 4, requests: 40},
        ],
        hourlyAppRequests: [
            {year: 2026, month: 11, day_of_month: 4, hour: 10, app_id: 1, app_name: "App One", requests: 2},
        ],
    };
}

function queueMountResponses(data) {
    queueResponses(
        {error: null, data: data.playerLogins, statusCode: 200},
        {error: null, data: data.totalMonthlyApp, statusCode: 200},
        {error: null, data: data.monthlyAppRequests, statusCode: 200},
        {error: null, data: data.totalDailyApp, statusCode: 200},
        {error: null, data: data.hourlyAppRequests, statusCode: 200},
    );
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

/**
 * Characterisation tests for the API call sites in
 * src/pages/Administration/Statistics.vue: the five statistics methods of
 * StatisticsApi. mounted() sets the five "until" input values, which
 * triggers the watchers, so all five requests fire on mount. Changing an
 * input (periods or until) fires the respective request again. The response
 * arrays are reversed in place (ascending to descending) before they are
 * used, and the CSV data is built from the reversed order. ECharts is
 * mocked (no canvas in happy-dom), the component is attached to the
 * document because the chart code uses document.getElementById().
 */
describe("Statistics.vue", () => {
    beforeEach(() => {
        resetApiMock();
        echartsUse.mockReset();
        echartsInit.mockReset();
    });

    afterEach(() => {
        while (containers.length > 0) {
            containers.pop().remove();
        }
    });

    it("requests all five datasets on mount and builds the CSV data", async () => {
        echartsInit.mockReturnValue(fakeChart());
        const data = responseData();
        queueMountResponses(data);
        const {wrapper} = mountStatistics();
        await nextTick(); // let the watchers triggered by mounted() run

        expect(calls.map(call => [call.className, call.method])).toEqual([
            ["StatisticsApi", "statisticsPlayerLogins"],
            ["StatisticsApi", "statisticsTotalMonthlyAppRequests"],
            ["StatisticsApi", "statisticsMonthlyAppRequests"],
            ["StatisticsApi", "statisticsTotalDailyAppRequests"],
            ["StatisticsApi", "statisticsHourlyAppRequests"],
        ]);
        expect(calls[0].args).toEqual([{until: wrapper.vm.untilPlayerLogins, periods: 12}, expect.any(Function)]);
        expect(calls[1].args).toEqual([{until: wrapper.vm.untilTotalMonthlyApp, periods: 12}, expect.any(Function)]);
        expect(calls[2].args).toEqual([{until: wrapper.vm.untilMonthlyAppRequests, periods: 12}, expect.any(Function)]);
        expect(calls[3].args).toEqual([{until: wrapper.vm.untilTotalDailyApp, periods: 4}, expect.any(Function)]);
        expect(calls[4].args).toEqual([{until: wrapper.vm.untilHourlyAppRequests, periods: 7}, expect.any(Function)]);

        // the response arrays are reversed (ascending to descending) in place
        expect(wrapper.vm.csvData.playerLogins).toEqual([
            ["Month", "Total logins", "Unique logins"],
            ["2026-11", 12, 6],
            ["2026-10", 10, 5],
        ]);
        expect(wrapper.vm.csvData.totalMonthlyApp).toEqual([
            ["Month", "Requests"],
            ["2026-11", 120],
            ["2026-10", 100],
        ]);
        // one series per app; the first row only has a value for the app
        // that exists in the first (latest) month
        expect(wrapper.vm.csvData.monthlyAppRequests).toEqual([
            ["Month", "App One", "App Two"],
            ["2026-11", 9],
            ["2026-10", 5, 7],
        ]);
        expect(wrapper.vm.csvData.totalDailyApp).toEqual([
            ["Day", "Requests"],
            ["2026-11-4", 40],
            ["2026-11-3", 30],
        ]);
        expect(wrapper.vm.csvData.hourlyAppRequests).toEqual([
            ["Hour", "App One"],
            ["2026-11-4 10 h", 2],
        ]);
    });

    it("keeps the CSV data empty and stays silent when the requests fail", async () => {
        respondApi("Error", null, 403);
        const {wrapper, emitter} = mountStatistics();
        const messages = collectMessages(emitter);
        await nextTick(); // let the watchers triggered by mounted() run

        expect(calls.length).toBe(5);
        expect(wrapper.vm.csvData.playerLogins).toEqual([]);
        expect(wrapper.vm.csvData.totalMonthlyApp).toEqual([]);
        expect(wrapper.vm.csvData.monthlyAppRequests).toEqual([]);
        expect(wrapper.vm.csvData.totalDailyApp).toEqual([]);
        expect(wrapper.vm.csvData.hourlyAppRequests).toEqual([]);
        expect(messages).toEqual([]);
    });

    it("re-requests the player logins when the periods change", async () => {
        echartsInit.mockReturnValue(fakeChart());
        queueMountResponses(responseData());
        const {wrapper} = mountStatistics();
        await nextTick(); // let the watchers triggered by mounted() run

        respondApi(null, responseData().playerLogins, 200);
        wrapper.vm.periodsPlayerLogins = 11;
        await nextTick();

        expect(calls.length).toBe(6);
        expect(calls[5].args).toEqual([{until: wrapper.vm.untilPlayerLogins, periods: 11}, expect.any(Function)]);
        expect(wrapper.vm.csvData.playerLogins).toEqual([
            ["Month", "Total logins", "Unique logins"],
            ["2026-11", 12, 6],
            ["2026-10", 10, 5],
        ]);
    });
});
