// @vitest-environment node

import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import { serverRequest } from "@/lib/http/server-client";
import { HttpError } from "@/lib/http/http-error";

const fetchMock = vi.fn<typeof fetch>();

const options = {
    sessionCookie: "university_session=abc%3D%3D",
};

describe("serverRequest", () => {
    beforeEach(() => {
        fetchMock.mockReset();

        vi.stubGlobal("fetch", fetchMock);

        vi.stubEnv(
            "API_INTERNAL_URL",
            "http://api:8000",
        );

        vi.stubEnv(
            "APP_ORIGIN",
            "http://localhost:3000",
        );
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.unstubAllEnvs();
    });

    it("uses the internal Docker API address", async () => {
        fetchMock.mockResolvedValueOnce(
            new Response(null, { status: 200 }),
        );

        await serverRequest(
            "/api/auth/session",
            options,
        );

        expect(fetchMock).toHaveBeenCalledWith(
            "http://api:8000/api/auth/session",
            expect.objectContaining({
                method: "GET",
                cache: "no-store",
                redirect: "error",
            }),
        );
    });

    it("forwards the session cookie and trusted origin", async () => {
        fetchMock.mockResolvedValueOnce(
            new Response(null, { status: 200 }),
        );

        await serverRequest(
            "/api/auth/session",
            options,
        );

        const headers = new Headers(
            fetchMock.mock.calls[0][1]?.headers,
        );

        expect(headers.get("Cookie"))
            .toBe(options.sessionCookie);

        expect(headers.get("Origin"))
            .toBe("http://localhost:3000");

        expect(headers.get("Accept"))
            .toBe("application/json");

        expect(headers.has("Authorization"))
            .toBe(false);

        expect(headers.has("X-XSRF-TOKEN"))
            .toBe(false);
    });

    it("configures a request timeout", async () => {
        fetchMock.mockResolvedValueOnce(
            new Response(null, { status: 200 }),
        );

        await serverRequest(
            "/api/auth/session",
            options,
        );

        expect(
            fetchMock.mock.calls[0][1]?.signal,
        ).toBeInstanceOf(AbortSignal);
    });

    it.each([
        401,
        403,
        429,
        500,
        503,
    ])("throws HttpError for status %i", async (status) => {
        fetchMock.mockResolvedValueOnce(
            Response.json(
                { message: "Request failed." },
                { status },
            ),
        );

        const request = serverRequest(
            "/api/auth/session",
            options,
        );

        await expect(request)
            .rejects.toBeInstanceOf(HttpError);

        await expect(request)
            .rejects.toMatchObject({
                status,
                payload: {
                    message: "Request failed.",
                },
            });

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it("handles non-JSON error responses", async () => {
        fetchMock.mockResolvedValueOnce(
            new Response("Unavailable", {
                status: 503,
            }),
        );

        await expect(
            serverRequest(
                "/api/auth/session",
                options,
            ),
        ).rejects.toMatchObject({
            status: 503,
            payload: null,
        });
    });

    it("propagates network failures", async () => {
        const error = new TypeError("Network error");

        fetchMock.mockRejectedValueOnce(error);

        await expect(
            serverRequest(
                "/api/auth/session",
                options,
            ),
        ).rejects.toBe(error);
    });

    it.each([
        "https://untrusted.example/api",
        "//untrusted.example/api",
    ])("rejects external endpoints: %s", async (path) => {
        await expect(
            serverRequest(path, options),
        ).rejects.toThrow(
            "Invalid internal API endpoint.",
        );

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it("rejects missing internal API configuration", async () => {
        vi.stubEnv("API_INTERNAL_URL", "");

        await expect(
            serverRequest(
                "/api/auth/session",
                options,
            ),
        ).rejects.toThrow(
            "API_INTERNAL_URL is not configured.",
        );

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it("rejects missing trusted origin configuration", async () => {
        vi.stubEnv("APP_ORIGIN", "");

        await expect(
            serverRequest(
                "/api/auth/session",
                options,
            ),
        ).rejects.toThrow(
            "APP_ORIGIN is not configured.",
        );

        expect(fetchMock).not.toHaveBeenCalled();
    });
});
