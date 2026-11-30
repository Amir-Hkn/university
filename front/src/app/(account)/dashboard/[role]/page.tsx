import { Suspense } from "react";
import { notFound } from "next/navigation";
import {getDashboardRoute} from "@/features/authentication/config/authentication-routes";
import {getRoutePolicy} from "@/features/authentication/utils/route-access";
import {guardRoute, requireDashboardUser} from "@/features/authentication/server/route-guard";

interface DashboardPageProps {
    params: Promise<{
        role: string;
    }>;
}

async function RoleDashboard({params}: DashboardPageProps) {
    const { role } = await params;

    if (!/^[a-z][a-z-]*$/.test(role)) {
        notFound();
    }

    const pathname = `/dashboard/${role}`;
    const policy = getRoutePolicy(pathname);

    if (policy.kind !== "role-based" || getDashboardRoute(policy.role) !== pathname) {
        await guardRoute(pathname);
        notFound();
    }

    const user = await requireDashboardUser(policy.role);

    return (
        <div className="container mx-auto px-4 py-8">
            <h1>Dashboard</h1>

            <p>Welcome, {user.name}</p>

            <p>Role: {user.role}</p>
        </div>
    );
}

export default function RoleDashboardPage(props: DashboardPageProps) {
    return (
        <Suspense fallback={<p>Loading...</p>}>
            <RoleDashboard {...props} />
        </Suspense>
    );
}
