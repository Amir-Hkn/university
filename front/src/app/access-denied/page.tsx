import Link from "next/link";
import LogoutButton from "@/features/authentication/components/logout-button";
import {Suspense} from "react";

const AccessDenied = () => {
    return (
        <main className="container mx-auto px-4 py-8">
            <h1 className="text-2xl font-bold">
                دسترسی غیرمجاز
            </h1>

            <p className="my-4">
                شما مجوز دسترسی به این بخش را ندارید.
            </p>

            <div className="flex flex-col items-start gap-4">
                <Suspense fallback={<p>Loading...</p>}>
                    <LogoutButton />
                </Suspense>

                <Link href="/">
                    بازگشت به صفحه اصلی
                </Link>
            </div>
        </main>
    );
};

export default AccessDenied;