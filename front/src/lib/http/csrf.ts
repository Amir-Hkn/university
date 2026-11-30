const CSRF_COOKIE_NAME = "XSRF-TOKEN";

export function getCsrfToken(cookieString: string = document.cookie): string | null {
    const prefix = `${CSRF_COOKIE_NAME}=`;

    const cookie = cookieString
        .split(";")
        .map((item) => item.trim())
        .find((item) => item.startsWith(prefix));

    if (!cookie) {
        return null;
    }

    const encodedToken = cookie.slice(prefix.length);

    if (!encodedToken) {
        return null;
    }

    try {
        return decodeURIComponent(encodedToken);
    } catch {
        return null;
    }
}
