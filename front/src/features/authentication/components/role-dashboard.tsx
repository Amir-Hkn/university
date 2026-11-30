import {notFound} from "next/navigation";
import {getRoutePolicy} from "@/features/authentication/utils/route-access";
import {getDashboardRoute} from "@/features/authentication/config/authentication-routes";
import {guardRoute, requireDashboardUser} from "@/features/authentication/server/route-guard";
import LogoutButton from "@/features/authentication/components/logout-button";

interface DashboardPageProps {
    params: Promise<{
        role: string;
    }>;
}

const RoleDashboard = async ({params}: DashboardPageProps) => {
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
            <header className="flex flex-wrap items-start justify-between gap-4 border-b pb-4">
                <div>
                    <h1 className="text-2xl font-bold">
                        Dashboard
                    </h1>

                    <p>Welcome, {user.name}</p>

                    <p>Role: {user.role}</p>
                </div>

                <LogoutButton />
            </header>
        </div>
    );
}

export default RoleDashboard;