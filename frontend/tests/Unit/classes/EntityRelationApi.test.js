import {describe, expect, it, vi} from "vitest";
import Data from "../../../src/classes/Data.js";
import {RELATION_MUTATION, TABLE_CONTENT, toRoleObjects} from "../../../src/classes/EntityRelationApi.js";

vi.mock("neucore-js-client", async () => import("../../mocks/neucoreJsClient.js"));

/**
 * Integrity tests for the EntityRelationEdit mapping tables: the key sets pin the
 * documented (type, contentType) coverage, and the entry shapes keep the tables usable
 * without the component (method per entry, documented parameter sources, the 400 warning
 * only for the three documented add actions).
 */

describe("EntityRelationApi.toRoleObjects()", () => {
    it("converts role names to {id, name} objects and drops the app role", () => {
        expect(toRoleObjects(["app", "tracking", "mcp"])).toEqual([
            {id: "tracking", name: "tracking"},
            {id: "mcp", name: "mcp"}
        ]);
        expect(toRoleObjects([])).toEqual([]);
    });
});

describe("EntityRelationApi.TABLE_CONTENT", () => {
    const EXPECTED_KEYS = [
        "App|accessGroups",
        "App|corporations",
        "App|eveLogins",
        "App|groups",
        "App|managers",
        "App|roles",
        "Corporation|groups",
        "Group|alliances",
        "Group|corporations",
        "Group|forbiddenGroups",
        "Group|managers",
        "Group|requiredGroups",
        "Player|groups",
        "Role",
        "WatchlistAllowlist|alliances",
        "WatchlistAllowlist|corporations",
        "WatchlistKicklist|alliances",
        "WatchlistKicklist|corporations",
        "Watchlist|alliances",
        "Watchlist|corporations",
        "Watchlist|groups",
        "Watchlist|groupsManage"
    ];

    it("has exactly the documented keys", () => {
        expect(Object.keys(TABLE_CONTENT).sort()).toEqual(EXPECTED_KEYS);
    });

    it("holds a bound method per entry and only documented options", () => {
        for (const [key, entry] of Object.entries(TABLE_CONTENT)) {
            expect(entry.method, key).toBeTypeOf("function");
            const hasTransform = entry.transform === undefined || typeof entry.transform === "function";
            expect(hasTransform, key).toBe(true);
            const hasParam = entry.param === undefined || entry.param === "typeName";
            expect(hasParam, key).toBe(true);
        }
    });

    it("uses the typeName parameter only for the Role fallback", () => {
        expect(TABLE_CONTENT.Role.param).toBe("typeName");
        for (const [key, entry] of Object.entries(TABLE_CONTENT)) {
            if (key !== "Role") {
                expect(entry.param, key).toBeUndefined();
            }
        }
    });

    it("transforms only the App show-based tables", () => {
        for (const [key, entry] of Object.entries(TABLE_CONTENT)) {
            const expectsTransform = ["App|groups", "App|roles", "App|eveLogins", "App|corporations",
                "App|accessGroups"].includes(key);
            expect(entry.transform !== undefined, key).toBe(expectsTransform);
        }
    });
});

describe("EntityRelationApi.RELATION_MUTATION", () => {
    const EXPECTED_KEYS = [
        "App|accessGroups",
        "App|corporations",
        "App|eveLogins",
        "App|groups",
        "App|managers",
        "App|roles",
        "Corporation",
        "Group|alliances",
        "Group|corporations",
        "Group|forbiddenGroups",
        "Group|managers",
        "Group|requiredGroups",
        "Player",
        "Role",
        "WatchlistAllowlist|alliances",
        "WatchlistAllowlist|corporations",
        "WatchlistKicklist|alliances",
        "WatchlistKicklist|corporations",
        "Watchlist|alliances",
        "Watchlist|corporations",
        "Watchlist|groups",
        "Watchlist|groupsManage"
    ];

    it("has exactly the documented keys", () => {
        expect(Object.keys(RELATION_MUTATION).sort()).toEqual(EXPECTED_KEYS);
    });

    it("holds a bound method and documented parameter sources per action", () => {
        for (const [key, rel] of Object.entries(RELATION_MUTATION)) {
            for (const action of ["add", "remove"]) {
                const call = rel[action];
                expect(call.method, `${key} ${action}`).toBeTypeOf("function");
                expect(Object.keys(call.params).length, `${key} ${action}`).toBeGreaterThan(0);
                for (const [param, source] of Object.entries(call.params)) {
                    const allowed = ["typeId", "typeName", "id"];
                    expect(allowed, `${key} ${action} ${param}`).toContain(source);
                }
            }
        }
    });

    it("shows the 400 warning only for the three documented add actions", () => {
        const with400 = [];
        for (const [key, rel] of Object.entries(RELATION_MUTATION)) {
            for (const action of ["add", "remove"]) {
                if (rel[action].on400) {
                    with400.push(`${key}:${action}`);
                }
            }
        }
        expect(with400.sort()).toEqual(["App|managers:add", "Group|managers:add", "Player:add"]);
        expect(RELATION_MUTATION["App|managers"].add.on400).toBe(Data.messages.errorRoleRequiredGroup);
        expect(RELATION_MUTATION["Group|managers"].add.on400).toBe(Data.messages.errorRoleRequiredGroup);
        expect(RELATION_MUTATION.Player.add.on400).toBe(Data.messages.errorRequiredForbiddenGroup);
    });
});
