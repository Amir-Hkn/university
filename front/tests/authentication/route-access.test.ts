import { describe, expect, it } from "vitest";
import {USER_ROLES} from "@/features/authentication/constants/authentication.constants";
import {getDashboardRoute} from "@/features/authentication/config/authentication-routes";
import {getRoutePolicy, resolveRouteAccess} from "@/features/authentication/utils/route-access";
import type {AuthenticationSession, UserRole} from "@/features/authentication/types/authentication.types";

const roles = Object.values(USER_ROLES);

const expectedDashboards = {
    student: "/dashboard/student",
    teacher: "/dashboard/teacher",
    education: "/dashboard/education",
    store_management: "/dashboard/store-management",
    site_admin: "/dashboard/admin",
    support: "/dashboard/support",
} satisfies Record<UserRole, string>;

const guestSession: AuthenticationSession = {
    status: "unauthenticated",
    user: null,
};

const forbiddenSession: AuthenticationSession = {
    status: "forbidden",
    user: null,
};

function createAuthenticatedSession(
    role: UserRole,
): AuthenticationSession {
    return {
        status: "authenticated",
        user: {
            id: 1,
            name: "Test User",
            role,
            status: "active",
        },
    };
}

describe("getDashboardRoute", () => {
    it.each(roles)(
        "returns the dashboard for %s",
        (role) => {
            expect(
                getDashboardRoute(role),
            ).toBe(expectedDashboards[role]);
        },
    );
});

describe("getRoutePolicy", () => {
    it.each([
        "/",
        "/about",
        "/store",
        "/articles",
        "/access-denied",
        "/dashboarding",
        "/login-help",
    ])("recognizes public routes: %s", (path) => {
        expect(getRoutePolicy(path)).toEqual({
            kind: "public",
        });
    });

    it.each([
        "/login",
        "/login/",
    ])("recognizes guest-only routes: %s", (path) => {
        expect(getRoutePolicy(path)).toEqual({
            kind: "guest-only",
        });
    });

    it.each([
        "/dashboard",
        "/dashboard/",
    ])("recognizes dashboard entry: %s", (path) => {
        expect(getRoutePolicy(path)).toEqual({
            kind: "dashboard-entry",
        });
    });

    it.each(roles)(
        "recognizes the dashboard route for %s",
        (role) => {
            expect(
                getRoutePolicy(expectedDashboards[role]),
            ).toEqual({
                kind: "role-based",
                role,
            });
        },
    );

    it.each(roles)(
        "recognizes nested dashboard routes for %s",
        (role) => {
            expect(
                getRoutePolicy(
                    `${expectedDashboards[role]}/profile`,
                ),
            ).toEqual({
                kind: "role-based",
                role,
            });
        },
    );

    it.each([
        "/dashboard/unknown",
        "/dashboard/student-admin",
        "/dashboard/student123",
        "/dashboard/settings",
        "/dashboard/reports",
    ])("recognizes unregistered protected routes: %s", (path) => {
        expect(getRoutePolicy(path)).toEqual({
            kind: "unregistered-protected",
        });
    });
});

describe("resolveRouteAccess — public routes", () => {
    it.each([
        guestSession,
        forbiddenSession,
        createAuthenticatedSession("student"),
    ])("allows public routes for $status", (session) => {
        expect(
            resolveRouteAccess("/", session),
        ).toEqual({
            action: "allow",
        });
    });

    it("keeps the access denied page accessible", () => {
        expect(
            resolveRouteAccess(
                "/access-denied",
                forbiddenSession,
            ),
        ).toEqual({
            action: "allow",
        });
    });
});

describe("resolveRouteAccess — guest users", () => {
    it("allows guests to access login", () => {
        expect(
            resolveRouteAccess("/login", guestSession),
        ).toEqual({
            action: "allow",
        });
    });

    it.each([
        "/dashboard",
        "/dashboard/student",
        "/dashboard/teacher",
        "/dashboard/education",
        "/dashboard/store-management",
        "/dashboard/admin",
        "/dashboard/support",
        "/dashboard/student/profile",
        "/dashboard/unknown",
    ])("redirects guests to login from %s", (path) => {
        expect(
            resolveRouteAccess(path, guestSession),
        ).toEqual({
            action: "redirect",
            destination: "/login",
        });
    });
});

describe("resolveRouteAccess — authenticated users", () => {
    it.each(roles)(
        "redirects authenticated %s users from login",
        (role) => {
            expect(
                resolveRouteAccess(
                    "/login",
                    createAuthenticatedSession(role),
                ),
            ).toEqual({
                action: "redirect",
                destination: expectedDashboards[role],
            });
        },
    );

    it.each(roles)(
        "redirects %s users to their dashboard",
        (role) => {
            expect(
                resolveRouteAccess(
                    "/dashboard",
                    createAuthenticatedSession(role),
                ),
            ).toEqual({
                action: "redirect",
                destination: expectedDashboards[role],
            });
        },
    );

    const roleAccessCases = roles.flatMap(
        (role) =>
            roles.map((targetRole) => ({
                role,
                targetRole,
            })),
    );

    it.each(roleAccessCases)(
        "enforces dashboard access: $role -> $targetRole",
        ({ role, targetRole }) => {
            const session =
                createAuthenticatedSession(role);

            const path =
                expectedDashboards[targetRole];

            const expectedDecision =
                role === targetRole
                    ? { action: "allow" }
                    : {
                        action: "redirect",
                        destination:
                            expectedDashboards[role],
                    };

            expect(
                resolveRouteAccess(path, session),
            ).toEqual(expectedDecision);
        },
    );

    it.each(roles)(
        "allows nested routes for %s",
        (role) => {
            expect(
                resolveRouteAccess(
                    `${expectedDashboards[role]}/profile`,
                    createAuthenticatedSession(role),
                ),
            ).toEqual({
                action: "allow",
            });
        },
    );

    it("rejects nested routes belonging to another role", () => {
        expect(
            resolveRouteAccess(
                "/dashboard/teacher/classes/123",
                createAuthenticatedSession("student"),
            ),
        ).toEqual({
            action: "redirect",
            destination: "/dashboard/student",
        });
    });

    it.each(roles)(
        "denies unregistered protected routes for %s",
        (role) => {
            expect(
                resolveRouteAccess(
                    "/dashboard/unknown",
                    createAuthenticatedSession(role),
                ),
            ).toEqual({
                action: "deny",
                reason: "unregistered-protected-route",
            });
        },
    );
});

describe("resolveRouteAccess — forbidden sessions", () => {
    it.each([
        "/login",
        "/dashboard",
        "/dashboard/student",
        "/dashboard/teacher",
        "/dashboard/admin",
        "/dashboard/unknown",
    ])("denies forbidden sessions at %s", (path) => {
        expect(
            resolveRouteAccess(
                path,
                forbiddenSession,
            ),
        ).toEqual({
            action: "deny",
            reason: "forbidden-session",
        });
    });
});
