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
 * The mock level stays valid after the NeucoreApi adapter is introduced,
 * because the adapter imports "neucore-js-client" as well (see
 * REFACTOR-ENTITY-RELATION-EDIT.md, Part 0).
 */

/**
 * @type {{className: string, method: string, args: *}[]}
 */
export const calls = [];

let response = {error: null, data: null, statusCode: 200};

/**
 * Clears the recorded calls and resets the configured response.
 */
export function resetApiMock() {
    calls.length = 0;
    response = {error: null, data: null, statusCode: 200};
}

/**
 * Configures what the callback of the next API call receives.
 *
 * @param {string|null} error Error message (truthy for non-2xx responses).
 * @param {*} data Response data (null for error responses).
 * @param {number} statusCode HTTP status code.
 */
export function respondApi(error, data, statusCode) {
    response = {error, data, statusCode};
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
                    callback(response.error, response.data, {statusCode: response.statusCode});
                }
            };
        },
    });
}

class AllianceApi {
    constructor() {
        return createApi("AllianceApi");
    }
}

class CorporationApi {
    constructor() {
        return createApi("CorporationApi");
    }
}

export {AllianceApi, CorporationApi};
