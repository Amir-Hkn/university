import {
    AUTHENTICATION_ROUTES,
    GUEST_ONLY_ROUTES,
    PROTECTED_ROUTE_PREFIXES,
    ROLE_DASHBOARD_ROUTES,
    getDashboardRoute,
} from "@/features/authentication/config/authentication-routes";
import type {AuthenticationSession, UserRole} from "@/features/authentication/types/authentication.types";

export type RoutePolicy =
    | { kind: "public" }
    | { kind: "guest-only" }
    | { kind: "dashboard-entry" }
    | { kind: "role-based"; role: UserRole }
    | { kind: "unregistered-protected" };

export type RouteAccessDecision =
    | { action: "allow" }
    | { action: "redirect"; destination: string }
    | {
    action: "deny";
    reason:
        | "forbidden-session"
        | "unregistered-protected-route";
};

function normalizePathname(pathname: string): string {
    return pathname.replace(/\/+$/, "") || "/";
}

function matchesRoutePrefix(pathname: string, prefix: string): boolean {
    return (
        pathname === prefix ||
        pathname.startsWith(`${prefix}/`)
    );
}

export function getRoutePolicy(pathname: string): RoutePolicy {
    const normalizedPath = normalizePathname(pathname);

    if (GUEST_ONLY_ROUTES.some((route) => route === normalizedPath)) {
        return { kind: "guest-only" };
    }

    if (normalizedPath === AUTHENTICATION_ROUTES.DASHBOARD) {
        return { kind: "dashboard-entry" };
    }

    const roles = Object.keys(ROLE_DASHBOARD_ROUTES) as UserRole[];

    for (const role of roles) {
        if (matchesRoutePrefix(normalizedPath, ROLE_DASHBOARD_ROUTES[role])) {
            return {
                kind: "role-based",
                role,
            };
        }
    }

    if (
        PROTECTED_ROUTE_PREFIXES.some(
            (prefix) =>
                matchesRoutePrefix(
                    normalizedPath,
                    prefix,
                ),
        )
    ) {
        return {
            kind: "unregistered-protected",
        };
    }

    return { kind: "public" };
}

export function resolveRouteAccess(pathname: string, session: AuthenticationSession): RouteAccessDecision {
    const policy = getRoutePolicy(pathname);

    if (policy.kind === "public") {
        return { action: "allow" };
    }

    if (session.status === "forbidden") {
        return {
            action: "deny",
            reason: "forbidden-session",
        };
    }

    if (policy.kind === "guest-only") {
        if (session.status === "authenticated") {
            return {
                action: "redirect",
                destination: getDashboardRoute(
                    session.user.role,
                ),
            };
        }

        return { action: "allow" };
    }

    if (session.status === "unauthenticated") {
        return {
            action: "redirect",
            destination: AUTHENTICATION_ROUTES.LOGIN,
        };
    }

    if (policy.kind === "dashboard-entry") {
        return {
            action: "redirect",
            destination: getDashboardRoute(
                session.user.role,
            ),
        };
    }

    if (policy.kind === "unregistered-protected") {
        return {
            action: "deny",
            reason: "unregistered-protected-route",
        };
    }

    if (policy.role !== session.user.role) {
        return {
            action: "redirect",
            destination: getDashboardRoute(
                session.user.role,
            ),
        };
    }

    return { action: "allow" };
}
