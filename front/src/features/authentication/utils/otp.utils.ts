import {
    OTP_CODE_LENGTH,
} from "@/features/authentication/constants/authentication.constants";

export function normalizeDigits(value: string): string {
    return value
        .replace(/[۰-۹]/g, (digit) =>
            String(digit.charCodeAt(0) - 0x06f0),
        )
        .replace(/[٠-٩]/g, (digit) =>
            String(digit.charCodeAt(0) - 0x0660),
        );
}

export function normalizeMobileNumber(value: string): string | null {
    let mobile = normalizeDigits(value.trim());

    if (/^09[0-9]{9}$/.test(mobile)) {
        mobile = `+98${mobile.slice(1)}`;
    }

    return /^\+[1-9][0-9]{1,14}$/.test(mobile)
        ? mobile
        : null;
}

export function normalizeOtpCode(value: string): string {
    return normalizeDigits(value.trim());
}

export function isValidOtpCode(value: string): boolean {
    return (
        value.length === OTP_CODE_LENGTH
        && /^[0-9]+$/.test(value)
    );
}

export function getRemainingSeconds(
    deadline: number,
    currentTime: number,
): number {
    return Math.max(
        0,
        Math.ceil((deadline - currentTime) / 1000),
    );
}

export function formatCountdown(seconds: number): string {
    const minutes = Math.floor(seconds / 60);
    const remainder = seconds % 60;

    return [
        String(minutes).padStart(2, "0"),
        String(remainder).padStart(2, "0"),
    ].join(":");
}