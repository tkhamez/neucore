import {beforeEach, describe, expect, it, vi} from "vitest";
import SystemSettingsMails from "../../../../src/pages/Administration/SystemSettings--Mails.vue";
import {flushPromises, mountWithGlobals} from "../../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../../mocks/neucoreJsClient.js"));

const mailSettings = {
    mail_invalid_token_alliances: "1",
    mail_invalid_token_corporations: "2",
    mail_missing_character_corporations: "3",
};

const trackedCorporationData = [{id: 9, name: "Tracked Corporation"}];
const allianceData = [{id: 1, name: "Alliance One"}];
const corporationOneData = [{id: 2, name: "Corporation Two"}];
const corporationTwoData = [{id: 3, name: "Corporation Three"}];

function mountMails(options = {}) {
    return mountWithGlobals(SystemSettingsMails, {
        global: {stubs: {Multiselect: true}},
        ...options,
    });
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

/**
 * Characterisation tests for the API call sites in
 * src/pages/Administration/SystemSettings--Mails.vue:
 * getTrackedCorporations() and readSettings() (on mount),
 * removeMailChar() (component event, no API call), and the test mail
 * methods sendInvalidTokenTestMail()/sendMissingCharacterTestMail(). The
 * <multiselect> components are stubbed; the search function
 * (Util.findCorporationsOrAlliancesDelayed) is not exercised here.
 */
describe("SystemSettings--Mails.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("on mount", () => {
        it("loads the tracked corporations and resolves the configured lists", async () => {
            queueResponses(
                {error: null, data: trackedCorporationData, statusCode: 200},
                {error: null, data: allianceData, statusCode: 200},
                {error: null, data: corporationOneData, statusCode: 200},
                {error: null, data: corporationTwoData, statusCode: 200},
            );
            const {wrapper} = mountMails({store: {settings: mailSettings}});
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["CorporationApi", "corporationAllTrackedCorporations"],
                ["AllianceApi", "userAllianceAlliances"],
                ["CorporationApi", "userCorporationCorporations"],
                ["CorporationApi", "userCorporationCorporations"],
            ]);
            expect(calls[1].args).toEqual([{requestBody: ["1"]}]);
            expect(calls[2].args).toEqual([{requestBody: ["2"]}]);
            expect(calls[3].args).toEqual([{requestBody: ["3"]}]);
            expect(wrapper.vm.trackingCorporations).toEqual(trackedCorporationData);
            expect(wrapper.vm.mailInvalidTokenAlliances).toEqual(allianceData);
            expect(wrapper.vm.mailInvalidTokenCorporations).toEqual(corporationOneData);
            expect(wrapper.vm.mailMissingCharacterCorporations).toEqual(corporationTwoData);
        });

        it("keeps the lists empty and stays silent when the requests fail", async () => {
            respondApi("Error", null, 403);
            const {wrapper, emitter} = mountMails({store: {settings: mailSettings}});
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(4);
            expect(wrapper.vm.trackingCorporations).toEqual([]);
            expect(wrapper.vm.mailInvalidTokenAlliances).toEqual([]);
            expect(wrapper.vm.mailInvalidTokenCorporations).toEqual([]);
            expect(wrapper.vm.mailMissingCharacterCorporations).toEqual([]);
            expect(messages).toEqual([]);
        });
    });

    describe("removeMailChar()", () => {
        it("clears the mail character and emits the change", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper} = mountMails();

            wrapper.vm.removeMailChar();

            expect(wrapper.vm.settings.mail_character).toBe("");
            expect(wrapper.emitted("changeSetting")).toEqual([["mail_character", ""]]);
            // only the tracked corporations call from mounted()
            expect(calls.length).toBe(1);
        });
    });

    describe("sendInvalidTokenTestMail()", () => {
        it("sends the test mail and reports success", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountMails();
            const messages = collectMessages(emitter);
            respondApi(null, "", 200);

            await wrapper.vm.sendInvalidTokenTestMail();
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["CorporationApi", "corporationAllTrackedCorporations"],
                ["SettingsApi", "sendInvalidTokenMail"],
            ]);
            expect(messages).toEqual([{
                text: '"Invalid ESI Token" Mail sent.',
                type: "success",
                timeout: 1500,
            }]);
        });

        it("reports the returned text as an error", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountMails();
            const messages = collectMessages(emitter);
            respondApi(null, "Could not send the mail", 200);

            await wrapper.vm.sendInvalidTokenTestMail();
            await flushPromises();

            expect(messages).toEqual([{
                text: "Could not send the mail",
                type: "danger",
                timeout: null,
            }]);
        });

        it("stays silent on error", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountMails();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 403);

            await wrapper.vm.sendInvalidTokenTestMail();
            await flushPromises();

            expect(calls.length).toBe(2);
            expect(messages).toEqual([]);
        });
    });

    describe("sendMissingCharacterTestMail()", () => {
        it("sends the test mail and reports success", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountMails();
            const messages = collectMessages(emitter);
            respondApi(null, "", 200);

            await wrapper.vm.sendMissingCharacterTestMail();
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["CorporationApi", "corporationAllTrackedCorporations"],
                ["SettingsApi", "sendMissingCharacterMail"],
            ]);
            expect(messages).toEqual([{
                text: '"Missing Character" Mail sent.',
                type: "success",
                timeout: 1500,
            }]);
        });

        it("reports the returned text as an error", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountMails();
            const messages = collectMessages(emitter);
            respondApi(null, "Could not send the mail", 200);

            await wrapper.vm.sendMissingCharacterTestMail();
            await flushPromises();

            expect(messages).toEqual([{
                text: "Could not send the mail",
                type: "danger",
                timeout: null,
            }]);
        });

        it("stays silent on error", async () => {
            respondApi(null, [], 200); // mount
            const {wrapper, emitter} = mountMails();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 403);

            await wrapper.vm.sendMissingCharacterTestMail();
            await flushPromises();

            expect(calls.length).toBe(2);
            expect(messages).toEqual([]);
        });
    });
});
