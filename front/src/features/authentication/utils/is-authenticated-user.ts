import {USER_ROLES, USER_STATUSES} from "../constants/authentication.constants";
import type {AuthenticatedUser, UserRole} from "../types/authentication.types";

export function isUserRole(value: unknown): value is UserRole {
    return (
        typeof value === "string" && Object.values(USER_ROLES).some((role) => role === value)
    );
}

export function isAuthenticatedUser(value: unknown,): value is AuthenticatedUser {
    if (typeof value !== "object" || value === null) {
        return false;
    }

    const user = value as Record<string, unknown>;

    return (
        typeof user.id === "number" &&
        Number.isSafeInteger(user.id) &&
        user.id > 0 &&
        (typeof user.name === "string" || user.name === null) &&
        isUserRole(user.role) &&
        user.status === USER_STATUSES.ACTIVE
    );
}
