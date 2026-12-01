import { Suspense } from "react";
import OtpPageContent from "@/features/authentication/components/otp-page-content";

export default function OtpLoginPage() {
    return (
        <Suspense fallback={<p>در حال بررسی نشست کاربری...</p>}>
            <OtpPageContent mode="login" />
        </Suspense>
    );
}