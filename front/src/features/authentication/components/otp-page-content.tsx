import {Suspense} from "react";
import Link from "next/link";
import {AUTHENTICATION_ROUTES} from "@/features/authentication/config/authentication-routes";
import {guardRoute} from "@/features/authentication/server/route-guard";
import type {OtpMode} from "@/features/authentication/types/otp.types";
import OtpForm from "@/features/authentication/components/otp-form";

interface OtpPageContentProps {
    mode: OtpMode;
}

export default async function OtpPageContent({mode}: OtpPageContentProps) {
    const isRegistration = mode === "registration";

    await guardRoute(
        isRegistration
            ? AUTHENTICATION_ROUTES.REGISTER
            : AUTHENTICATION_ROUTES.OTP_LOGIN,
    );

    return (
        <main className="min-h-dvh flex items-center justify-center px-4 py-8">
            <section className="w-full max-w-md rounded-xl border border-gray-200 bg-white p-8 shadow-sm">
                <h1 className="mb-2 text-center text-2xl font-bold">
                    {isRegistration
                        ? "ثبت‌نام دانشجو"
                        : "ورود با کد یک‌بارمصرف"}
                </h1>

                <p className="mb-8 text-center text-gray-500">
                    شماره موبایل خود را وارد کنید.
                </p>

                <Suspense fallback={<p>Loading...</p>}>
                    <OtpForm mode={mode} />
                </Suspense>

                <nav className="mt-6 flex flex-col gap-3 text-center text-blue-600">
                    <Link href={AUTHENTICATION_ROUTES.LOGIN}>
                        ورود با رمز عبور
                    </Link>

                    {isRegistration ? (
                        <Link href={AUTHENTICATION_ROUTES.OTP_LOGIN}>
                            قبلاً ثبت‌نام کرده‌اید؟ ورود با کد تأیید
                        </Link>
                    ) : (
                        <Link href={AUTHENTICATION_ROUTES.REGISTER}>
                            ثبت‌نام دانشجو
                        </Link>
                    )}
                </nav>
            </section>
        </main>
    );
}