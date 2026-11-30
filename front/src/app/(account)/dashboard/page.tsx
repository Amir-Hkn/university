import { Suspense } from "react";
import {AUTHENTICATION_ROUTES} from "@/features/authentication/config/authentication-routes";
import {guardRoute} from "@/features/authentication/server/route-guard";

async function DashboardRedirect() {
    await guardRoute(
        AUTHENTICATION_ROUTES.DASHBOARD,
    );
    return null;
}

const DashboardPage = ()=>  {
    return (
        <Suspense fallback={<p>Loading...</p>}>
            <DashboardRedirect />
        </Suspense>
    );
}

export default DashboardPage;
