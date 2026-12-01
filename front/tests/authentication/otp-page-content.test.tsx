// @vitest-environment node

import { beforeEach, expect, it, vi } from "vitest";
import { renderToStaticMarkup } from "react-dom/server";

import OtpPageContent from "@/features/authentication/components/otp-page-content";
import {
    guardRoute,
} from "@/features/authentication/server/route-guard";

vi.mock(
    "@/features/authentication/server/route-guard",
    () => ({
        guardRoute: vi.fn(),
    }),
);

vi.mock(
    "@/features/authentication/components/otp-form",
    () => ({
        default: ({ mode }: { mode: string }) => (
            <div data-mode={mode} />
        ),
    }),
);

const guardMock = vi.mocked(guardRoute);

beforeEach(() => {
    guardMock.mockReset();

    guardMock.mockResolvedValue({
        status: "unauthenticated",
        user: null,
    });
});

it.each([
    ["registration", "/register", "ثبت‌نام دانشجو"],
    ["login", "/login/otp", "ورود با کد یک‌بارمصرف"],
] as const)(
    "guards and renders the %s page",
    async (mode, path, title) => {
        const page = await OtpPageContent({ mode });

        expect(guardMock).toHaveBeenCalledExactlyOnceWith(path);

        const html = renderToStaticMarkup(page);

        expect(html).toContain(title);
        expect(html).toContain(`data-mode="${mode}"`);
    },
);

it("does not bypass server-side route protection", async () => {
    const error = new Error("REDIRECT:/dashboard/student");

    guardMock.mockRejectedValueOnce(error);

    await expect(
        OtpPageContent({ mode: "registration" }),
    ).rejects.toBe(error);
});