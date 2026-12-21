import {beforeEach, describe, expect, it, vi} from "vitest";
import Service from "../../../src/pages/Service.vue";
import {flushPromises, mountWithGlobals} from "../../helpers.js";
import {calls, queueResponses, resetApiMock, respondApi} from "../../mocks/neucoreJsClient.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

const serviceData = {
    id: 5,
    name: "Service Five",
    configurationDatabase: {
        oneAccount: false,
        textTop: "",
        textAccount: "",
        textRegister: "",
        textPending: "",
        URLs: [],
        requiredGroups: [],
    },
    configurationFile: {
        showPassword: true,
        oneAccount: false,
        properties: ["username", "password", "email", "status"],
        actions: ["update-account", "reset-password"],
        types: ["service"],
    },
};

const serviceDataWithoutShowPassword = {
    ...serviceData,
    configurationFile: {...serviceData.configurationFile, showPassword: false},
};

const mainAccount = {
    characterId: 10,
    username: "main",
    password: "pw",
    email: "main@example.com",
    status: "Active",
};

const altAccount = {
    characterId: 11,
    username: "alt",
    password: "pw2",
    email: "alt@example.com",
    status: null,
};

const player = {
    id: 0,
    name: "",
    hasPassword: false,
    status: "",
    roles: [],
    characters: [
        {id: 10, name: "Main Char", main: true},
        {id: 11, name: "Alt Char", main: false},
    ],
    groups: [],
    managerGroups: [],
    managerApps: [],
};

function mountService(options = {}) {
    return mountWithGlobals(Service, {
        props: {route: ["Service", "5"]},
        store: {player},
        ...options,
    });
}

function collectMessages(emitter) {
    const messages = [];
    emitter.on("message", message => messages.push(message));
    return messages;
}

/**
 * Characterisation tests for the API call sites in src/pages/Service.vue:
 * getData()/getAccountData() (on mount, via ServiceApi.serviceGet and
 * serviceAccounts — the accounts are sorted with the main character first,
 * an empty main account is inserted when missing, a failed request marks
 * failedToLoadAccounts), register(), updateAccount() and
 * resetPassword() (ServiceApi.serviceRegister/serviceUpdateAccount/
 * serviceResetPassword, status-code specific messages, the 409 bodies are
 * parsed from the raw response text, a successful call reloads the
 * accounts).
 */
