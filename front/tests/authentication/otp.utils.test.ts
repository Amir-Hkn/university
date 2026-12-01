import { describe, expect, it } from "vitest";

import {
    normalizeDigits,
    normalizeMobileNumber,
    normalizeOtpCode,
    isValidOtpCode,
    getRemainingSeconds,
    formatCountdown,
} from "@/features/authentication/utils/otp.utils";

describe("OTP utilities", () => {
    it.each([
        ["09121234567", "+989121234567"],
        ["۰۹۱۲۱۲۳۴۵۶۷", "+989121234567"],
        ["٠٩١٢١٢٣٤٥٦٧", "+989121234567"],
        [" +989121234567 ", "+989121234567"],
        ["+12025550123", "+12025550123"],
    ])("normalizes %s", (input, expected) => {
        expect(normalizeMobileNumber(input)).toBe(expected);
    });

    it.each([
        "",
        "invalid",
        "9121234567",
        "0912",
        "+0123456789",
        "+1234567890123456",
    ])("rejects invalid mobile %s", (input) => {
        expect(normalizeMobileNumber(input)).toBeNull();
    });

    it("normalizes Persian and Arabic digits", () => {
        expect(normalizeDigits("۰۱٢٣")).toBe("0123");
    });

    it("preserves leading zeroes in OTP codes", () => {
        expect(normalizeOtpCode("۰۰۴۲۱۸")).toBe("004218");
        expect(isValidOtpCode("004218")).toBe(true);
    });

    it.each([
        "",
        "12345",
        "1234567",
        "12a456",
        "12 456",
    ])("rejects malformed OTP %s", (code) => {
        expect(isValidOtpCode(code)).toBe(false);
    });

    it("calculates remaining time from an absolute deadline", () => {
        expect(getRemainingSeconds(120000, 61000)).toBe(59);
        expect(getRemainingSeconds(120000, 119500)).toBe(1);
        expect(getRemainingSeconds(120000, 120000)).toBe(0);
        expect(getRemainingSeconds(120000, 121000)).toBe(0);
    });

    it("formats countdown values", () => {
        expect(formatCountdown(120)).toBe("02:00");
        expect(formatCountdown(65)).toBe("01:05");
        expect(formatCountdown(0)).toBe("00:00");
    });
});