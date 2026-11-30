import {beforeEach, describe, expect, it, vi} from "vitest";
import {apis, callApi} from "../../../src/classes/NeucoreApi.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

/**
 * Characterisation tests for the promise adapter callApi() in
 * src/classes/NeucoreApi.js: the callback protocol is converted into a
 * Promise, rejections caused by API failures carry `.status`, and
 * exceptions thrown by the wrapped function itself (e.g. a method passed
 * without .bind()) are logged to the console and rejected as-is, so
 * callers fall back to their generic error handling.
 */
describe("NeucoreApi.callApi()", () => {
    beforeEach(() => {
        resetApiMock();
    });

    it("resolves with the response data on success", async () => {
        respondApi(null, {id: 123, name: "Corporation"}, 200);

        const data = await callApi(apis.corporation.userCorporationAdd.bind(apis.corporation), 123);

        expect(data).toEqual({id: 123, name: "Corporation"});
        expect(calls.length).toBe(1);
    });

    it("rejects with the status code on failure", async () => {
        respondApi("Error", null, 404);

        const error = await callApi(
            apis.corporation.userCorporationAdd.bind(apis.corporation), 123
        ).catch(err => err);

        expect(error).toBeInstanceOf(Error);
        expect(error.message).toBe("Error");
        expect(error.status).toBe(404);
    });

    it("rejects with the thrown error and logs to the console when the wrapped function throws", async () => {
        const consoleError = vi.spyOn(console, "error").mockImplementation(() => {});
        const throwingFn = () => {
            throw new TypeError("no bind");
        };

        const error = await callApi(throwingFn, 123).catch(err => err);

        expect(error).toBeInstanceOf(TypeError);
        expect(error.message).toBe("no bind");
        expect(error.status).toBeUndefined();
        expect(consoleError).toHaveBeenCalledWith("callApi: wrapped function threw (missing .bind?):", error);
        consoleError.mockRestore();
    });
});
