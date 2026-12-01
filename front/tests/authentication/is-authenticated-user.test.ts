import { describe, expect, it } from "vitest";
import {isAuthenticatedUser, isUserRole} from "@/features/authentication/utils/is-authenticated-user";
describe("isUserRole", () => {
    it.each([
        "student",
        "teacher",
        "education",
        "store_management",
        "site_admin",
        "support",
    ])("accepts the %s role", (role) => {
        expect(isUserRole(role)).toBe(true);
    });

    it.each([
        "admin",
        "super_admin",
        "unknown",
        "",
        null,
        undefined,
        1,
        {},
    ])("rejects an invalid role: %j", (role) => {
        expect(isUserRole(role)).toBe(false);
    });
});

describe("isAuthenticatedUser", () => {
    const validUser = {
        id: 1,
        name: "Test User",
        role: "student",
        status: "active",
    };

    it("accepts a valid authenticated user", () => {
        expect(isAuthenticatedUser(validUser)).toBe(true);
    });

    it("rejects an unknown role", () => {
        expect(
            isAuthenticatedUser({
                ...validUser,
                role: "unknown",
            }),
        ).toBe(false);
    });

    it("rejects a suspended user", () => {
        expect(
            isAuthenticatedUser({
                ...validUser,
                status: "suspended",
            }),
        ).toBe(false);
    });

    it.each([
        0,
        -1,
        1.5,
        "1",
        NaN,
        Infinity,
        Number.MAX_SAFE_INTEGER + 1,
    ])("rejects an invalid user id: %j", (id) => {
        expect(
            isAuthenticatedUser({
                ...validUser,
                id,
            }),
        ).toBe(false);
    });

    it("rejects an invalid user name", () => {
        expect(
            isAuthenticatedUser({
                ...validUser,
                name: 123,
            }),
        ).toBe(false);
    });

    it("rejects a user with missing properties", () => {
        expect(
            isAuthenticatedUser({
                id: 1,
                name: "Test User",
            }),
        ).toBe(false);
    });

    it.each([
        null,
        undefined,
        {},
        [],
        "invalid",
        123,
    ])("rejects an invalid response: %j", (value) => {
        expect(isAuthenticatedUser(value)).toBe(false);
    });

    it("accepts mobile-only students with a null name", () => {
        expect(
            isAuthenticatedUser({
                ...validUser,
                name: null,
            }),
        ).toBe(true);
    });

    it("rejects a missing name attribute", () => {
        expect(
            isAuthenticatedUser({
                id: 1,
                role: "student",
                status: "active",
            }),
        ).toBe(false);
    });
});
