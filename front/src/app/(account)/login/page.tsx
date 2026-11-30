import {Suspense} from "react";
import LoginPageContent from "@/features/authentication/components/login-page-content";


const AccountLogin = () => {
    return (
        <Suspense fallback={<p>در حال بررسی نشست کاربری...</p>}>
            <LoginPageContent />
        </Suspense>
    );
};

export default AccountLogin;