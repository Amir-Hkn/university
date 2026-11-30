import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import {
    fireEvent,
    render,
    screen,
    waitFor,
} from "@testing-library/react";

import userEvent from "@testing-library/user-event";

import LoginForm from "@/features/authentication/components/login-form";

import {
    login,
} from "@/features/authentication/services/authentication.service";

import {
    navigateAfterLogin,
} from "@/features/authentication/utils/authentication-navigation";

import { HttpError } from "@/lib/http/http-error";

vi.mock(
    "@/features/authentication/services/authentication.service",
    () => ({
        login: vi.fn(),
    }),
);

vi.mock(
    "@/features/authentication/utils/authentication-navigation",
    () => ({
        navigateAfterLogin: vi.fn(),
    }),
);

const loginMock = vi.mocked(login);

const navigateMock = vi.mocked(
    navigateAfterLogin,
);

const credentials = {
    identifier: "student@example.com",
    password: "test-password",
};

function fillLoginForm(): void {
    fireEvent.change(
        screen.getByLabelText(/ایمیل یا شماره موبایل/),
        {
            target: {
                value: credentials.identifier,
            },
        },
    );

    fireEvent.change(
        screen.getByLabelText(/رمز عبور/),
        {
            target: {
                value: credentials.password,
            },
        },
    );
}

beforeEach(() => {
    loginMock.mockReset();
    navigateMock.mockReset();

    if (!window.matchMedia) {
        vi.stubGlobal(
            "matchMedia",
            vi.fn().mockImplementation(
                (query: string) => ({
                    matches: false,
                    media: query,
                    onchange: null,
                    addListener: vi.fn(),
                    removeListener: vi.fn(),
                    addEventListener: vi.fn(),
                    removeEventListener: vi.fn(),
                    dispatchEvent: vi.fn(),
                }),
            ),
        );
    }
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe("LoginForm", () => {
    it("submits credentials and navigates after successful login", async () => {
        const user = userEvent.setup();

        loginMock.mockResolvedValueOnce(undefined);

        render(<LoginForm />);

        fillLoginForm();

        await user.click(
            screen.getByRole("button", {
                name: /ورود به حساب کاربری/,
            }),
        );

        await waitFor(() => {
            expect(loginMock)
                .toHaveBeenCalledExactlyOnceWith(
                    credentials,
                );

            expect(navigateMock)
                .toHaveBeenCalledTimes(1);
        });
    });

    it("navigates to the dashboard when already authenticated", async () => {
        const user = userEvent.setup();

        loginMock.mockRejectedValueOnce(
            new HttpError(409),
        );

        render(<LoginForm />);

        fillLoginForm();

        await user.click(
            screen.getByRole("button", {
                name: /ورود به حساب کاربری/,
            }),
        );

        await waitFor(() => {
            expect(navigateMock)
                .toHaveBeenCalledTimes(1);
        });
    });

    it.each([
        [401, "نام کاربری یا رمز عبور صحیح نیست."],
        [419, "اعتبار درخواست منقضی شده است. دوباره تلاش کنید."],
        [422, "اطلاعات واردشده معتبر نیست."],
        [429, "تعداد درخواست‌ها بیش از حد مجاز است. کمی بعد تلاش کنید."],
        [503, "سرویس موقتاً در دسترس نیست."],
    ] as const)(
        "displays login errors for HTTP status %i",
        async (status, message) => {
            const user = userEvent.setup();

            loginMock.mockRejectedValueOnce(
                new HttpError(status),
            );

            render(<LoginForm />);

            fillLoginForm();

            const submitButton = screen.getByRole(
                "button",
                {
                    name: /ورود به حساب کاربری/,
                },
            );

            await user.click(submitButton);

            expect(
                await screen.findByText(message),
            ).toBeInTheDocument();

            expect(submitButton).toBeEnabled();

            expect(navigateMock)
                .not.toHaveBeenCalled();
        },
    );

    it("does not submit an empty form", async () => {
        const user = userEvent.setup();

        render(<LoginForm />);

        await user.click(
            screen.getByRole("button", {
                name: /ورود به حساب کاربری/,
            }),
        );

        expect(
            await screen.findByText(
                "نام کاربری را وارد کنید.",
            ),
        ).toBeInTheDocument();

        expect(
            await screen.findByText(
                "رمز عبور را وارد کنید.",
            ),
        ).toBeInTheDocument();

        expect(loginMock)
            .not.toHaveBeenCalled();
    });

    it("prevents duplicate submissions while login is pending", async () => {
        const user = userEvent.setup();

        loginMock.mockImplementationOnce(
            () => new Promise<void>(() => {}),
        );

        render(<LoginForm />);

        fillLoginForm();

        const submitButton = screen.getByRole(
            "button",
            {
                name: /ورود به حساب کاربری/,
            },
        );

        await user.click(submitButton);

        await waitFor(() => {
            expect(loginMock)
                .toHaveBeenCalledTimes(1);

            expect(submitButton).toBeDisabled();
        });

        await user.click(submitButton);

        fireEvent.submit(
            screen.getByRole("form", {
                name: "فرم ورود",
            }),
        );

        expect(loginMock)
            .toHaveBeenCalledTimes(1);

        expect(navigateMock)
            .not.toHaveBeenCalled();
    });
});
