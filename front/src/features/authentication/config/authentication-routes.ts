import {USER_ROLES} from "@/features/authentication/constants/authentication.constants";
import type {UserRole} from "@/features/authentication/types/authentication.types";

export const AUTHENTICATION_ROUTES = {
    LOGIN: "/login",
    OTP_LOGIN: "/login/otp",
    REGISTER: "/register",
    DASHBOARD: "/dashboard",
    ACCESS_DENIED: "/access-denied",
} as const;

export const GUEST_ONLY_ROUTES = [
    AUTHENTICATION_ROUTES.LOGIN,
    AUTHENTICATION_ROUTES.OTP_LOGIN,
    AUTHENTICATION_ROUTES.REGISTER,
] as const;

export const PROTECTED_ROUTE_PREFIXES = [
    AUTHENTICATION_ROUTES.DASHBOARD,
] as const;

export const ROLE_DASHBOARD_ROUTES = {
    [USER_ROLES.STUDENT]: "/dashboard/student",
    [USER_ROLES.TEACHER]: "/dashboard/teacher",
    [USER_ROLES.EDUCATION]: "/dashboard/education",
    [USER_ROLES.STORE_MANAGEMENT]: "/dashboard/store-management",
    [USER_ROLES.SITE_ADMIN]: "/dashboard/admin",
    [USER_ROLES.SUPPORT]: "/dashboard/support",
} as const satisfies Record<UserRole, string>;

export function getDashboardRoute(
    role: UserRole,
): string {
    return ROLE_DASHBOARD_ROUTES[role];
}
