import { browserRequest } from "@/lib/http/browser-client";
import { HttpError } from "@/lib/http/http-error";
import {AUTHENTICATION_ENDPOINTS} from "@/features/authentication/constants/authentication.constants";
import {AuthenticationSession, LoginCredentials} from "@/features/authentication/types/authentication.types";
import {InvalidSessionResponseError} from "@/features/authentication/errors/invalid-session-response.error";
import {isAuthenticatedUser} from "@/features/authentication/utils/is-authenticated-user";

export async function initializeCsrfCookie(signal?: AbortSignal): Promise<void> {
    await browserRequest(
        AUTHENTICATION_ENDPOINTS.CSRF_COOKIE,
        { signal },
    );
}

export async function login(credentials: LoginCredentials, signal?: AbortSignal): Promise<void> {
    await initializeCsrfCookie(signal);

    await browserRequest(
        AUTHENTICATION_ENDPOINTS.LOGIN,
        {
            method: "POST",
            body: credentials,
            signal,
        },
    );
}

export async function logout(signal?: AbortSignal): Promise<void> {
    await initializeCsrfCookie(signal);

    await browserRequest(
        AUTHENTICATION_ENDPOINTS.LOGOUT,
        {
            method: "POST",
            signal,
        },
    );
}

export async function getAuthenticatedUser(signal?: AbortSignal): Promise<AuthenticationSession> {
    try {
        const response = await browserRequest(
            AUTHENTICATION_ENDPOINTS.SESSION,
            { signal },
        );

        const data: unknown = await response.json().catch((error: unknown) => {
            if (error instanceof SyntaxError) {
                throw new InvalidSessionResponseError();
            }
            throw error;
        });

        if (!isAuthenticatedUser(data)) {
            throw new InvalidSessionResponseError();
        }

        return {
            status: "authenticated",
            user: data,
        };
    } catch (error) {
        if (error instanceof HttpError) {
            if (error.status === 401) {
                return {
                    status: "unauthenticated",
                    user: null,
                };
            }

            if (error.status === 403) {
                return {
                    status: "forbidden",
                    user: null,
                };
            }
        }

        throw error;
    }
}
