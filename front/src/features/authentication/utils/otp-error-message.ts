import { HttpError } from "@/lib/http/http-error";
import {getAuthenticationErrorMessage} from "@/features/authentication/utils/authentication-error-message";

export function getOtpErrorMessage(error: unknown, operation: "issue" | "verify"): string {
    if (error instanceof HttpError) {
        if (error.status === 401 || error.status === 422) {
            return operation === "verify"
                ? "تأیید کد یا تکمیل عملیات ممکن نبود. اطلاعات را بررسی کنید."
                : "شماره موبایل واردشده معتبر نیست.";
        }
    }

    return getAuthenticationErrorMessage(error, "login");
}