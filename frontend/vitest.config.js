import {fileURLToPath} from "node:url";

import vue from "@vitejs/plugin-vue";
import {defineConfig} from "vitest/config";

/**
 * Vitest configuration for the frontend tests (vitest.config.js takes
 * precedence over vite.config.js and is not merged with it).
 *
 * Deliberately standalone: the tests only need the Vue plugin and the
 * multiselect alias. The production config's env-file loading and the licence
 * plugin (which writes to web/dist) have no place in a test run. If an alias
 * that affects imported modules is added to vite.config.js, mirror it here.
 */
export default defineConfig({
    resolve: {
        alias: [
            {
                // See vite.config.js: use the ESM build of @suadelabs/vue3-multiselect
                // (the UMD build's core-js polyfills call new Function(), blocked by the CSP).
                find: /^@suadelabs\/vue3-multiselect$/,
                replacement: "@suadelabs/vue3-multiselect/dist/vue3-multiselect.esm.js",
            },
            // The real bootstrap bundle has DOM side effects on import (data-api
            // auto initialisation); the tests use a no-op double instead.
            {
                find: /^bootstrap$/,
                replacement: fileURLToPath(new URL("./tests/mocks/bootstrap.js", import.meta.url)),
            },
        ],
    },
    plugins: [vue()],
    test: {
        environment: "happy-dom",
        include: ["tests/**/*.{test,spec}.js"],
        coverage: {
            provider: "v8",
            include: ["src/**"],
        },
    },
});
