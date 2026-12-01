import { expect, it } from "vitest";
import { HttpError } from "@/lib/http/http-error";
import {
    getOtpErrorMessage,
} from "@/features/authentication/utils/otp-error-message";

it.each([401, 422])(
    "returns a generic verification message for %i",
    (status) => {
        expect(getOtpErrorMessage(
            new HttpError(status),
            "verify",
        )).toBe(
            "تأیید کد یا تکمیل عملیات ممکن نبود. اطلاعات را بررسی کنید.",
        );
    },
);

it("handles invalid mobile input", () => {
    expect(getOtpErrorMessage(
        new HttpError(422),
        "issue",
    )).toBe("شماره موبایل واردشده معتبر نیست.");
});

it("handles rate limiting", () => {
    expect(getOtpErrorMessage(
        new HttpError(429),
        "issue",
    )).toBe(
        "تعداد درخواست‌ها بیش از حد مجاز است. کمی بعد تلاش کنید.",
    );
});

it("does not expose raw backend errors", () => {
    const error = new HttpError(500, {
        message: "Internal database details",
    });

    expect(getOtpErrorMessage(error, "verify"))
        .not.toContain("Internal database details");
});