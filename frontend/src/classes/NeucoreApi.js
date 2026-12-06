/**
 * Thin wrapper around the generated OpenAPI client (neucore-js-client).
 *
 * This module is the only place that knows about the generated client. All other code uses
 * callApi()/callApiWithResponse() with Promises: a fulfilled Promise means an HTTP 2xx
 * response (the generated client only resolves on 2xx), a rejected Promise means an HTTP
 * error or a network error. HTTP errors are normalised to an ApiError (see below).
 */
import {
    AllianceApi,
    AppApi,
    AuthApi,
    CharacterApi,
    Configuration,
    CorporationApi,
    ESIApi,
    FetchError,
    GroupApi,
    PlayerApi,
    PluginAdminApi,
    ResponseError,
    RoleApi,
    ServiceApi,
    SettingsApi,
    StatisticsApi,
    WatchlistApi
} from "neucore-js-client";

/**
 * The normalised error shape callApi()/callApiWithResponse() reject with for HTTP errors.
 *
 * @typedef {Object} ApiError
 * @property {string} message The server status text, e.g. "Bad Request".
 * @property {number} [status] The HTTP status code (missing on network errors).
 * @property {{status: number, statusCode: number, text: string}} [response] The HTTP error
 *   response in the shape the unified handlers expect (missing on network errors).
 * @property {unknown} [cause] For HTTP errors: an Error whose .message is the server status
 *   text, so components can display it; its .cause is the original client error. For
 *   network errors: the original fetch error (e.g. "Failed to fetch").
 */

/**
 * @returns {string} The backend host: the VITE_BACKEND_HOST environment variable or the
 *                   current origin (the port is omitted for the default ports 80 and 443).
 */
function resolveBackendHost() {
    if (import.meta.env.VITE_BACKEND_HOST) {
        return import.meta.env.VITE_BACKEND_HOST;
    }
    const winLocation = window.location;
    let port = '';
    if (winLocation.port !== '' && `${winLocation.port}` !== '80' && `${winLocation.port}` !== '443') {
        port = `:${winLocation.port}`;
    }
    return `${winLocation.protocol}//${winLocation.hostname}${port}`;
}

/**
 * The backend host, resolved once at module load time. App.vue stores it in
 * Data.envVars.backendHost for the places that build full URLs (login links etc.).
 */
export const backendHost = resolveBackendHost();

let csrfToken = '';

/**
 * Sets the CSRF token that is sent as X-CSRF-Token header with all mutating requests.
 *
 * @param {string} token
 */
export function setCsrfToken(token) {
    csrfToken = token;
}

/**
 * The app helper (src/classes/Helper.js) - structural type for what this module uses.
 *
 * @typedef {{ajaxLoading: (status: boolean) => void}} HelperLike
 */

/**
 * @type {HelperLike|null}
 */
let helper = null;

/**
 * Makes the app helper available, used for the global ajax loading indicator.
 *
 * @param {HelperLike} h
 */
export function setHelper(h) {
    helper = h;
}

const configuration = new Configuration({
    basePath: `${backendHost}/api`,
    credentials: 'include',
    apiKey: () => csrfToken,
    middleware: [
        {
            pre: async () => {
                helper?.ajaxLoading(true);
            },
            post: async () => {
                helper?.ajaxLoading(false);
            },
            onError: async () => {
                helper?.ajaxLoading(false);
            }
        }
    ]
});

/**
 * Shared instances of the generated API classes. One instance per class at module level is
 * sufficient (the instances are stateless apart from the shared configuration).
 *
 * The generated methods use `this.configuration` internally, so call sites must pass them
 * bound: `apis.group.userGroupManagers.bind(apis.group)`.
 */
export const apis = {
    alliance: new AllianceApi(configuration),
    app: new AppApi(configuration),
    auth: new AuthApi(configuration),
    character: new CharacterApi(configuration),
    corporation: new CorporationApi(configuration),
    esi: new ESIApi(configuration),
    group: new GroupApi(configuration),
    player: new PlayerApi(configuration),
    pluginAdmin: new PluginAdminApi(configuration),
    role: new RoleApi(configuration),
    service: new ServiceApi(configuration),
    settings: new SettingsApi(configuration),
    statistics: new StatisticsApi(configuration),
    watchlist: new WatchlistApi(configuration)
};

/**
 * Normalises the errors thrown by the generated client to the ApiError shape.
 *
 * @param {unknown} error
 * @returns {Promise<ApiError>}
 */
async function normaliseError(error) {
    if (error instanceof ResponseError) {
        const response = error.response;
        /** @type {ApiError} */
        const err = new Error(response.statusText);
        err.status = response.status;
        // The server status text (e.g. "Bad Request") as an Error, so components can
        // display err.cause.message; the original client error is kept as its cause.
        err.cause = new Error(response.statusText, {cause: error});
        err.response = {
            status: response.status,
            statusCode: response.status,
            text: await response.text()
        };
        return err;
    }
    if (error instanceof FetchError) {
        // network failure: keep the original error (e.g. "Failed to fetch") as the cause
        /** @type {ApiError} */
        const err = new Error(error.cause.message);
        err.cause = error.cause;
        return err;
    }
    console.error("callApi: wrapped function threw (missing .bind?):", error);
    /** @type {ApiError} */
    return error;
}

/**
 * Calls a generated API method and returns a Promise.
 *
 * @param {function} fn Bound method of one of the `apis` instances.
 * @param {...*} params Method arguments (a single object with the request parameters).
 * @returns {Promise<*>} Resolves with the response data (an HTTP 2xx response), rejects
 *                       with the ApiError described above. If fn itself throws (e.g. a
 *                       method passed without .bind()), the exception is logged to the
 *                       console and rejected as-is, so callers fall back to their generic
 *                       error handling while the console shows the cause.
 */
export async function callApi(fn, ...params) {
    try {
        return await fn(...params);
    } catch (error) {
        throw await normaliseError(error);
    }
}

/**
 * Calls a generated API method (its "Raw" variant) and returns a Promise.
 *
 * Like callApi(), but resolves with both the response data and a normalised response
 * object ({data, response} with .status/.statusCode/.text on the latter). Call sites that
 * branch on the HTTP status of a successful response or read the raw response body (e.g.
 * the JSON-encoded ESI envelope) use this variant: on failure the rejected ApiError
 * carries the same response object in its .response property, so both paths can branch on
 * the identical shape.
 *
 * @param {function} fn Bound "Raw" method of one of the `apis` instances, e.g.
 *                      apis.esi.requestGetRaw.bind(apis.esi).
 * @param {...*} params Method arguments (a single object with the request parameters).
 * @returns {Promise<{data: *, response: {status: number, statusCode: number, text: string}}>}
 */
export async function callApiWithResponse(fn, ...params) {
    try {
        const apiResponse = await fn(...params);
        const data = await apiResponse.value();
        return {
            data,
            response: {
                status: apiResponse.raw.status,
                statusCode: apiResponse.raw.status,
                text: typeof data === 'string' ? data : JSON.stringify(data)
            }
        };
    } catch (error) {
        throw await normaliseError(error);
    }
}