describe("Service.vue", () => {
    beforeEach(() => {
        resetApiMock();
    });

    describe("getData()/getAccountData() (on mount)", () => {
        it("loads the service and the accounts, main account first", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [altAccount, mainAccount], statusCode: 200},
            );
            const {wrapper} = mountService();
            await flushPromises();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["ServiceApi", "serviceGet"],
                ["ServiceApi", "serviceAccounts"],
            ]);
            expect(calls[0].args).toEqual([{id: 5}]);
            expect(calls[1].args).toEqual([{id: 5}]);
            expect(wrapper.vm.service).toEqual(serviceData);
            expect(wrapper.vm.accounts).toEqual([mainAccount, altAccount]);
        });

        it("inserts an empty main account when the main character has no account", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [altAccount], statusCode: 200},
            );
            const {wrapper} = mountService();
            await flushPromises();

            expect(wrapper.vm.accounts).toEqual([
                {characterId: 10, username: null, password: null, email: null, status: null},
                altAccount,
            ]);
        });

        it("keeps the service null and marks the accounts as failed when the requests fail", async () => {
            respondApi("Error", null, 404);
            const {wrapper, emitter} = mountService();
            await flushPromises();
            const messages = collectMessages(emitter);

            expect(calls.length).toBe(2);
            expect(wrapper.vm.service).toBeNull();
            expect(wrapper.vm.failedToLoadAccounts).toBe(true);
            expect(wrapper.vm.accounts).toEqual([]);
            expect(messages).toEqual([]);
        });
    });

    describe("account table accessible names", () => {
        it("uses the account card headings as table labels", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [mainAccount, altAccount], statusCode: 200},
            );
            const {wrapper} = mountService();
            await flushPromises();

            const headers = wrapper.findAll(".card-header");
            const tables = wrapper.findAll("table");
            expect(tables).toHaveLength(2);
            expect(tables.map(table => table.attributes("aria-labelledby"))).toEqual(
                headers.map(header => header.attributes("id"))
            );
            expect(headers[0].text()).toContain("Main Char");
            expect(headers[1].text()).toContain("Alt Char");
        });
    });

    describe("register()", () => {
        it("registers the account and reloads the accounts", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [], statusCode: 200},
                {error: null, data: {characterId: 10, password: "newpw"}, statusCode: 200},
                {error: null, data: [mainAccount, altAccount], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);

            wrapper.vm.formEmail = "main@example.com";
            await wrapper.vm.register();

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["ServiceApi", "serviceGet"],
                ["ServiceApi", "serviceAccounts"],
                ["ServiceApi", "serviceRegister"],
                ["ServiceApi", "serviceAccounts"],
            ]);
            expect(calls[2].args).toEqual([{id: 5, email: "main@example.com"}]);
            expect(messages).toEqual([{
                text: "Account successfully registered or initialized.",
                type: "success",
                timeout: 2500,
            }]);
            expect(wrapper.vm.registerSuccess).toBe(true);
            expect(wrapper.vm.newPassword).toEqual({10: "newpw"});
        });

        it("reports a 403 as 'Service not found or not authorized.'", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 403);

            wrapper.vm.formEmail = "main@example.com";
            await wrapper.vm.register();

            expect(calls.length).toBe(3); // no reload
            expect(wrapper.vm.registerButtonDisabled).toBe(false);
            expect(messages).toEqual([{
                text: "Service not found or not authorized.",
                type: "warning",
                timeout: null,
            }]);
        });

        it("reports the 409 body 'no_main'", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 409, JSON.stringify("no_main"));

            wrapper.vm.formEmail = "main@example.com";
            await wrapper.vm.register();

            expect(messages).toEqual([{
                text: "This account does not have a main character.",
                type: "warning",
                timeout: null,
            }]);
        });

        it("reports the 409 body 'already_registered'", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 409, JSON.stringify("already_registered"));

            wrapper.vm.formEmail = "main@example.com";
            await wrapper.vm.register();

            expect(messages).toEqual([{
                text: "There is already an account for this character.",
                type: "warning",
                timeout: null,
            }]);
        });

        it("reports unknown 409 bodies as-is", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 409, JSON.stringify("some_unknown_reason"));

            wrapper.vm.formEmail = "main@example.com";
            await wrapper.vm.register();

            expect(messages).toEqual([{text: "some_unknown_reason", type: "warning", timeout: null}]);
        });

        it("reports a 500 as 'Error. Please try again.'", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            wrapper.vm.formEmail = "main@example.com";
            await wrapper.vm.register();

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{
                text: "Error. Please try again.",
                type: "danger",
                timeout: null,
            }]);
        });
    });

    describe("updateAccount()", () => {
        it("updates the account and reloads the accounts", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
                {error: null, data: null, statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);

            await wrapper.vm.updateAccount(10);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["ServiceApi", "serviceGet"],
                ["ServiceApi", "serviceAccounts"],
                ["ServiceApi", "serviceUpdateAccount"],
                ["ServiceApi", "serviceAccounts"],
            ]);
            expect(calls[2].args).toEqual([{id: 5, characterId: 10}]);
            expect(messages).toEqual([{
                text: "Account successfully updated.",
                type: "success",
                timeout: 2500,
            }]);
        });

        it("reports the 409 body as a warning", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 409, JSON.stringify("second_account"));

            await wrapper.vm.updateAccount(10);

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{text: "second_account", type: "warning", timeout: null}]);
        });

        it("reports a 404 as 'Account not found.'", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 404);

            await wrapper.vm.updateAccount(10);

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{text: "Account not found.", type: "danger", timeout: null}]);
        });

        it("reports other errors as 'Error. Please try again.'", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.updateAccount(10);

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{
                text: "Error. Please try again.",
                type: "danger",
                timeout: null,
            }]);
        });
    });

    describe("resetPassword()", () => {
        it("resets the password and reloads the accounts (message only with showPassword)", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
                {error: null, data: "newpw", statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);

            await wrapper.vm.resetPassword(10);

            expect(calls.map(call => [call.className, call.method])).toEqual([
                ["ServiceApi", "serviceGet"],
                ["ServiceApi", "serviceAccounts"],
                ["ServiceApi", "serviceResetPassword"],
                ["ServiceApi", "serviceAccounts"],
            ]);
            expect(calls[2].args).toEqual([{id: 5, characterId: 10}]);
            expect(messages).toEqual([{
                text: "Password successfully changed.",
                type: "success",
                timeout: 2500,
            }]);
            expect(wrapper.vm.newPassword).toEqual({10: "newpw"});
        });

        it("stores the new password without a message when showPassword is off", async () => {
            queueResponses(
                {error: null, data: serviceDataWithoutShowPassword, statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
                {error: null, data: "newpw", statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);

            await wrapper.vm.resetPassword(10);

            expect(calls.length).toBe(4);
            expect(messages).toEqual([]);
            expect(wrapper.vm.newPassword).toEqual({10: "newpw"});
        });

        it("reports a 404 as 'Service or account not found.'", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 404);

            await wrapper.vm.resetPassword(10);

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{
                text: "Service or account not found.",
                type: "warning",
                timeout: null,
            }]);
        });

        it("reports a 500 as 'Error. Please try again.'", async () => {
            queueResponses(
                {error: null, data: serviceData, statusCode: 200},
                {error: null, data: [mainAccount], statusCode: 200},
            );
            const {wrapper, emitter} = mountService();
            const messages = collectMessages(emitter);
            respondApi("Error", null, 500);

            await wrapper.vm.resetPassword(10);

            expect(calls.length).toBe(3); // no reload
            expect(messages).toEqual([{
                text: "Error. Please try again.",
                type: "danger",
                timeout: null,
            }]);
        });
    });
});
