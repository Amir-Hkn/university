import { browserRequest } from "@/lib/http/browser-client";
import {AUTHENTICATION_ENDPOINTS} from "@/features/authentication/constants/authentication.constants";
import {initializeCsrfCookie} from "@/features/authentication/services/authentication.service";
import type {OtpMode, OtpChallenge, OtpVerificationPayload} from "@/features/authentication/types/otp.types";

function parseChallenge(data: unknown): OtpChallenge {
    if (typeof data !== "object" || data === null) {
        throw new Error("Invalid OTP challenge response.");
    }

    const value = data as Record<string, unknown>;

    if (typeof value.context_id !== "string" || !/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(value.context_id) || typeof value.expires_at !== "string" || typeof value.resend_available_at !== "string") {
        throw new Error("Invalid OTP challenge response.");
    }

    const expiresAt = Date.parse(value.expires_at);
    const resendAvailableAt = Date.parse(value.resend_available_at);

    if (!Number.isFinite(expiresAt) || !Number.isFinite(resendAvailableAt) || resendAvailableAt > expiresAt) {
        throw new Error("Invalid OTP challenge timestamps.");
    }

    return {
        contextId: value.context_id,
        expiresAt,
        resendAvailableAt,
    };
}

export async function requestOtp(mode: OtpMode, mobile: string, signal?: AbortSignal): Promise<OtpChallenge> {
    await initializeCsrfCookie(signal);

    const endpoint = mode === "registration"
        ? AUTHENTICATION_ENDPOINTS.REGISTER_OTP
        : AUTHENTICATION_ENDPOINTS.LOGIN_OTP;

    const response = await browserRequest(endpoint, {
        method: "POST",
        body: { mobile },
        signal,
    });

    if (response.status !== 200) {
        throw new Error("Unexpected OTP issuance response.");
    }

    return parseChallenge(await response.json());
}

export async function verifyOtp(mode: OtpMode, payload: OtpVerificationPayload, signal?: AbortSignal): Promise<void> {
    await initializeCsrfCookie(signal);

    const endpoint = mode === "registration"
        ? AUTHENTICATION_ENDPOINTS.REGISTER
        : AUTHENTICATION_ENDPOINTS.VERIFY_LOGIN_OTP;

    const response = await browserRequest(endpoint, {
        method: "POST",
        body: {
            mobile: payload.mobile,
            context_id: payload.context_id,
            code: payload.code,
        },
        signal,
    });

    const expectedStatus = mode === "registration" ? 201 : 204;

    if (response.status !== expectedStatus) {
        throw new Error("Unexpected OTP verification response.");
    }
}