export function readSessionCookie(cookieHeader: string | null): string | null {
    const cookieName = process.env.AUTH_SESSION_COOKIE_NAME;

    if (!cookieName) {
        throw new Error("AUTH_SESSION_COOKIE_NAME is not configured.",);
    }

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
