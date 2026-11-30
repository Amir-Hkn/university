import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import { browserRequest } from "@/lib/http/browser-client";
import { HttpError } from "@/lib/http/http-error";

const fetchMock = vi.fn<typeof fetch>();

describe("browserRequest", () => {
    beforeEach(() => {
        fetchMock.mockReset();

        vi.stubGlobal("fetch", fetchMock);

        vi.stubEnv(
            "NEXT_PUBLIC_API_URL",
            "http://localhost:8000",
        );

        vi.spyOn(document, "cookie", "get")
            .mockReturnValue(
                "XSRF-TOKEN=abc%3D%3D",
            );
    });

    afterEach(() => {
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
        vi.unstubAllEnvs();
    });

    it("sends credentialed GET requests", async () => {
        fetchMock.mockResolvedValueOnce(
            new Response(null, { status: 200 }),
        );

        await browserRequest("/api/auth/session");

        expect(fetchMock).toHaveBeenCalledWith(
            "http://localhost:8000/api/auth/session",
            expect.objectContaining({
                method: "GET",
                credentials: "include",
                cache: "no-store",
                redirect: "error",
            }),
        );

        const headers = new Headers(
            fetchMock.mock.calls[0][1]?.headers,
        );

        expect(headers.get("Accept"))
            .toBe("application/json");

        expect(headers.has("X-XSRF-TOKEN"))
            .toBe(false);
    });

    it("supports CSRF cookie initialization", async () => {
        fetchMock.mockResolvedValueOnce(
            new Response(null, { status: 204 }),
        );

        const response = await browserRequest(
            "/sanctum/csrf-cookie",
        );

        expect(response.status).toBe(204);
    });

    it.each([
        "POST",
        "PUT",
        "PATCH",
        "DELETE",
    ] as const)(
        "adds the CSRF header for %s requests",
        async (method) => {
            fetchMock.mockResolvedValueOnce(
                new Response(null, { status: 204 }),
            );

            await browserRequest("/api/example", {
                method,
            });

            const headers = new Headers(
                fetchMock.mock.calls[0][1]?.headers,
            );

            expect(headers.get("X-XSRF-TOKEN"))
                .toBe("abc==");
        },
    );

    it("serializes JSON request bodies", async () => {
        fetchMock.mockResolvedValueOnce(
            new Response(null, { status: 204 }),
        );

        const body = {
            identifier: "student@example.com",
            password: "test-password",
        };

        await browserRequest("/api/auth/login", {
            method: "POST",
            body,
        });

        const options = fetchMock.mock.calls[0][1];

        const headers = new Headers(options?.headers);

        expect(headers.get("Content-Type"))
            .toBe("application/json");

        expect(options?.body)
            .toBe(JSON.stringify(body));
    });

    it("rejects mutation requests without CSRF", async () => {
        vi.mocked(
            Object.getOwnPropertyDescriptor(
                document,
                "cookie",
            )!.get!,
        ).mockReturnValue("");

        await expect(
            browserRequest("/api/auth/logout", {
                method: "POST",
            }),
        ).rejects.toThrow(
            "CSRF token is missing or invalid.",
        );

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it.each([
        401,
        403,
        409,
        419,
        422,
        429,
        500,
        503,
    ])("throws HttpError for status %i", async (status) => {
        fetchMock.mockResolvedValueOnce(
            new Response(
                JSON.stringify({
                    message: "Request failed.",
                }),
                {
                    status,
                    headers: {
                        "Content-Type": "application/json",
                    },
                },
            ),
        );

        const request = browserRequest(
            "/api/auth/session",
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
            new Response("Service unavailable", {
                status: 503,
            }),
        );

        await expect(
            browserRequest("/api/auth/session"),
        ).rejects.toMatchObject({
            status: 503,
            payload: null,
        });
    });

    it("propagates network errors", async () => {
        const error = new TypeError("Network error");

        fetchMock.mockRejectedValueOnce(error);

        await expect(
            browserRequest("/api/auth/session"),
        ).rejects.toBe(error);
    });

    it("supports abort signals", async () => {
        const controller = new AbortController();

        fetchMock.mockResolvedValueOnce(
            new Response(null, { status: 200 }),
        );

        await browserRequest("/api/auth/session", {
            signal: controller.signal,
        });

        expect(fetchMock).toHaveBeenCalledWith(
            expect.any(String),
            expect.objectContaining({
                signal: controller.signal,
            }),
        );
    });

    it.each([
        "https://untrusted.example/api",
        "//untrusted.example/api",
    ])("rejects external endpoints: %s", async (path) => {
        await expect(
            browserRequest(path, {
                method: "POST",
            }),
        ).rejects.toThrow("Invalid API endpoint.");

        expect(fetchMock).not.toHaveBeenCalled();
    });

    it("rejects missing API configuration", async () => {
        vi.stubEnv("NEXT_PUBLIC_API_URL", "");

        await expect(
            browserRequest("/api/auth/session"),
        ).rejects.toThrow(
            "NEXT_PUBLIC_API_URL is not configured.",
        );

        expect(fetchMock).not.toHaveBeenCalled();
    });
});
