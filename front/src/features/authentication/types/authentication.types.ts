import {USER_ROLES, USER_STATUSES} from "../constants/authentication.constants";

export type UserRole = (typeof USER_ROLES)[keyof typeof USER_ROLES];

export type UserStatus = (typeof USER_STATUSES)[keyof typeof USER_STATUSES];

export interface LoginCredentials {
    identifier: string;
    password: string;
}

export interface AuthenticatedUser {
    id: number;
    name: string | null;
    role: UserRole;
    status: typeof USER_STATUSES.ACTIVE;
}

export type AuthenticationSession =
    | {
    status: "authenticated";
    user: AuthenticatedUser;
}
    | {
    status: "unauthenticated";
    user: null;
}
    | {
    status: "forbidden";
    user: null;
};
