import { NextResponse } from "next/server";
import type { NextRequest } from "next/server";
import {AUTHENTICATION_ROUTES} from "@/features/authentication/config/authentication-routes";
import {getRoutePolicy} from "@/features/authentication/utils/route-access";
import {readSessionCookie} from "@/features/authentication/utils/session-cookie";

export function proxy(request: NextRequest) {
    const pathname = request.nextUrl.pathname;

    const policy = getRoutePolicy(pathname);

    if (policy.kind === "public" || policy.kind === "guest-only") {
        return NextResponse.next();
    }

    const cookie = request.headers.get("cookie");
    const sessionCookie = readSessionCookie(cookie);

    if (!sessionCookie) {
        const loginUrl = request.nextUrl.clone();

        loginUrl.pathname = AUTHENTICATION_ROUTES.LOGIN;
        loginUrl.search = "";

        const response = NextResponse.redirect(loginUrl);
        response.headers.set("Cache-Control", "private, no-store");
        return response;
    }
    return NextResponse.next();
}

export const config = {
    matcher: [
        "/dashboard/:path*",
    ],
};
