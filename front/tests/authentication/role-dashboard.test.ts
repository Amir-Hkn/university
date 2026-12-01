// @vitest-environment node

import {
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import { notFound } from "next/navigation";
import RoleDashboard from "@/features/authentication/components/role-dashboard";
import {guardRoute, requireDashboardUser} from "@/features/authentication/server/route-guard";
import { renderToStaticMarkup } from "react-dom/server";

vi.mock("next/navigation", () => ({
    notFound: vi.fn((): never => {
        throw new Error("NOT_FOUND");
    }),
}));

vi.mock(
    "@/features/authentication/server/route-guard",
    () => ({
        guardRoute: vi.fn(),
        requireDashboardUser: vi.fn(),
    }),
);

vi.mock(
    "@/features/authentication/components/logout-button",
    () => ({
        default: () => null,
    }),
);

const notFoundMock = vi.mocked(notFound);
const guardMock = vi.mocked(guardRoute);
const requireUserMock = vi.mocked(requireDashboardUser);

beforeEach(() => {
    notFoundMock.mockClear();
    guardMock.mockReset();
    requireUserMock.mockReset();
});

describe("RoleDashboard routing", () => {
    it.each([
        "login",
        "unknown",
        "student-admin",
        "student123",
        "Student",
        "store_management",
        "",
    ])("returns not found for invalid dashboard role: %s", async (role) => {
        await expect(
            RoleDashboard({
                params: Promise.resolve({ role }),
            }),
        ).rejects.toThrow("NOT_FOUND");

        expect(notFoundMock)
            .toHaveBeenCalledTimes(1);

        expect(guardMock)
            .not.toHaveBeenCalled();

        expect(requireUserMock)
            .not.toHaveBeenCalled();
    });

    it.each([
        ["student", "student"],
        ["teacher", "teacher"],
        ["education", "education"],
        ["store-management", "store_management"],
        ["admin", "site_admin"],
        ["support", "support"],
    ] as const)(
        "requires authorization for dashboard %s",
        async (route, role) => {
            requireUserMock.mockResolvedValueOnce({
                id: 1,
                name: "Test User",
                role,
                status: "active",
            });

            await expect(
                RoleDashboard({
                    params: Promise.resolve({
                        role: route,
                    }),
                }),
            ).resolves.toBeDefined();

            expect(requireUserMock)
                .toHaveBeenCalledExactlyOnceWith(role);

            expect(notFoundMock)
                .not.toHaveBeenCalled();
        },
    );

    it("does not bypass dashboard authorization", async () => {
        const error = new Error(
            "REDIRECT:/dashboard/student",
        );

        requireUserMock.mockRejectedValueOnce(error);

        await expect(
            RoleDashboard({
                params: Promise.resolve({
                    role: "teacher",
                }),
            }),
        ).rejects.toBe(error);

        expect(requireUserMock)
            .toHaveBeenCalledExactlyOnceWith("teacher");

        expect(notFoundMock)
            .not.toHaveBeenCalled();
    });

    it("renders a dashboard for a mobile-only student", async () => {
        requireUserMock.mockResolvedValueOnce({
            id: 1,
            name: null,
            role: "student",
            status: "active",
        });

        const page = await RoleDashboard({
            params: Promise.resolve({
                role: "student",
            }),
        });

        expect(renderToStaticMarkup(page))
            .toContain("کاربر گرامی");
    });
});
