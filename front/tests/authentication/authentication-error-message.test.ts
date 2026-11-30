import { describe, expect, it } from "vitest";

import { HttpError } from "@/lib/http/http-error";

import {
    getAuthenticationErrorMessage,
} from "@/features/authentication/utils/authentication-error-message";

describe("getAuthenticationErrorMessage", () => {
    it.each([
        [401, "نام کاربری یا رمز عبور صحیح نیست."],
        [403, "دسترسی شما به این عملیات مجاز نیست."],
        [409, "شما قبلاً وارد حساب کاربری شده‌اید."],
        [419, "اعتبار درخواست منقضی شده است. دوباره تلاش کنید."],
        [422, "اطلاعات واردشده معتبر نیست."],
        [429, "تعداد درخواست‌ها بیش از حد مجاز است. کمی بعد تلاش کنید."],
        [500, "سرویس موقتاً در دسترس نیست."],
        [502, "سرویس موقتاً در دسترس نیست."],
        [503, "سرویس موقتاً در دسترس نیست."],
        [504, "سرویس موقتاً در دسترس نیست."],
    ] as const)(
        "maps HTTP status %i to a user-friendly message",
        (status, message) => {
            expect(
                getAuthenticationErrorMessage(
                    new HttpError(status),
                    "login",
                ),
            ).toBe(message);
        },
    );

    it("handles expired sessions during logout", () => {
        expect(
            getAuthenticationErrorMessage(
                new HttpError(401),
                "logout",
            ),
        ).toBe(
            "نشست کاربری شما منقضی شده است.",
        );
    });

    it("handles network errors", () => {
        expect(
            getAuthenticationErrorMessage(
                new TypeError("Network error"),
                "login",
            ),
        ).toBe("ارتباط با سرور برقرار نشد.");
    });

    it("does not expose internal error messages", () => {
        expect(
            getAuthenticationErrorMessage(
                new Error("Internal sensitive details"),
                "login",
            ),
        ).toBe(
            "خطایی رخ داده است. دوباره تلاش کنید.",
        );
    });
});
