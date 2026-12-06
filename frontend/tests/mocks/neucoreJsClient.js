/**
 * Recorder double for the generated "neucore-js-client" package
 * (TypeScript client, typescript-fetch generator).
 *
 * Every exported Api class constructor returns a Proxy whose methods record
 * ({className, method, args}) in `calls` and return a Promise:
 *  - regular methods resolve with the queued/configured data,
 *  - methods ending in "Raw" resolve with {raw: {status}, value: async () => data},
 *    the shape the generated raw methods return,
 *  - error responses reject with a ResponseError carrying a stand-in Response
 *    (status/statusText/text()); the adapter's normaliseError() maps it to the
 *    {message, status, response: {text}} shape the components consume.
 *  - respondNetworkError() makes the next call reject with a FetchError, the
 *    shape the generated client rejects with when fetch() itself fails.
 *
 * The adapter resolves/rejects through microtasks, so tests that assert on
 * data set by an API response need `await flushPromises()` after the action.
 *
 * Usage in a test file:
 *
 *   import {calls, resetApiMock, respondApi} from "../mocks/neucoreJsClient.js";
 *   vi.mock("neucore-js-client", async () => import("../mocks/neucoreJsClient.js"));
 *
 * Mocking at the package level (rather than at a higher wrapper) keeps the
 * tests valid even if the client gets wrapped or replaced later.
 */

/**
 * @type {{className: string, method: string, args: *}[]}
 */
export const calls = [];

let response = {error: null, data: null, statusCode: 200, text: ""};

/**
 * @type {{error: *, data: *, statusCode: number, text: string, statusText?: string}[]}
 */
let queue = [];

/**
 * Clears the recorded calls, the configured response and the response queue.
 */
export function resetApiMock() {
    calls.length = 0;
    queue.length = 0;
    response = {error: null, data: null, statusCode: 200, text: ""};
}

/**
 * Queues responses for the next API calls (one response per call). While the
 * queue is not empty, the next call resolves/rejects with the first queued
 * response; otherwise the response configured via respondApi() is used.
 *
 * @param {...{error: *, data: *, statusCode: number, text?: string, statusText?: string}} responses
 */
export function queueResponses(...responses) {
    queue.push(...responses);
}

/**
 * Configures what the next API call receives.
 *
 * @param {string|{message: string}|null} error Error value (truthy for non-2xx
 *     responses). Its string value or `message` property becomes the HTTP
 *     status text, mirroring how the server sends e.g. "Not Found"; the
 *     normalised error's `message` property carries that status text.
 * @param {*} data Response data (null for error responses).
 * @param {number} statusCode HTTP status code.
 * @param {string} [text] Raw response body (available on the normalised error
 *     as `error.response.text`, as with the real client).
 * @param {string} [statusText] Optional override for the HTTP status text
 *     (defaults to the string representation of the error value).
 */
export function respondApi(error, data, statusCode, text = "", statusText) {
    response = {error, data, statusCode, text, statusText};
}

/**
 * Configures the next API call to simulate a network failure: the method rejects
 * with a FetchError wrapping the given cause, as the generated client does when
 * fetch() itself throws.
 *
 * @param {string} [message] The cause's message (e.g. "Failed to fetch").
 */
export function respondNetworkError(message = "Failed to fetch") {
    response = {error: new FetchError(new TypeError(message), "Network error"), data: null, statusCode: 0, text: ""};
}

/**
 * @param {{error: *, statusText?: string}} entry
 * @returns {string}
 */
function statusTextOf(entry) {
    if (entry.statusText) {
        return entry.statusText;
    }
    if (typeof entry.error === "string") {
        return entry.error;
    }
    if (entry.error && typeof entry.error === "object") {
        return entry.error.message ?? "";
    }
    return "";
}

/**
 * Builds the Promise a method call returns for the given recorded response.
 *
 * @param {string} method The method name (raw methods end in "Raw").
 * @param {{error: *, data: *, statusCode: number, text: string, statusText?: string}} entry
 * @returns {Promise<*>}
 */
function resultFor(method, entry) {
    if (entry.error instanceof Error) {
        // Pre-built errors (respondNetworkError()'s FetchError) are rejected as-is.
        return Promise.reject(entry.error);
    }
    if (entry.error) {
        const statusText = statusTextOf(entry);
        const fakeResponse = {
            status: entry.statusCode,
            statusText,
            text: async () => entry.text ?? "",
        };
        return Promise.reject(new ResponseError(fakeResponse, "Response returned an error code"));
    }
    if (method.endsWith("Raw")) {
        return Promise.resolve({
            raw: {status: entry.statusCode},
            value: async () => entry.data,
        });
    }
    return Promise.resolve(entry.data);
}

function createApi(className) {
    return new Proxy({}, {
        get(_target, prop) {
            if (typeof prop !== "string") {
                return undefined;
            }
            return (...args) => {
                calls.push({className, method: prop, args});
                const entry = queue.length > 0 ? queue.shift() : response;
                return resultFor(prop, entry);
            };
        },
    });
}

/**
 * Creates an Api class whose constructor returns a recording Proxy.
 *
 * @param {string} className The class name recorded in `calls`.
 * @returns {new () => object}
 */
function createApiClass(className) {
    return class {
        constructor() {
            return createApi(className);
        }
    };
}

/**
 * Static configuration surface of the generated client. The adapter creates
 * one shared instance (base path, CSRF token provider, loading spinner
 * middleware); the double ignores the configuration.
 */
export class Configuration {
    constructor() {
    }
}

/**
 * Stand-in for the generated ResponseError: the adapter checks
 * `error instanceof ResponseError` and reads `error.response`.
 */
export class ResponseError extends Error {
    /**
     * @param {{status: number, statusText: string, text: () => Promise<string>}} response
     * @param {string} [message]
     */
    constructor(response, message) {
        super(message);
        this.response = response;
    }
}

/**
 * Stand-in for the generated FetchError (network failures); the adapter
 * checks `error instanceof FetchError` and reads `error.cause`.
 */
export class FetchError extends Error {
    /**
     * @param {Error} cause
     * @param {string} [message]
     */
    constructor(cause, message) {
        super(message);
        this.cause = cause;
    }
}

export const AllianceApi = createApiClass("AllianceApi");
export const AppApi = createApiClass("AppApi");
export const AuthApi = createApiClass("AuthApi");
export const CharacterApi = createApiClass("CharacterApi");
export const CorporationApi = createApiClass("CorporationApi");
export const ESIApi = createApiClass("ESIApi");
export const GroupApi = createApiClass("GroupApi");
export const PlayerApi = createApiClass("PlayerApi");
export const PluginAdminApi = createApiClass("PluginAdminApi");
export const RoleApi = createApiClass("RoleApi");
export const ServiceApi = createApiClass("ServiceApi");
export const SettingsApi = createApiClass("SettingsApi");
export const StatisticsApi = createApiClass("StatisticsApi");
export const WatchlistApi = createApiClass("WatchlistApi");
