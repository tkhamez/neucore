/**
 * Recorder double for the generated "neucore-js-client" package.
 *
 * Every exported Api class constructor returns a Proxy whose methods record
 * ({className, method, args}) in `calls` and synchronously invoke the trailing
 * callback with the currently configured response (see `respondApi`).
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
 * @type {{error: *, data: *, statusCode: number, text: string}[]}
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
 * queue is not empty, the next callback pops the first queued response;
 * otherwise the response configured via respondApi() is used.
 *
 * @param {...{error: *, data: *, statusCode: number, text?: string}} responses
 */
export function queueResponses(...responses) {
    queue.push(...responses);
}

/**
 * Configures what the callback of the next API call receives.
 *
 * @param {string|{message: string}|null} error Error value (truthy for non-2xx
 *     responses; the real client passes an Error object, the tests use a string
 *     or an object with a `message` property).
 * @param {*} data Response data (null for error responses).
 * @param {number} statusCode HTTP status code.
 * @param {string} [text] Raw response body (the real client passes a SuperAgent
 *     response object, which carries the unparsed body in `text`).
 */
export function respondApi(error, data, statusCode, text = "") {
    response = {error, data, statusCode, text};
}

function createApi(className) {
    return new Proxy({}, {
        get(_target, prop) {
            if (typeof prop !== "string") {
                return undefined;
            }
            return (...args) => {
                calls.push({className, method: prop, args});
                const callback = args[args.length - 1];
                if (typeof callback === "function") {
                    const next = queue.length > 0 ? queue.shift() : response;
                    // the real SuperAgent response carries both `status` and `statusCode`
                    callback(next.error, next.data, {
                        statusCode: next.statusCode,
                        status: next.statusCode,
                        text: next.text ?? "",
                    });
                }
            };
        },
    });
}

/**
 * Creates an Api class whose constructor returns a recording Proxy.
 *
 * @param {string} className The class name recorded in `calls`.
 * @returns {function(new): object}
 */
function createApiClass(className) {
    return class {
        constructor() {
            return createApi(className);
        }
    };
}

/**
 * Static configuration surface of the generated client. App.vue sets
 * `ApiClient.instance.basePath` and `ApiClient.instance.plugins` on it.
 */
export const ApiClient = {
    instance: {},
};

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
