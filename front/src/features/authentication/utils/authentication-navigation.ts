import {AUTHENTICATION_ROUTES} from "@/features/authentication/config/authentication-routes";

export function navigateAfterLogin(): void {
    window.location.replace(AUTHENTICATION_ROUTES.DASHBOARD);
}

export function navigateAfterLogout(): void {
    window.location.replace(AUTHENTICATION_ROUTES.LOGIN);
}
