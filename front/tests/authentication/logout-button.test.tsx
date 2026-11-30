import {
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import {
    render,
    screen,
    waitFor,
} from "@testing-library/react";

import userEvent from "@testing-library/user-event";

import LogoutButton from "@/features/authentication/components/logout-button";

import {
    logout,
} from "@/features/authentication/services/authentication.service";

import {
    navigateAfterLogout,
} from "@/features/authentication/utils/authentication-navigation";

import { HttpError } from "@/lib/http/http-error";

vi.mock(
    "@/features/authentication/services/authentication.service",
    () => ({
        logout: vi.fn(),
    }),
);

vi.mock(
    "@/features/authentication/utils/authentication-navigation",
    () => ({
        navigateAfterLogout: vi.fn(),
    }),
);

const logoutMock = vi.mocked(logout);

const navigateMock = vi.mocked(
    navigateAfterLogout,
);

beforeEach(() => {
    logoutMock.mockReset();
    navigateMock.mockReset();
});

describe("LogoutButton", () => {
    it("logs out and navigates to login", async () => {
        const user = userEvent.setup();

        logoutMock.mockResolvedValueOnce(undefined);

        render(<LogoutButton />);

        await user.click(
            screen.getByRole("button", {
                name: /خروج از حساب کاربری/,
            }),
        );

        await waitFor(() => {
            expect(logoutMock)
                .toHaveBeenCalledTimes(1);

            expect(navigateMock)
                .toHaveBeenCalledTimes(1);
        });
    });

    it("navigates to login when the session is already expired", async () => {
        const user = userEvent.setup();

        logoutMock.mockRejectedValueOnce(
            new HttpError(401),
        );

        render(<LogoutButton />);

        await user.click(
            screen.getByRole("button", {
                name: /خروج از حساب کاربری/,
            }),
        );

        await waitFor(() => {
            expect(navigateMock)
                .toHaveBeenCalledTimes(1);
        });
    });

    it.each([
        [419, "اعتبار درخواست منقضی شده است. دوباره تلاش کنید."],
        [503, "سرویس موقتاً در دسترس نیست."],
    ] as const)(
        "displays logout errors for HTTP status %i",
        async (status, message) => {
            const user = userEvent.setup();

            logoutMock.mockRejectedValueOnce(
                new HttpError(status),
            );

            render(<LogoutButton />);

            const button = screen.getByRole(
                "button",
                {
                    name: /خروج از حساب کاربری/,
                },
            );

            await user.click(button);

            expect(
                await screen.findByText(message),
            ).toBeInTheDocument();

            expect(button).toBeEnabled();

            expect(navigateMock)
                .not.toHaveBeenCalled();
        },
    );

    it("prevents duplicate logout requests", async () => {
        const user = userEvent.setup();

        logoutMock.mockImplementationOnce(
            () => new Promise<void>(() => {}),
        );

        render(<LogoutButton />);

        const button = screen.getByRole(
            "button",
            {
                name: /خروج از حساب کاربری/,
            },
        );

        await user.click(button);

        await waitFor(() => {
            expect(button).toBeDisabled();
        });

        await user.click(button);

        expect(logoutMock)
            .toHaveBeenCalledTimes(1);

        expect(navigateMock)
            .not.toHaveBeenCalled();
    });
});
