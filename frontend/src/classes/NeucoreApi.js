/**
 * Thin wrapper around the generated OpenAPI client.
 *
 * This module is the only place that knows about the generated client and its
 * callback protocol. All other code uses callApi() with Promises.
 */
import {
    AllianceApi, AppApi, CorporationApi, GroupApi, PlayerApi, RoleApi, SettingsApi, WatchlistApi
} from "neucore-js-client";

/**
 * Shared instances of the generated API classes. The instances are stateless
 * (they only hold a reference to the shared ApiClient), so one instance per
 * class at module level is sufficient.
 *
 * The generated methods use `this.apiClient` internally, so call sites must
 * pass them bound: `apis.corporation.userCorporationAdd.bind(apis.corporation)`.
 */
export const apis = {
    alliance: new AllianceApi(),
    app: new AppApi(),
    corporation: new CorporationApi(),
    group: new GroupApi(),
    player: new PlayerApi(),
    role: new RoleApi(),
    settings: new SettingsApi(),
    watchlist: new WatchlistApi(),
};

/**
 * Calls a generated API method (callback style) and returns a Promise.
 *
 * @param {function} fn Bound method of one of the `apis` instances.
 * @param {...*} params Method arguments (the callback is appended internally).
 * @returns {Promise<*>} Resolves with the response data, rejects with an Error
 *                       whose `.status` property holds the HTTP status code.
 *                       If fn itself throws (e.g. a method passed without
 *                       .bind()), the exception is logged to the console and
 *                       rejected as-is, so callers fall back to their generic
 *                       error handling while the console shows the cause.
 */
export function callApi(fn, ...params) {
    return new Promise((resolve, reject) => {
        try {
            fn(...params, (error, data, response) => {
                if (error) {
                    const err = new Error(error);
                    err.status = response ? response.statusCode : undefined;
                    reject(err);
                    return;
                }
                resolve(data);
            });
        } catch (error) {
            console.error("callApi: wrapped function threw (missing .bind?):", error);
            reject(error);
        }
    });
}
