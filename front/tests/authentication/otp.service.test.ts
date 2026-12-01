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
    requestOtp,
    verifyOtp,
} from "@/features/authentication/services/otp.service";

vi.mock("@/lib/http/browser-client", () => ({
    browserRequest: vi.fn(),
}));

const requestMock = vi.mocked(browserRequest);

const challenge = {
    context_id: "123e4567-e89b-42d3-a456-426614174000",
    expires_at: "2026-12-01T14:02:00+00:00",
    resend_available_at: "2026-12-01T14:01:00+00:00",
};

const payload = {
    mobile: "+12025550123",
    context_id: challenge.context_id,
    code: "004218",
};

beforeEach(() => {
    requestMock.mockReset();
});

describe("requestOtp", () => {
    it.each([
        ["registration", "/api/auth/register/otp"],
        ["login", "/api/auth/login/otp"],
    ] as const)(
        "initializes CSRF and requests a %s OTP",
        async (mode, endpoint) => {
            requestMock
                .mockResolvedValueOnce(new Response(null, {
                    status: 204,
                }))
                .mockResolvedValueOnce(Response.json(challenge));

            await expect(requestOtp(mode, payload.mobile))
                .resolves.toEqual({
                    contextId: challenge.context_id,
                    expiresAt: Date.parse(challenge.expires_at),
                    resendAvailableAt: Date.parse(
                        challenge.resend_available_at,
                    ),
                });

            expect(requestMock).toHaveBeenNthCalledWith(
                1,
                "/sanctum/csrf-cookie",
                { signal: undefined },
            );

            expect(requestMock).toHaveBeenNthCalledWith(
                2,
                endpoint,
                {
                    method: "POST",
                    body: { mobile: payload.mobile },
                    signal: undefined,
                },
            );
        },
    );

    it.each([
        null,
        {},
        { ...challenge, context_id: "invalid" },
        { ...challenge, expires_at: "invalid" },
        {
            ...challenge,
            resend_available_at: "2026-12-01T15:00:00+00:00",
        },
    ])("rejects invalid challenge responses: %j", async (data) => {
        requestMock
            .mockResolvedValueOnce(new Response(null, { status: 204 }))
            .mockResolvedValueOnce(Response.json(data));

        await expect(requestOtp("registration", payload.mobile))
            .rejects.toThrow();
    });

    it("does not submit when CSRF initialization fails", async () => {
        const error = new HttpError(503);

        requestMock.mockRejectedValueOnce(error);

        await expect(requestOtp("login", payload.mobile))
            .rejects.toBe(error);

        expect(requestMock).toHaveBeenCalledTimes(1);
    });
});

describe("verifyOtp", () => {
    it.each([
        ["registration", "/api/auth/register", 201],
        ["login", "/api/auth/login/otp/verify", 204],
    ] as const)(
        "submits %s verification",
        async (mode, endpoint, status) => {
            requestMock
                .mockResolvedValueOnce(new Response(null, { status: 204 }))
                .mockResolvedValueOnce(new Response(null, { status }));

            await expect(verifyOtp(mode, payload))
                .resolves.toBeUndefined();

            expect(requestMock).toHaveBeenNthCalledWith(
                1,
                "/sanctum/csrf-cookie",
                { signal: undefined },
            );

            expect(requestMock).toHaveBeenNthCalledWith(
                2,
                endpoint,
                {
                    method: "POST",
                    body: payload,
                    signal: undefined,
                },
            );
        },
    );

    it.each([401, 403, 409, 419, 422, 429, 503])(
        "propagates HTTP %i without automatic retry",
        async (status) => {
            const error = new HttpError(status);

            requestMock
                .mockResolvedValueOnce(new Response(null, { status: 204 }))
                .mockRejectedValueOnce(error);

            await expect(verifyOtp("login", payload))
                .rejects.toBe(error);

            expect(requestMock).toHaveBeenCalledTimes(2);
        },
    );

    it("rejects unexpected successful response statuses", async () => {
        requestMock
            .mockResolvedValueOnce(new Response(null, { status: 204 }))
            .mockResolvedValueOnce(new Response(null, { status: 200 }));

        await expect(verifyOtp("registration", payload))
            .rejects.toThrow("Unexpected OTP verification response.");
    });
});