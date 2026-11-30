import "server-only";

import { redirect } from "next/navigation";
import {AUTHENTICATION_ROUTES, getDashboardRoute} from "@/features/authentication/config/authentication-routes";
import {getRoutePolicy, resolveRouteAccess} from "@/features/authentication/utils/route-access";
import type {AuthenticatedUser, AuthenticationSession, UserRole} from "@/features/authentication/types/authentication.types";
import { verifySession } from "@/features/authentication/server/session.dal";

export async function guardRoute(pathname: string): Promise<AuthenticationSession> {
    const policy = getRoutePolicy(pathname);

    if (policy.kind === "public") {
        throw new Error("Route guard requires a registered authentication route.",);
    }

    const session = await verifySession();

    const decision = resolveRouteAccess(
        pathname,
        session,
    );

    switch (decision.action) {
        case "allow":
            return session;

        case "redirect":
            redirect(decision.destination);

        case "deny":
            redirect(
                AUTHENTICATION_ROUTES.ACCESS_DENIED,
            );
    }
}

export async function requireDashboardUser(role: UserRole): Promise<AuthenticatedUser> {
    const session = await guardRoute(getDashboardRoute(role));

    if (session.status !== "authenticated" || session.user.role !== role) {
        redirect(AUTHENTICATION_ROUTES.ACCESS_DENIED);
    }

    return session.user;
}
