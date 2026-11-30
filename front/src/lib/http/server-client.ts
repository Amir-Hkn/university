import "server-only";
import {HttpError} from "@/lib/http/http-error";

interface ServerRequestOptions {
    sessionCookie: string;
}

const REQUEST_TIMEOUT_MS = 5000;

function resolveInternalApiUrl(path: string): URL {
    const apiUrl = process.env.API_INTERNAL_URL;

    if (!apiUrl) {
        throw new Error(
            "API_INTERNAL_URL is not configured.",
        );
    }

    const baseUrl = new URL(apiUrl);
    const url = new URL(path, baseUrl);

    if (
        !["http:", "https:"].includes(baseUrl.protocol) ||
        baseUrl.username ||
        baseUrl.password ||
        !path.startsWith("/") ||
        url.origin !== baseUrl.origin
    ) {
        throw new Error("Invalid internal API endpoint.");
    }

    return url;
}

export async function serverRequest(
    path: string,
    options: ServerRequestOptions,
): Promise<Response> {
    const url = resolveInternalApiUrl(path);

    const appOrigin = process.env.APP_ORIGIN;

    if (!appOrigin) {
        throw new Error("APP_ORIGIN is not configured.");
    }

    const headers = new Headers({
        Accept: "application/json",
        Origin: appOrigin,
        Cookie: options.sessionCookie,
    });

    const response = await fetch(url.toString(), {
        method: "GET",
        headers,
        cache: "no-store",
        redirect: "error",
        signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
    });

    if (!response.ok) {
        const payload: unknown = await response
            .json()
            .catch(() => null);

        throw new HttpError(
            response.status,
            payload,
        );
    }

    return response;
}
