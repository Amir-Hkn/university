export type OtpMode = "registration" | "login";

export interface OtpChallenge {
    contextId: string;
    expiresAt: number;
    resendAvailableAt: number;
}

export interface OtpVerificationPayload {
    mobile: string;
    context_id: string;
    code: string;
}