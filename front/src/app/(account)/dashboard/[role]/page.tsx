import { Suspense } from "react";
import RoleDashboard from "@/features/authentication/components/role-dashboard";

interface DashboardPageProps {
    params: Promise<{
        role: string;
    }>;
}

export default function RoleDashboardPage(props: DashboardPageProps) {
    return (
        <Suspense fallback={<p>Loading...</p>}>
            <RoleDashboard {...props} />
        </Suspense>
    );
}
