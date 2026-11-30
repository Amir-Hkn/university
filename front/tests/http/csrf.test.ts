import { describe, expect, it } from "vitest";
import { getCsrfToken } from "@/lib/http/csrf";

describe("getCsrfToken", () => {
    it("extracts the CSRF token", () => {
        expect(
            getCsrfToken("XSRF-TOKEN=example-token"),
        ).toBe("example-token");
    });

    it("decodes the CSRF token", () => {
        expect(
            getCsrfToken("XSRF-TOKEN=abc%3D%3D"),
        ).toBe("abc==");
    });

    it("finds the token among multiple cookies", () => {
        expect(
            getCsrfToken(
                "theme=dark; XSRF-TOKEN=abc; locale=en",
            ),
        ).toBe("abc");
    });

    it("preserves equal signs inside the token", () => {
        expect(
            getCsrfToken("XSRF-TOKEN=abc=="),
        ).toBe("abc==");
    });

    it.each([
        "",
        "theme=dark",
        "XSRF-TOKEN=",
        "FAKE-XSRF-TOKEN=abc",
        "XSRF-TOKEN=%ZZ",
    ])("rejects an invalid cookie: %s", (cookie) => {
        expect(getCsrfToken(cookie)).toBeNull();
    });
});
