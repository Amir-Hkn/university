import {AUTHENTICATION_ROUTES} from "@/features/authentication/config/authentication-routes";
import {guardRoute} from "@/features/authentication/server/route-guard";
import LoginForm from "@/features/authentication/components/login-form";
import Link from "next/link";
import {Suspense} from "react";

const LoginPageContent = async () => {
    await guardRoute(AUTHENTICATION_ROUTES.LOGIN);

    return (
        <main className="min-h-dvh flex items-center justify-center px-4 py-8">
            <section className="w-full max-w-md rounded-xl border border-gray-200 bg-white p-8 shadow-sm">
                <h1 className="mb-2 text-center text-2xl font-bold">
                    ورود به حساب کاربری
                </h1>

                <p className="mb-8 text-center text-gray-500">
                    برای ورود به سامانه دانشگاه اطلاعات خود را وارد کنید.
                </p>

                <Suspense fallback={<p>Loading...</p>}>
                    <LoginForm />
                </Suspense>

                <nav className="mt-6 flex flex-col gap-3 text-center text-blue-600">
                    <Link href={AUTHENTICATION_ROUTES.OTP_LOGIN}>
                        ورود با کد یک‌بارمصرف
                    </Link>

                    <Link href={AUTHENTICATION_ROUTES.REGISTER}>
                        ثبت‌نام دانشجو
                    </Link>
                </nav>
            </section>
        </main>
    );
}

export default LoginPageContent;