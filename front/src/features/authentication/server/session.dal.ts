import "server-only";

import { cache } from "react";
import { headers } from "next/headers";
import { serverRequest } from "@/lib/http/server-client";
import { HttpError } from "@/lib/http/http-error";
import type {AuthenticationSession} from "@/features/authentication/types/authentication.types";
import {AUTHENTICATION_ENDPOINTS} from "@/features/authentication/constants/authentication.constants";
import {InvalidSessionResponseError} from "@/features/authentication/errors/invalid-session-response.error";
import {isAuthenticatedUser} from "@/features/authentication/utils/is-authenticated-user";

async function getSessionCookie(): Promise<string | null> {
    const cookieName = process.env.AUTH_SESSION_COOKIE_NAME;

    if (!cookieName) {
        throw new Error("AUTH_SESSION_COOKIE_NAME is not configured.",);
    }

    const requestHeaders = await headers();
    const cookieHeader = requestHeaders.get("cookie");

    if (!cookieHeader) {
        return null;
    }

    const prefix = `${cookieName}=`;

    const matchingCookies = cookieHeader
        .split(";")
        .map((cookie) => cookie.trim())
        .filter((cookie) => cookie.startsWith(prefix));

    if (matchingCookies.length !== 1) {
        return null;
    }

    const sessionCookie = matchingCookies[0];

    if (sessionCookie.length === prefix.length) {
        return null;
    }

    return sessionCookie;
}

export const verifySession = cache(
    async function verifySession(): Promise<AuthenticationSession> {
        const sessionCookie = await getSessionCookie();

        if (!sessionCookie) {
            return {
                status: "unauthenticated",
                user: null,
            };
        }

        try {
            const response = await serverRequest(
                AUTHENTICATION_ENDPOINTS.SESSION,
                { sessionCookie },
            );

            const data: unknown = await response
                .json()
                .catch((error: unknown) => {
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
                user: {
                    id: data.id,
                    name: data.name,
                    role: data.role,
                    status: data.status,
                },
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
    },
);
