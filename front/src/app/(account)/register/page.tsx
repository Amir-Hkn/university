import { Suspense } from "react";
import OtpPageContent from "@/features/authentication/components/otp-page-content";

export default function RegistrationPage() {
    return (
        <Suspense fallback={<p>در حال بررسی نشست کاربری...</p>}>
            <OtpPageContent mode="registration" />
        </Suspense>
    );
}