import {beforeEach, describe, expect, it, vi} from "vitest";
import EntityEdit from "../../../src/components/EntityEdit.vue";
import {mountWithGlobals} from "../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

function mountEntityEdit(options = {}) {
    return mountWithGlobals(EntityEdit, options);
}

function collectEvents(emitter, event) {
    const events = [];
    emitter.on(event, () => events.push(event));
    return events;
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

/**
 * Characterisation tests for the API call sites in
 * src/components/EntityEdit.vue: setVisibility() (GroupApi.setVisibility —
 * success emits "Visibility saved." plus the settingsChange/playerChange
 * emitter events and the groupChange component event, error reports
 * "Error saving visibility.") and toggleGroupCheckbox() (GroupApi
 * userGroupSetAutoAccept / userGroupSetIsDefault with 'on'/'off' values —
 * success reports "<name> saved." plus the groupChange event, error reports
 * "Error saving <name>.")
 */
describe("components/EntityEdit.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("setVisibility()", () => {
        it("saves the visibility and notifies about the change", async () => {
            const {wrapper, emitter} = mountEntityEdit();
            const settingsChanges = collectEvents(emitter, "settingsChange");
            const playerChanges = collectEvents(emitter, "playerChange");
            const messages = collectMessages(emitter);
            respondApi(null, null, 200);

            wrapper.vm.item = {id: 4, name: "Group Four"};
            wrapper.vm.groupVisibility = "private";
            await wrapper.vm.setVisibility();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "setVisibility"],
            ]);
            expect(calls[0].args).toEqual([4, "private", expect.any(Function)]);
            expect(messages).toEqual([{text: "Visibility saved.", type: "success", timeout: 1500}]);
            expect(settingsChanges).toEqual(["settingsChange"]);
            expect(playerChanges).toEqual(["playerChange"]);
            expect(wrapper.emitted("groupChange")).toHaveLength(1);
        });

        it("reports an error and does not notify about the change", async () => {
            const {wrapper, emitter} = mountEntityEdit();
            const messages = collectMessages(emitter);
            const settingsChanges = collectEvents(emitter, "settingsChange");
            const playerChanges = collectEvents(emitter, "playerChange");
            respondApi("Error", null, 500);

            wrapper.vm.item = {id: 4, name: "Group Four"};
            wrapper.vm.groupVisibility = "private";
            await wrapper.vm.setVisibility();

            expect(calls.length).toBe(1);
            expect(messages).toEqual([{text: "Error saving visibility.", type: "danger", timeout: null}]);
            expect(settingsChanges).toEqual([]);
            expect(playerChanges).toEqual([]);
            expect(wrapper.emitted("groupChange")).toBeUndefined();
        });
    });

    describe("toggleGroupCheckbox()", () => {
        it("toggles the auto-accept flag and reports success", async () => {
            const {wrapper, emitter} = mountEntityEdit();
            const messages = collectMessages(emitter);
            respondApi(null, null, 200);

            wrapper.vm.item = {id: 4, name: "Group Four"};
            wrapper.vm.groupAutoAccept = false;
            await wrapper.vm.toggleGroupCheckbox("auto-accept");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupSetAutoAccept"],
            ]);
            expect(calls[0].args).toEqual([4, "off", expect.any(Function)]);
            expect(messages).toEqual([{text: "auto-accept saved.", type: "success", timeout: 1500}]);
            expect(wrapper.emitted("groupChange")).toHaveLength(1);
        });

        it("toggles the is-default flag and reports an error", async () => {
            const {wrapper, emitter} = mountEntityEdit();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            wrapper.vm.item = {id: 4, name: "Group Four"};
            wrapper.vm.groupIsDefault = true;
            await wrapper.vm.toggleGroupCheckbox("is-default");

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["GroupApi", "userGroupSetIsDefault"],
            ]);
            expect(calls[0].args).toEqual([4, "on", expect.any(Function)]);
            expect(messages).toEqual([{text: "Error saving is-default.", type: "danger", timeout: null}]);
            expect(wrapper.emitted("groupChange")).toBeUndefined();
        });

        it("ignores unknown checkbox names", () => {
            const {wrapper, emitter} = mountEntityEdit();
            const messages = collectMessages(emitter);

            wrapper.vm.item = {id: 4, name: "Group Four"};
            wrapper.vm.toggleGroupCheckbox("bogus");

            expect(calls.length).toBe(0);
            expect(messages).toEqual([]);
            expect(wrapper.emitted("groupChange")).toBeUndefined();
        });
    });
});
