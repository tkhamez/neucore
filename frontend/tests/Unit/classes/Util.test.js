
import {afterEach, beforeEach, describe, expect, it, vi} from "vitest";
import Util from "../../../src/classes/Util.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

/**
 * Characterisation tests for Util.findCorporationsOrAlliancesDelayed().
 *
 * They pin down the behaviour of the dynamic API dispatch
 * (`api[method].apply(…)`): the input guards, the debouncing, which method of
 * which API class is called with which argument, and how the callback result
 * (success / error) is handled.
 */
describe("Util.findCorporationsOrAlliancesDelayed", () => {
    let callback;

    beforeEach(() => {
        resetApiMock();
        callback = vi.fn();
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.clearAllTimers();
        vi.useRealTimers();
    });

    it("does not call the API or the callback for an unknown type", () => {
        Util.findCorporationsOrAlliancesDelayed("query", "Groups", callback);
        vi.advanceTimersByTime(250);

        expect(calls).toEqual([]);
        expect(callback).not.toHaveBeenCalled();
    });

    it("does not call the API or the callback for a non-string query", () => {
        Util.findCorporationsOrAlliancesDelayed(1234, "Corporations", callback);
        vi.advanceTimersByTime(250);

        expect(calls).toEqual([]);
        expect(callback).not.toHaveBeenCalled();
    });

    it("calls the callback with an empty list for an empty query", () => {
        Util.findCorporationsOrAlliancesDelayed("", "Corporations", callback);
        vi.advanceTimersByTime(250);

        expect(calls).toEqual([]);
        expect(callback).toHaveBeenCalledOnce();
        expect(callback).toHaveBeenCalledWith([]);
    });

    it("does not call the API or the callback for queries shorter than 3 characters", () => {
        Util.findCorporationsOrAlliancesDelayed("ab", "Alliances", callback);
        vi.advanceTimersByTime(250);

        expect(calls).toEqual([]);
        expect(callback).not.toHaveBeenCalled();
    });

    it("calls CorporationApi.userCorporationFind and passes the data through", async () => {
        respondApi(null, [{id: 1, name: "Corporation A"}], 200);
        Util.findCorporationsOrAlliancesDelayed("query", "Corporations", callback);
        vi.advanceTimersByTime(250);
        await Promise.resolve(); // let the async debounced function finish

        expect(calls).toEqual([{
            className: "CorporationApi",
            method: "userCorporationFind",
            args: ["query", expect.any(Function)],
        }]);
        expect(callback).toHaveBeenCalledWith([{id: 1, name: "Corporation A"}]);
    });

    it("calls AllianceApi.userAllianceFind and passes the data through", async () => {
        respondApi(null, [{id: 2, name: "Alliance B"}], 200);
        Util.findCorporationsOrAlliancesDelayed("query", "Alliances", callback);
        vi.advanceTimersByTime(250);
        await Promise.resolve(); // let the async debounced function finish

        expect(calls).toEqual([{
            className: "AllianceApi",
            method: "userAllianceFind",
            args: ["query", expect.any(Function)],
        }]);
        expect(callback).toHaveBeenCalledWith([{id: 2, name: "Alliance B"}]);
    });

    it("calls the callback with an empty list on error", async () => {
        respondApi("Not Found", null, 404);
        Util.findCorporationsOrAlliancesDelayed("query", "Corporations", callback);
        vi.advanceTimersByTime(250);
        await Promise.resolve(); // let the async debounced function finish

        expect(calls).toHaveLength(1);
        expect(callback).toHaveBeenCalledWith([]);
    });

    it("debounces rapid calls and only sends the last query", () => {
        respondApi(null, [], 200);
        Util.findCorporationsOrAlliancesDelayed("corp", "Corporations", callback);
        vi.advanceTimersByTime(100);
        Util.findCorporationsOrAlliancesDelayed("corpo", "Corporations", callback);
        vi.advanceTimersByTime(100);
        Util.findCorporationsOrAlliancesDelayed("corpn", "Corporations", callback);
        vi.advanceTimersByTime(250);

        expect(calls).toHaveLength(1);
        expect(calls[0].args[0]).toBe("corpn");
    });

    it("sends a second request after the debounce window has passed", () => {
        respondApi(null, [], 200);
        Util.findCorporationsOrAlliancesDelayed("corp", "Corporations", callback);
        vi.advanceTimersByTime(250);
        Util.findCorporationsOrAlliancesDelayed("corpo", "Corporations", callback);
        vi.advanceTimersByTime(250);

        expect(calls).toHaveLength(2);
        expect(calls.map(call => call.args[0])).toEqual(["corp", "corpo"]);
    });
});
