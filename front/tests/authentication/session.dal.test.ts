// @vitest-environment node

import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import { headers } from "next/headers";

import { serverRequest } from "@/lib/http/server-client";
import { HttpError } from "@/lib/http/http-error";

import {
    verifySession,
} from "@/features/authentication/server/session.dal";

import {
    InvalidSessionResponseError,
} from "@/features/authentication/errors/invalid-session-response.error";

vi.mock("next/headers", () => ({
    headers: vi.fn(),
}));

vi.mock("@/lib/http/server-client", () => ({
    serverRequest: vi.fn(),
}));

const headersMock = vi.mocked(headers);
const requestMock = vi.mocked(serverRequest);

const validUser = {
    id: 1,
    name: "Test Student",
    role: "student",
    status: "active",
};

describe("verifySession", () => {
    beforeEach(() => {
        headersMock.mockReset();
        requestMock.mockReset();

        vi.stubEnv(
            "AUTH_SESSION_COOKIE_NAME",
            "university_session",
        );

        headersMock.mockResolvedValue(
            new Headers({
                Cookie: "university_session=abc%3D%3D",
            }),
        );
    });

    afterEach(() => {
        vi.unstubAllEnvs();
    });

    it("returns unauthenticated without cookies", async () => {
        headersMock.mockResolvedValueOnce(
            new Headers(),
        );

        await expect(
            verifySession(),
        ).resolves.toEqual({
            status: "unauthenticated",
            user: null,
        });

        expect(requestMock).not.toHaveBeenCalled();
    });

    it.each([
        "theme=dark",
        "university_session=",
        "fake_university_session=abc",
        "university_session=abc; university_session=def",
    ])("rejects invalid session cookie headers: %s", async (cookie) => {
        headersMock.mockResolvedValueOnce(
            new Headers({ Cookie: cookie }),
        );

        await expect(
            verifySession(),
        ).resolves.toEqual({
            status: "unauthenticated",
            user: null,
        });

        expect(requestMock).not.toHaveBeenCalled();
    });

    it("forwards only the Laravel session cookie", async () => {
        headersMock.mockResolvedValueOnce(
            new Headers({
                Cookie:
                    "theme=dark; " +
                    "university_session=abc%3D%3D; " +
                    "XSRF-TOKEN=xyz",
            }),
        );

        requestMock.mockResolvedValueOnce(
            Response.json(validUser),
        );

        await verifySession();

        expect(requestMock).toHaveBeenCalledExactlyOnceWith(
            "/api/auth/session",
            {
                sessionCookie:
                    "university_session=abc%3D%3D",
            },
        );
    });

    it("returns an authenticated session", async () => {
        requestMock.mockResolvedValueOnce(
            Response.json(validUser),
        );

        await expect(
            verifySession(),
        ).resolves.toEqual({
            status: "authenticated",
            user: validUser,
        });
    });

    it("returns only the required user attributes", async () => {
        requestMock.mockResolvedValueOnce(
            Response.json({
                ...validUser,
                extraAttribute: "not-needed",
            }),
        );

        await expect(
            verifySession(),
        ).resolves.toEqual({
            status: "authenticated",
            user: validUser,
        });
    });

    it("returns unauthenticated for an expired session", async () => {
        requestMock.mockRejectedValueOnce(
            new HttpError(401),
        );

        await expect(
            verifySession(),
        ).resolves.toEqual({
            status: "unauthenticated",
            user: null,
        });
    });

    it("returns forbidden for a suspended account", async () => {
        requestMock.mockRejectedValueOnce(
            new HttpError(403),
        );

        await expect(
            verifySession(),
        ).resolves.toEqual({
            status: "forbidden",
            user: null,
        });
    });

    it.each([
        {},
        { ...validUser, role: "unknown" },
        { ...validUser, status: "suspended" },
    ])("rejects invalid session data: %j", async (data) => {
        requestMock.mockResolvedValueOnce(
            Response.json(data),
        );

        await expect(
            verifySession(),
        ).rejects.toBeInstanceOf(
            InvalidSessionResponseError,
        );
    });

    it("rejects invalid JSON responses", async () => {
        requestMock.mockResolvedValueOnce(
            new Response("invalid JSON", {
                status: 200,
            }),
        );

        await expect(
            verifySession(),
        ).rejects.toBeInstanceOf(
            InvalidSessionResponseError,
        );
    });

    it.each([
        419,
        429,
        500,
        503,
    ])("propagates HTTP errors with status %i", async (status) => {
        const error = new HttpError(status);

        requestMock.mockRejectedValueOnce(error);

        await expect(
            verifySession(),
        ).rejects.toBe(error);
    });

    it("propagates network failures", async () => {
        const error = new TypeError("Network error");

        requestMock.mockRejectedValueOnce(error);

        await expect(
            verifySession(),
        ).rejects.toBe(error);
    });

    it("rejects missing session cookie configuration", async () => {
        vi.stubEnv(
            "AUTH_SESSION_COOKIE_NAME",
            "",
        );

        await expect(
            verifySession(),
        ).rejects.toThrow(
            "AUTH_SESSION_COOKIE_NAME is not configured.",
        );

        expect(requestMock).not.toHaveBeenCalled();
    });

    it("accepts an authenticated mobile-only student", async () => {
        const student = {
            ...validUser,
            name: null,
        };

        requestMock.mockResolvedValueOnce(
            Response.json(student),
        );

        await expect(verifySession()).resolves.toEqual({
            status: "authenticated",
            user: student,
        });
    });
});
