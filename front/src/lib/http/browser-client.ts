import { getCsrfToken } from "./csrf";
import { HttpError } from "./http-error";

type HttpMethod =
    | "GET"
    | "POST"
    | "PUT"
    | "PATCH"
    | "DELETE"
    | "HEAD"
    | "OPTIONS";

interface BrowserRequestOptions {
    method?: HttpMethod;
    body?: unknown;
    signal?: AbortSignal;
}

const SAFE_METHODS: readonly HttpMethod[] = [
    "GET",
    "HEAD",
    "OPTIONS",
];

function resolveApiUrl(path: string): URL {
    const apiUrl = process.env.NEXT_PUBLIC_API_URL;

    if (!apiUrl) {
        throw new Error("NEXT_PUBLIC_API_URL is not configured.",);
    }

    const baseUrl = new URL(apiUrl, window.location.origin);
    const url = new URL(path, baseUrl);

    if (!["http:", "https:"].includes(baseUrl.protocol) || !path.startsWith("/") || url.origin !== baseUrl.origin) {
        throw new Error("Invalid API endpoint.");
    }

    return url;
}

export async function browserRequest(path: string, options: BrowserRequestOptions = {}): Promise<Response> {
    if (typeof window === "undefined") {
        throw new Error("browserRequest can only run in the browser.",);
    }

    const url = resolveApiUrl(path);

    const {
        method = "GET",
        body,
        signal,
    } = options;

    const headers = new Headers({Accept: "application/json"});

    if (body !== undefined) {
        headers.set("Content-Type", "application/json");
    }

    if (!SAFE_METHODS.includes(method)) {
        const csrfToken = getCsrfToken();

        if (!csrfToken) {
            throw new Error(
                "CSRF token is missing or invalid.",
            );
        }

        headers.set("X-XSRF-TOKEN", csrfToken);
    }

    const response = await fetch(url.toString(), {
        method,
        headers,
        credentials: "include",
        cache: "no-store",
        redirect: "error",
        body:
            body !== undefined
                ? JSON.stringify(body)
                : undefined,
        signal,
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
