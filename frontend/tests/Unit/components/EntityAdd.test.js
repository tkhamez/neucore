import {beforeEach, describe, expect, it, vi} from "vitest";
import {nextTick} from "vue";
import EntityAdd from "../../../src/components/EntityAdd.vue";
import {mountWithGlobals} from "../../helpers.js";
import {calls, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

function mountEntityAdd() {
    return mountWithGlobals(EntityAdd, {
        global: {
            stubs: {Multiselect: true},
        },
    });
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

/**
 * Characterisation tests for addAlliCorp() in src/components/EntityAdd.vue.
 *
 * They pin down the current behaviour of the dynamic API dispatch
 * (`api[method].apply(…)`): which method of which API class
 * is called with which argument, and how each callback outcome (200, 404,
 * 409, other failure) is handled.
 */
describe("EntityAdd addAlliCorp", () => {
    beforeEach(() => {
        resetApiMock();
    });

    it("calls CorporationApi.userCorporationAdd with the selected id", async () => {
        const {wrapper} = mountEntityAdd();
        respondApi(null, {ticker: "ABC", name: "Corporation"}, 200);
        wrapper.vm.addType = "Corporation";
        wrapper.vm.addAlliCorpModal = {hide: vi.fn()};
        wrapper.vm.searchSelected = {id: 12345};
        await nextTick();

        expect(calls).toEqual([{
            className: "CorporationApi",
            method: "userCorporationAdd",
            args: [12345, expect.any(Function)],
        }]);
    });

    it("calls AllianceApi.add with the selected id", async () => {
        const {wrapper} = mountEntityAdd();
        respondApi(null, {ticker: "XYZ", name: "Alliance"}, 200);
        wrapper.vm.addType = "Alliance";
        wrapper.vm.addAlliCorpModal = {hide: vi.fn()};
        wrapper.vm.searchSelected = {id: 6789};
        await nextTick();

        expect(calls).toEqual([{
            className: "AllianceApi",
            method: "add",
            args: [6789, expect.any(Function)],
        }]);
    });

    it("does not call the API for an unknown addType", async () => {
        const {wrapper} = mountEntityAdd();
        wrapper.vm.addType = "Unknown";
        wrapper.vm.searchSelected = {id: 1};
        await nextTick();

        expect(calls).toEqual([]);
    });

    it("does not call the API when the selection is cleared", async () => {
        const {wrapper} = mountEntityAdd();
        respondApi(null, {ticker: "ABC", name: "Corporation"}, 200);
        wrapper.vm.addType = "Corporation";
        wrapper.vm.addAlliCorpModal = {hide: vi.fn()};
        wrapper.vm.searchSelected = {id: 1};
        await nextTick();
        wrapper.vm.searchSelected = null;
        await nextTick();

        expect(calls).toHaveLength(1);
    });

    it("hides the modal, shows a success message and emits success on 200", async () => {
        const {wrapper, emitter} = mountEntityAdd();
        const messages = collectMessages(emitter);
        respondApi(null, {ticker: "ABC", name: "Corporation Name"}, 200);
        wrapper.vm.addType = "Corporation";
        wrapper.vm.addAlliCorpModal = {hide: vi.fn()};
        wrapper.vm.searchSelected = {id: 12345};
        await nextTick();

        expect(wrapper.vm.addAlliCorpModal.hide).toHaveBeenCalledOnce();
        expect(messages).toEqual([
            {text: 'Corporation "[ABC] Corporation Name" added.', type: "success", timeout: 1500},
        ]);
        expect(wrapper.emitted("success")).toHaveLength(1);
    });

    it("warns that the entity already exists on 409", async () => {
        const {wrapper, emitter} = mountEntityAdd();
        const messages = collectMessages(emitter);
        respondApi("Conflict", null, 409);
        wrapper.vm.addType = "Alliance";
        wrapper.vm.addAlliCorpModal = {hide: vi.fn()};
        wrapper.vm.searchSelected = {id: 6789};
        await nextTick();

        expect(messages).toEqual([{text: "Alliance already exist.", type: "warning", timeout: null}]);
        expect(wrapper.vm.addAlliCorpModal.hide).not.toHaveBeenCalled();
        expect(wrapper.emitted("success")).toBeUndefined();
    });

    it("shows a not-found error message on 404", async () => {
        const {wrapper, emitter} = mountEntityAdd();
        const messages = collectMessages(emitter);
        respondApi("Not Found", null, 404);
        wrapper.vm.addType = "Corporation";
        wrapper.vm.addAlliCorpModal = {hide: vi.fn()};
        wrapper.vm.searchSelected = {id: 12345};
        await nextTick();

        expect(messages).toEqual([{text: "Corporation not found.", type: "danger", timeout: null}]);
        expect(wrapper.vm.addAlliCorpModal.hide).not.toHaveBeenCalled();
        expect(wrapper.emitted("success")).toBeUndefined();
    });

    it("shows a generic error message on other failures", async () => {
        const {wrapper, emitter} = mountEntityAdd();
        const messages = collectMessages(emitter);
        respondApi("Internal Server Error", null, 500);
        wrapper.vm.addType = "Corporation";
        wrapper.vm.addAlliCorpModal = {hide: vi.fn()};
        wrapper.vm.searchSelected = {id: 12345};
        await nextTick();

        expect(messages).toEqual([{text: "Error adding Corporation.", type: "danger", timeout: null}]);
        expect(wrapper.vm.addAlliCorpModal.hide).not.toHaveBeenCalled();
        expect(wrapper.emitted("success")).toBeUndefined();
    });
});
