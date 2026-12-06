import {beforeEach, describe, expect, it, vi} from "vitest";
import {apis, callApi, callApiWithResponse} from "../../../src/classes/NeucoreApi.js";
import {
    ResponseError,
    calls,
    resetApiMock,
    respondApi,
    respondNetworkError
} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

/**
 * Characterisation tests for the promise adapters callApi() and
 * callApiWithResponse() in src/classes/NeucoreApi.js: a fulfilled Promise
 * means an HTTP 2xx response; rejections caused by API failures carry
 * `.status` and `.response` (the server status text as `message`) and `.cause`
 * (an Error carrying the server status text, whose own `.cause` is the
 * original client error); rejections caused by network failures carry the
 * underlying fetch error as `message` and `.cause`; and exceptions thrown by
 * the wrapped function itself (e.g. a method passed without .bind()) are
 * logged to the console and rejected as-is, so callers fall back to their
 * generic error handling.
 */
describe("NeucoreApi.callApi()", () => {
    beforeEach(() => {
        resetApiMock();
    });

    it("resolves with the response data on success", async () => {
        respondApi(null, {id: 123, name: "Corporation"}, 200);

        const data = await callApi(
            apis.corporation.userCorporationAdd.bind(apis.corporation),
            {id: 123}
        );

        expect(data).toEqual({id: 123, name: "Corporation"});
        expect(calls.length).toBe(1);
    });

    it("rejects with the status code and the cause chain on failure", async () => {
        respondApi("Error", null, 404);

        const error = await callApi(
            apis.corporation.userCorporationAdd.bind(apis.corporation), {id: 123}
        ).catch(err => err);

        expect(error).toBeInstanceOf(Error);
        expect(error.message).toBe("Error");
        expect(error.status).toBe(404);
        expect(error.cause).toBeInstanceOf(Error);
        expect(error.cause.message).toBe("Error");
        expect(error.cause.cause).toBeInstanceOf(ResponseError);
    });

    it("rejects with the underlying fetch error on network failure", async () => {
        respondNetworkError("Failed to fetch");

        const error = await callApi(
            apis.corporation.userCorporationAdd.bind(apis.corporation), {id: 123}
        ).catch(err => err);

        expect(error).toBeInstanceOf(Error);
        expect(error.message).toBe("Failed to fetch");
        expect(error.status).toBeUndefined();
        expect(error.response).toBeUndefined();
        expect(error.cause).toBeInstanceOf(TypeError);
        expect(error.cause.message).toBe("Failed to fetch");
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

describe("NeucoreApi.callApiWithResponse()", () => {
    beforeEach(() => {
        resetApiMock();
    });

    it("resolves with the data and the full response object on success", async () => {
        respondApi(null, {id: 123}, 200);

        const result = await callApiWithResponse(
            apis.corporation.userCorporationAddRaw.bind(apis.corporation),
            {id: 123}
        );

        expect(result.data).toEqual({id: 123});
        expect(result.response).toEqual(expect.objectContaining({statusCode: 200}));
        expect(calls.length).toBe(1);
    });

    it("rejects with the status code and the response object on failure", async () => {
        respondApi("Error", null, 409, JSON.stringify("already_registered"));

        const error = await callApiWithResponse(
            apis.corporation.userCorporationAddRaw.bind(apis.corporation), {id: 123}
        ).catch(err => err);

        expect(error).toBeInstanceOf(Error);
        expect(error.status).toBe(409);
        expect(error.response).toEqual(expect.objectContaining(
            {statusCode: 409, text: JSON.stringify("already_registered")}
        ));
    });
});
