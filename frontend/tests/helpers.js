/**
 * Helpers shared by the frontend tests.
 */

import {reactive, readonly} from "vue";
import {createNanoEvents} from "nanoevents";
import {mount} from "@vue/test-utils";

/**
 * Creates a minimal test store mirroring the structure of src/store.js
 * (components use the injected store as `store.state.<section>`; the state
 * is exposed readonly and can only be modified via the setter methods).
 *
 * @param {object} [stateOverrides] Optional section overrides for the state.
 * @returns {object} The store object to provide as `store`.
 */
export function createTestStore(stateOverrides = {}) {
    const state = reactive({
        player: {
            id: 0,
            name: "",
            hasPassword: false,
            status: "",
            roles: [],
            characters: [],
            groups: [],
            managerGroups: [],
            managerApps: [],
        },
        settings: {
            esiHost: "",
            esiCompatibilityDate: "",
            repository: "",
            customization_document_title: "",
            customization_website: "",
            customization_nav_title: "",
        },
        loadingCount: 0,
        ...stateOverrides,
    });
    return {
        state: readonly(state),
        setPlayer(player) {
            state.player = player;
        },
        setSettings(settings) {
            state.settings = settings;
        },
        increaseLoadingCount() {
            state.loadingCount++;
        },
        decreaseLoadingCount() {
            state.loadingCount--;
        },
    };
}

/**
 * Resolves once all pending Promises have settled. The API adapter
 * (src/classes/NeucoreApi.js) resolves responses through microtasks, so tests
 * need this after a mount or an async method call before asserting on data
 * that an API response sets.
 *
 * @returns {Promise<void>}
 */
export function flushPromises() {
    return new Promise(resolve => {
        setTimeout(resolve, 0);
    });
}

/**
 * Like flushPromises(), but only awaits microtasks. Use in tests with fake
 * timers, where setTimeout() never fires: the API adapter's promise chains
 * settle within a handful of microtasks.
 *
 * @returns {Promise<void>}
 */
export async function flushMicrotasks() {
    for (let i = 0; i < 10; i++) {
        await Promise.resolve();
    }
}

/**
 * Mounts a component with the same global setup that main.js applies to the
 * app: the `store` provide and the `emitter`/`globalStore` global properties.
 *
 * @param {object} component The component definition to mount.
 * @param {object} [options] Options for VTU's mount(). The optional `store`
 *   property is consumed by this helper (state overrides for createTestStore)
 *   and is not passed to mount().
 * @returns {{wrapper: object, store: object, emitter: object}} The wrapper and
 *   the store/emitter instances created for this mount, for assertions.
 */
export function mountWithGlobals(component, options = {}) {
    const {store: stateOverrides, global, ...mountOptions} = options;
    const store = createTestStore(stateOverrides);
    const emitter = createNanoEvents();
    const globalOptions = global || {};
    const wrapper = mount(component, {
        ...mountOptions,
        global: {
            ...globalOptions,
            provide: {store, ...(globalOptions.provide || {})},
            config: {
                ...(globalOptions.config || {}),
                globalProperties: {
                    emitter,
                    globalStore: store,
                    ...((globalOptions.config || {}).globalProperties || {}),
                },
            },
        },
    });
    return {wrapper, store, emitter};
}
