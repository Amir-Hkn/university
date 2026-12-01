export const USER_ROLES = {
    STUDENT: "student",
    TEACHER: "teacher",
    EDUCATION: "education",
    STORE_MANAGEMENT: "store_management",
    SITE_ADMIN: "site_admin",
    SUPPORT: "support",
} as const;

export const USER_STATUSES = {
    ACTIVE: "active",
    SUSPENDED: "suspended",
} as const;

export const AUTHENTICATION_ENDPOINTS = {
    CSRF_COOKIE: "/sanctum/csrf-cookie",
    LOGIN: "/api/auth/login",
    LOGOUT: "/api/auth/logout",
    SESSION: "/api/auth/session",
    REGISTER_OTP: "/api/auth/register/otp",
    REGISTER: "/api/auth/register",
    LOGIN_OTP: "/api/auth/login/otp",
    VERIFY_LOGIN_OTP: "/api/auth/login/otp/verify",
} as const;

export const OTP_CODE_LENGTH = 6;