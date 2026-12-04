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
 * Clears the recorded calls and resets the configured response.
 */
export function resetApiMock() {
    calls.length = 0;
    response = {error: null, data: null, statusCode: 200, text: ""};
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
                    callback(response.error, response.data, {statusCode: response.statusCode, text: response.text});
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
