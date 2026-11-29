/**
 * Harness sanity check: happy-dom environment, component mounting, the store
 * provide and the emitter global property that main.js sets up for the app.
 */

import {describe, expect, it} from "vitest";
import {h, nextTick, ref} from "vue";
import {mountWithGlobals} from "../helpers.js";

describe("test harness", () => {
    it("mounts a component with the store provide and the emitter available", async () => {
        const component = {
            inject: ["store"],
            setup() {
                return {count: ref(0)};
            },
            methods: {
                ping() {
                    this.emitter.emit("test:ping");
                    this.count++;
                },
            },
            render() {
                return h("p", `${this.count}:${this.store.state.loadingCount}`);
            },
        };

        const {wrapper, store, emitter} = mountWithGlobals(component);
        const events = [];
        emitter.on("test:ping", () => events.push("ping"));

        expect(wrapper.find("p").text()).toBe("0:0");

        wrapper.vm.ping();
        await nextTick();

        expect(wrapper.find("p").text()).toBe("1:0");
        expect(events).toEqual(["ping"]);
        expect(store.state.player.id).toBe(0);
        expect(store.state.settings.repository).toBe("");
    });
});
