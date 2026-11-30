// @vitest-environment node

import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";
import { NextRequest } from "next/server";
import {unstable_doesMiddlewareMatch} from "next/experimental/testing/server";
import { proxy, config } from "@/proxy";

const APP_URL = "http://localhost:3000";

function createRequest(
    pathname: string,
    cookie?: string,
): NextRequest {
    const headers = new Headers();

    if (cookie !== undefined) {
        headers.set("Cookie", cookie);
    }

    return new NextRequest(
        `${APP_URL}${pathname}`,
        { headers },
    );
}

beforeEach(() => {
    vi.stubEnv(
        "AUTH_SESSION_COOKIE_NAME",
        "university_session",
    );
});

afterEach(() => {
    vi.unstubAllEnvs();
});

describe("proxy matcher", () => {
    it.each([
        "/dashboard",
        "/dashboard/student",
        "/dashboard/admin/users",
        "/dashboard/unknown",
    ])("matches protected routes: %s", (url) => {
        expect(
            unstable_doesMiddlewareMatch({
                config,
                nextConfig: {},
                url,
            }),
        ).toBe(true);
    });

    it.each([
        "/",
        "/login",
        "/access-denied",
        "/articles",
        "/dashboarding",
        "/api/products",
        "/_next/static/example.js",
        "/favicon.ico",
    ])("excludes unrelated routes: %s", (url) => {
        expect(
            unstable_doesMiddlewareMatch({
                config,
                nextConfig: {},
                url,
            }),
        ).toBe(false);
    });
});

describe("proxy route protection", () => {
    it.each([
        "/dashboard",
        "/dashboard/student",
        "/dashboard/teacher",
        "/dashboard/education",
        "/dashboard/store-management",
        "/dashboard/admin",
        "/dashboard/support",
        "/dashboard/student/profile",
    ])("redirects guests from %s", (pathname) => {
        const response = proxy(
            createRequest(pathname),
        );

        expect(response.status).toBe(307);

        expect(
            response.headers.get("location"),
        ).toBe(`${APP_URL}/login`);

        expect(
            response.headers.get("Cache-Control"),
        ).toBe("private, no-store");
    });

    it.each([
        "",
        "theme=dark",
        "university_session=",
        "fake_university_session=abc",
        "university_session=abc; university_session=def",
    ])("rejects invalid cookie headers: %s", (cookie) => {
        const response = proxy(
            createRequest(
                "/dashboard/student",
                cookie,
            ),
        );

        expect(response.status).toBe(307);

        expect(
            response.headers.get("location"),
        ).toBe(`${APP_URL}/login`);
    });

    it("passes requests with a session cookie to the server guard", () => {
        const response = proxy(
            createRequest(
                "/dashboard/student",
                "university_session=abc%3D%3D",
            ),
        );

        expect(
            response.headers.get("x-middleware-next"),
        ).toBe("1");

        expect(
            response.headers.has("location"),
        ).toBe(false);
    });

    it("does not copy protected route query parameters to login", () => {
        const response = proxy(
            createRequest(
                "/dashboard/student?next=https://example.com",
            ),
        );

        expect(
            response.headers.get("location"),
        ).toBe(`${APP_URL}/login`);
    });

    it("does not redirect public routes", () => {
        const response = proxy(
            createRequest("/articles"),
        );

        expect(
            response.headers.get("x-middleware-next"),
        ).toBe("1");
    });

    it("does not redirect login based on cookie presence", () => {
        const response = proxy(
            createRequest(
                "/login",
                "university_session=invalid",
            ),
        );

        expect(
            response.headers.get("x-middleware-next"),
        ).toBe("1");
    });

    it("does not allow protected routes when cookie configuration is missing", () => {
        vi.stubEnv(
            "AUTH_SESSION_COOKIE_NAME",
            "",
        );

        expect(() =>
            proxy(
                createRequest("/dashboard"),
            ),
        ).toThrow(
            "AUTH_SESSION_COOKIE_NAME is not configured.",
        );
    });
});
