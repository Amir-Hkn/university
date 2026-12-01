import {
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import { browserRequest } from "@/lib/http/browser-client";
import { HttpError } from "@/lib/http/http-error";

import {
    initializeCsrfCookie,
    login,
    logout,
    getAuthenticatedUser,
} from "@/features/authentication/services/authentication.service";

import {
    InvalidSessionResponseError,
} from "@/features/authentication/errors/invalid-session-response.error";

vi.mock("@/lib/http/browser-client", () => ({
    browserRequest: vi.fn(),
}));

const requestMock = vi.mocked(browserRequest);

const credentials = {
    identifier: "student@example.com",
    password: "test-password",
};

const validUser = {
    id: 1,
    name: "Test Student",
    role: "student",
    status: "active",
};

beforeEach(() => {
    requestMock.mockReset();
});

describe("initializeCsrfCookie", () => {
    it("requests the Sanctum CSRF cookie", async () => {
        const controller = new AbortController();

        requestMock.mockResolvedValueOnce(
            new Response(null, { status: 204 }),
        );

        await initializeCsrfCookie(controller.signal);

        expect(requestMock).toHaveBeenCalledExactlyOnceWith(
            "/sanctum/csrf-cookie",
            {
                signal: controller.signal,
            },
        );
    });

    it("propagates CSRF initialization errors", async () => {
        const error = new HttpError(503);

        requestMock.mockRejectedValueOnce(error);

        await expect(
            initializeCsrfCookie(),
        ).rejects.toBe(error);
    });
});

describe("login", () => {
    it("initializes CSRF before submitting credentials", async () => {
        const controller = new AbortController();

        requestMock
            .mockResolvedValueOnce(
                new Response(null, { status: 204 }),
            )
            .mockResolvedValueOnce(
                new Response(null, { status: 204 }),
            );

        await expect(
            login(credentials, controller.signal),
        ).resolves.toBeUndefined();

        expect(requestMock).toHaveBeenNthCalledWith(
            1,
            "/sanctum/csrf-cookie",
            {
                signal: controller.signal,
            },
        );

        expect(requestMock).toHaveBeenNthCalledWith(
            2,
            "/api/auth/login",
            {
                method: "POST",
                body: credentials,
                signal: controller.signal,
            },
        );

        expect(requestMock).toHaveBeenCalledTimes(2);
    });

    it("does not submit credentials when CSRF fails", async () => {
        const error = new HttpError(503);

        requestMock.mockRejectedValueOnce(error);

        await expect(
            login(credentials),
        ).rejects.toBe(error);

        expect(requestMock).toHaveBeenCalledTimes(1);
    });

    it.each([
        401,
        409,
        419,
        422,
        429,
    ])("propagates login errors with status %i", async (status) => {
        const error = new HttpError(status);

        requestMock
            .mockResolvedValueOnce(
                new Response(null, { status: 204 }),
            )
            .mockRejectedValueOnce(error);

        await expect(
            login(credentials),
        ).rejects.toBe(error);

        expect(requestMock).toHaveBeenCalledTimes(2);
    });
});

describe("logout", () => {
    it("initializes CSRF and logs out the user", async () => {
        const controller = new AbortController();

        requestMock
            .mockResolvedValueOnce(
                new Response(null, { status: 204 }),
            )
            .mockResolvedValueOnce(
                new Response(null, { status: 204 }),
            );

        await expect(
            logout(controller.signal),
        ).resolves.toBeUndefined();

        expect(requestMock).toHaveBeenNthCalledWith(
            1,
            "/sanctum/csrf-cookie",
            {
                signal: controller.signal,
            },
        );

        expect(requestMock).toHaveBeenNthCalledWith(
            2,
            "/api/auth/logout",
            {
                method: "POST",
                signal: controller.signal,
            },
        );

        expect(requestMock).toHaveBeenCalledTimes(2);
    });

    it("does not submit logout when CSRF fails", async () => {
        const error = new HttpError(503);

        requestMock.mockRejectedValueOnce(error);

        await expect(
            logout(),
        ).rejects.toBe(error);

        expect(requestMock).toHaveBeenCalledTimes(1);
    });

    it.each([
        401,
        419,
    ])("propagates logout errors with status %i", async (status) => {
        const error = new HttpError(status);

        requestMock
            .mockResolvedValueOnce(
                new Response(null, { status: 204 }),
            )
            .mockRejectedValueOnce(error);

        await expect(
            logout(),
        ).rejects.toBe(error);

        expect(requestMock).toHaveBeenCalledTimes(2);
    });
});

describe("getAuthenticatedUser", () => {
    it("returns a validated authenticated session", async () => {
        const controller = new AbortController();

        requestMock.mockResolvedValueOnce(
            Response.json(validUser),
        );

        await expect(
            getAuthenticatedUser(controller.signal),
        ).resolves.toEqual({
            status: "authenticated",
            user: validUser,
        });

        expect(requestMock).toHaveBeenCalledExactlyOnceWith(
            "/api/auth/session",
            {
                signal: controller.signal,
            },
        );
    });

    it("returns an unauthenticated session for status 401", async () => {
        requestMock.mockRejectedValueOnce(
            new HttpError(401),
        );

        await expect(
            getAuthenticatedUser(),
        ).resolves.toEqual({
            status: "unauthenticated",
            user: null,
        });
    });

    it("returns a forbidden session for status 403", async () => {
        requestMock.mockRejectedValueOnce(
            new HttpError(403),
        );

        await expect(
            getAuthenticatedUser(),
        ).resolves.toEqual({
            status: "forbidden",
            user: null,
        });
    });

    it.each([
        419,
        429,
        500,
        503,
    ])("propagates unexpected HTTP errors: %i", async (status) => {
        const error = new HttpError(status);

        requestMock.mockRejectedValueOnce(error);

        await expect(
            getAuthenticatedUser(),
        ).rejects.toBe(error);
    });

    it("propagates network failures", async () => {
        const error = new TypeError("Network error");

        requestMock.mockRejectedValueOnce(error);

        await expect(
            getAuthenticatedUser(),
        ).rejects.toBe(error);
    });

    it("rejects invalid JSON responses", async () => {
        requestMock.mockResolvedValueOnce(
            new Response("invalid JSON", {
                status: 200,
                headers: {
                    "Content-Type": "application/json",
                },
            }),
        );

        await expect(
            getAuthenticatedUser(),
        ).rejects.toBeInstanceOf(
            InvalidSessionResponseError,
        );
    });

    it.each([
        {},
        {
            ...validUser,
            role: "unknown",
        },
        {
            ...validUser,
            status: "suspended",
        },
    ])("rejects invalid session data: %j", async (data) => {
        requestMock.mockResolvedValueOnce(
            Response.json(data),
        );

        await expect(
            getAuthenticatedUser(),
        ).rejects.toBeInstanceOf(
            InvalidSessionResponseError,
        );
    });

    it("accepts mobile-only authenticated users", async () => {
        const student = {
            ...validUser,
            name: null,
        };

        requestMock.mockResolvedValueOnce(
            Response.json(student),
        );

        await expect(getAuthenticatedUser()).resolves.toEqual({
            status: "authenticated",
            user: student,
        });
    });
});
