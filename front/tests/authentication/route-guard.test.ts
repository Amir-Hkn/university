// @vitest-environment node

import {
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import { redirect } from "next/navigation";

import {
    verifySession,
} from "@/features/authentication/server/session.dal";

import {
    guardRoute,
    requireDashboardUser,
} from "@/features/authentication/server/route-guard";

import {
    getDashboardRoute,
} from "@/features/authentication/config/authentication-routes";

import {
    USER_ROLES,
} from "@/features/authentication/constants/authentication.constants";

import type {
    AuthenticationSession,
    UserRole,
} from "@/features/authentication/types/authentication.types";

import { HttpError } from "@/lib/http/http-error";

vi.mock("next/navigation", () => ({
    redirect: vi.fn((destination: string): never => {
        throw new Error(`REDIRECT:${destination}`);
    }),
}));

vi.mock(
    "@/features/authentication/server/session.dal",
    () => ({
        verifySession: vi.fn(),
    }),
);

const sessionMock = vi.mocked(verifySession);
const redirectMock = vi.mocked(redirect);

const guestSession: AuthenticationSession = {
    status: "unauthenticated",
    user: null,
};

const forbiddenSession: AuthenticationSession = {
    status: "forbidden",
    user: null,
};

function createSession(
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

beforeEach(() => {
    sessionMock.mockReset();
    redirectMock.mockClear();
});

describe("guardRoute", () => {
    it("allows guests to access login", async () => {
        sessionMock.mockResolvedValueOnce(
            guestSession,
        );

        await expect(
            guardRoute("/login"),
        ).resolves.toEqual(guestSession);

        expect(redirectMock)
            .not.toHaveBeenCalled();
    });

    it("redirects guests to login", async () => {
        sessionMock.mockResolvedValueOnce(
            guestSession,
        );

        await expect(
            guardRoute("/dashboard/student"),
        ).rejects.toThrow("REDIRECT:/login");

        expect(redirectMock)
            .toHaveBeenCalledWith("/login");
    });

    it.each(Object.values(USER_ROLES))(
        "redirects authenticated %s users from login",
        async (role) => {
            sessionMock.mockResolvedValueOnce(
                createSession(role),
            );

            await expect(
                guardRoute("/login"),
            ).rejects.toThrow(
                `REDIRECT:${getDashboardRoute(role)}`,
            );
        },
    );

    it.each(Object.values(USER_ROLES))(
        "redirects dashboard entry for %s",
        async (role) => {
            sessionMock.mockResolvedValueOnce(
                createSession(role),
            );

            await expect(
                guardRoute("/dashboard"),
            ).rejects.toThrow(
                `REDIRECT:${getDashboardRoute(role)}`,
            );
        },
    );

    it("allows an authorized role", async () => {
        const session = createSession("student");

        sessionMock.mockResolvedValueOnce(session);

        await expect(
            guardRoute("/dashboard/student"),
        ).resolves.toEqual(session);

        expect(redirectMock)
            .not.toHaveBeenCalled();
    });

    it("redirects users from another role dashboard", async () => {
        sessionMock.mockResolvedValueOnce(
            createSession("student"),
        );

        await expect(
            guardRoute("/dashboard/teacher"),
        ).rejects.toThrow(
            "REDIRECT:/dashboard/student",
        );
    });

    it("denies forbidden sessions", async () => {
        sessionMock.mockResolvedValueOnce(
            forbiddenSession,
        );

        await expect(
            guardRoute("/dashboard/student"),
        ).rejects.toThrow(
            "REDIRECT:/access-denied",
        );
    });

    it("denies unregistered protected routes", async () => {
        sessionMock.mockResolvedValueOnce(
            createSession("student"),
        );

        await expect(
            guardRoute("/dashboard/unknown"),
        ).rejects.toThrow(
            "REDIRECT:/access-denied",
        );
    });

    it("rejects public routes passed to the guard", async () => {
        await expect(
            guardRoute("/articles"),
        ).rejects.toThrow(
            "Route guard requires a registered authentication route.",
        );

        expect(sessionMock)
            .not.toHaveBeenCalled();
    });

    it.each([
        new HttpError(429),
        new HttpError(500),
        new HttpError(503),
        new TypeError("Network error"),
    ])("propagates operational errors without redirecting", async (error) => {
        sessionMock.mockRejectedValueOnce(error);

        await expect(
            guardRoute("/dashboard/student"),
        ).rejects.toBe(error);

        expect(redirectMock)
            .not.toHaveBeenCalled();
    });

    it.each(["/register", "/login/otp"])(
        "allows guests to access %s",
        async (path) => {
            sessionMock.mockResolvedValueOnce(guestSession);

            await expect(guardRoute(path))
                .resolves.toEqual(guestSession);
        },
    );

    it.each(["/register", "/login/otp"])(
        "redirects authenticated students from %s",
        async (path) => {
            sessionMock.mockResolvedValueOnce(
                createSession("student"),
            );

            await expect(guardRoute(path))
                .rejects.toThrow("REDIRECT:/dashboard/student");
        },
    );

    it.each(["/register", "/login/otp"])(
        "denies forbidden sessions at %s",
        async (path) => {
            sessionMock.mockResolvedValueOnce(forbiddenSession);

            await expect(guardRoute(path))
                .rejects.toThrow("REDIRECT:/access-denied");
        },
    );
});

describe("requireDashboardUser", () => {
    it.each(Object.values(USER_ROLES))(
        "returns an authenticated %s user",
        async (role) => {
            const session = createSession(role);

            sessionMock.mockResolvedValueOnce(
                session,
            );

            await expect(
                requireDashboardUser(role),
            ).resolves.toEqual(session.user);

            expect(redirectMock)
                .not.toHaveBeenCalled();
        },
    );

    it("rejects unauthenticated users", async () => {
        sessionMock.mockResolvedValueOnce(
            guestSession,
        );

        await expect(
            requireDashboardUser("student"),
        ).rejects.toThrow("REDIRECT:/login");
    });

    it("rejects users with an incorrect role", async () => {
        sessionMock.mockResolvedValueOnce(
            createSession("teacher"),
        );

        await expect(
            requireDashboardUser("student"),
        ).rejects.toThrow(
            "REDIRECT:/dashboard/teacher",
        );
    });

    it("rejects forbidden users", async () => {
        sessionMock.mockResolvedValueOnce(
            forbiddenSession,
        );

        await expect(
            requireDashboardUser("student"),
        ).rejects.toThrow(
            "REDIRECT:/access-denied",
        );
    });
});
