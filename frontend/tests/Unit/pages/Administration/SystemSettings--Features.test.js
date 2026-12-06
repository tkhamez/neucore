import {beforeEach, describe, expect, it, vi} from "vitest";
import SystemSettingsFeatures from "../../../../src/pages/Administration/SystemSettings--Features.vue";
import {flushPromises, mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const allianceData = [
    {id: 1, name: "Alliance One"},
    {id: 2, name: "Alliance Two"},
];

const corporationData = [
    {id: 3, name: "Corporation Three"},
];

function mountFeatures(options = {}) {
    return mountWithGlobals(SystemSettingsFeatures, {
        global: {stubs: {Multiselect: true}},
        ...options,
    });
}

/**
 * Characterisation tests for the API call sites in
 * src/pages/Administration/SystemSettings--Features.vue: readSettings()
 * (on mount), which resolves the configured deactivation alliances and
 * corporations via AllianceApi/CorporationApi. The <multiselect> components
 * are stubbed; the search function (Util.findCorporationsOrAlliancesDelayed)
 * is not exercised here.
 */
describe("SystemSettings--Features.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    it("resolves the configured alliances and corporations on mount", async () => {
        queueResponses(
            {error: null, data: allianceData, statusCode: 200},
            {error: null, data: corporationData, statusCode: 200},
        );
        const {wrapper} = mountFeatures({
            store: {settings: {
                account_deactivation_alliances: "1,2",
                account_deactivation_corporations: "3",
            }},
        });
        await flushPromises();

        expect(calls.map(call => [call.className, call.method])).toEqual([
            ["AllianceApi", "userAllianceAlliances"],
            ["CorporationApi", "userCorporationCorporations"],
        ]);
        expect(calls[0].args).toEqual([{requestBody: ["1", "2"]}]);
        expect(calls[1].args).toEqual([{requestBody: ["3"]}]);
        expect(wrapper.vm.accountDeactivationAlliances).toEqual(allianceData);
        expect(wrapper.vm.accountDeactivationCorporations).toEqual(corporationData);
        // the mount-time and load-time changes do not emit a setting change
        // (the watchers only react after the second change)
        expect(wrapper.emitted("changeSetting")).toBeUndefined();
    });

    it("does not call the API when no deactivation lists are configured", async () => {
        const {wrapper} = mountFeatures();

        expect(calls.length).toBe(0);
        expect(wrapper.vm.accountDeactivationAlliances).toEqual([]);
        expect(wrapper.vm.accountDeactivationCorporations).toEqual([]);
    });

    it("keeps the lists empty and stays silent when the requests fail", async () => {
        respondApi("Error", null, 403);
        const {wrapper} = mountFeatures({
            store: {settings: {
                account_deactivation_alliances: "1,2",
                account_deactivation_corporations: "3",
            }},
        });

        expect(calls.length).toBe(2);
        expect(wrapper.vm.accountDeactivationAlliances).toEqual([]);
        expect(wrapper.vm.accountDeactivationCorporations).toEqual([]);
    });
});
