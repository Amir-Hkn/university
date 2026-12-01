import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from "vitest";

import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from "@testing-library/react";

import OtpForm from "@/features/authentication/components/otp-form";
import {
    requestOtp,
    verifyOtp,
} from "@/features/authentication/services/otp.service";
import {
    navigateAfterLogin,
} from "@/features/authentication/utils/authentication-navigation";
import { HttpError } from "@/lib/http/http-error";

vi.mock(
    "@/features/authentication/services/otp.service",
    () => ({
        requestOtp: vi.fn(),
        verifyOtp: vi.fn(),
    }),
);

vi.mock(
    "@/features/authentication/utils/authentication-navigation",
    () => ({
        navigateAfterLogin: vi.fn(),
    }),
);

const requestMock = vi.mocked(requestOtp);
const verifyMock = vi.mocked(verifyOtp);
const navigateMock = vi.mocked(navigateAfterLogin);

const contextId = "123e4567-e89b-42d3-a456-426614174000";

function createChallenge(id = contextId) {
    return {
        contextId: id,
        expiresAt: Date.now() + 120000,
        resendAvailableAt: Date.now() + 60000,
    };
}

function submitForm() {
    fireEvent.submit(
        screen.getByRole("form", {
            name: "فرم کد یک‌بارمصرف",
        }),
    );
}

function fillMobile(value = "09121234567") {
    fireEvent.change(
        screen.getByLabelText("شماره موبایل"),
        { target: { value } },
    );
}

function fillCode(value = "004218") {
    fireEvent.change(
        screen.getByLabelText("کد تأیید"),
        { target: { value } },
    );
}

beforeEach(() => {
    requestMock.mockReset();
    verifyMock.mockReset();
    navigateMock.mockReset();

    if (!window.matchMedia) {
        vi.stubGlobal("matchMedia", vi.fn((query: string) => ({
            matches: false,
            media: query,
            onchange: null,
            addListener: vi.fn(),
            removeListener: vi.fn(),
            addEventListener: vi.fn(),
            removeEventListener: vi.fn(),
            dispatchEvent: vi.fn(),
        })));
    }
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe("OtpForm", () => {
    it.each(["registration", "login"] as const)(
        "requests an OTP for %s",
        async (mode) => {
            requestMock.mockResolvedValueOnce(createChallenge());

            render(<OtpForm mode={mode} />);

            fillMobile("۰۹۱۲۱۲۳۴۵۶۷");

            submitForm();

            expect(await screen.findByLabelText("کد تأیید"))
                .toBeInTheDocument();

            expect(requestMock)
                .toHaveBeenCalledExactlyOnceWith(
                    mode,
                    "+989121234567",
                );

            expect(screen.getByRole("button", {
                name: /ارسال مجدد تا/,
            })).toBeDisabled();
        },
    );

    it("rejects invalid mobile numbers", async () => {
        render(<OtpForm mode="registration" />);

        fillMobile("123");
        submitForm();

        expect(await screen.findByText(
            "شماره موبایل معتبر وارد کنید.",
        )).toBeInTheDocument();

        expect(requestMock).not.toHaveBeenCalled();
    });

    it("completes registration without creating a login session", async () => {
        requestMock.mockResolvedValueOnce(createChallenge());
        verifyMock.mockResolvedValueOnce(undefined);

        render(<OtpForm mode="registration" />);

        fillMobile();
        submitForm();

        await screen.findByLabelText("کد تأیید");

        fillCode("۰۰۴۲۱۸");
        submitForm();

        expect(await screen.findByText(
            "ثبت‌نام با موفقیت انجام شد.",
        )).toBeInTheDocument();

        expect(verifyMock)
            .toHaveBeenCalledExactlyOnceWith("registration", {
                mobile: "+989121234567",
                context_id: contextId,
                code: "004218",
            });

        expect(screen.getByRole("link", {
            name: "ورود به حساب کاربری",
        })).toHaveAttribute("href", "/login/otp");

        expect(navigateMock).not.toHaveBeenCalled();
    });

    it("navigates to the dashboard after OTP login", async () => {
        requestMock.mockResolvedValueOnce(createChallenge());
        verifyMock.mockResolvedValueOnce(undefined);

        render(<OtpForm mode="login" />);

        fillMobile();
        submitForm();

        await screen.findByLabelText("کد تأیید");

        fillCode();
        submitForm();

        await waitFor(() => {
            expect(verifyMock)
                .toHaveBeenCalledExactlyOnceWith("login", {
                    mobile: "+989121234567",
                    context_id: contextId,
                    code: "004218",
                });

            expect(navigateMock).toHaveBeenCalledTimes(1);
        });
    });

    it("handles an existing authenticated session", async () => {
        requestMock.mockResolvedValueOnce(createChallenge());

        verifyMock.mockRejectedValueOnce(new HttpError(409));

        render(<OtpForm mode="login" />);

        fillMobile();
        submitForm();

        await screen.findByLabelText("کد تأیید");

        fillCode();
        submitForm();

        await waitFor(() => {
            expect(navigateMock).toHaveBeenCalledTimes(1);
        });
    });

    it("rejects malformed OTP codes before submitting", async () => {
        requestMock.mockResolvedValueOnce(createChallenge());

        render(<OtpForm mode="registration" />);

        fillMobile();
        submitForm();

        await screen.findByLabelText("کد تأیید");

        fillCode("12345");
        submitForm();

        expect(await screen.findByText(
            "کد تأیید شش‌رقمی را وارد کنید.",
        )).toBeInTheDocument();

        expect(verifyMock).not.toHaveBeenCalled();
    });

    it("displays generic verification errors", async () => {
        requestMock.mockResolvedValueOnce(createChallenge());

        verifyMock.mockRejectedValueOnce(new HttpError(401));

        render(<OtpForm mode="login" />);

        fillMobile();
        submitForm();

        await screen.findByLabelText("کد تأیید");

        fillCode();
        submitForm();

        expect(await screen.findByText(
            "تأیید کد یا تکمیل عملیات ممکن نبود. اطلاعات را بررسی کنید.",
        )).toBeInTheDocument();

        expect(screen.getByLabelText("کد تأیید"))
            .toHaveValue("");

        expect(navigateMock).not.toHaveBeenCalled();
    });

    it("handles rate limit errors without automatic retry", async () => {
        requestMock.mockRejectedValueOnce(new HttpError(429));

        render(<OtpForm mode="registration" />);

        fillMobile();
        submitForm();

        expect(await screen.findByText(
            "تعداد درخواست‌ها بیش از حد مجاز است. کمی بعد تلاش کنید.",
        )).toBeInTheDocument();

        expect(requestMock).toHaveBeenCalledTimes(1);
    });

    it("prevents duplicate issuance while a request is pending", async () => {
        requestMock.mockImplementationOnce(
            () => new Promise(() => {}),
        );

        render(<OtpForm mode="registration" />);

        fillMobile();
        submitForm();
        submitForm();

        expect(requestMock).toHaveBeenCalledTimes(1);

        expect(screen.getByRole("button", {
            name: /دریافت کد تأیید/,
        })).toBeDisabled();
    });

    it("prevents duplicate OTP verification while pending", async () => {
        requestMock.mockResolvedValueOnce(createChallenge());

        verifyMock.mockImplementationOnce(
            () => new Promise(() => {}),
        );

        render(<OtpForm mode="login" />);

        fillMobile();
        submitForm();

        await screen.findByLabelText("کد تأیید");

        fillCode();
        submitForm();
        submitForm();

        expect(verifyMock).toHaveBeenCalledTimes(1);
    });

    it("resets the challenge when changing mobile", async () => {
        requestMock.mockResolvedValueOnce(createChallenge());

        render(<OtpForm mode="registration" />);

        fillMobile();
        submitForm();

        await screen.findByLabelText("کد تأیید");

        fillCode();

        fireEvent.click(screen.getByRole("button", {
            name: "تغییر شماره موبایل",
        }));

        expect(screen.getByLabelText("شماره موبایل"))
            .toBeInTheDocument();

        expect(screen.queryByLabelText("کد تأیید"))
            .not.toBeInTheDocument();
    });

    it("disables verification at the expiration boundary", async () => {
        vi.useFakeTimers({
            toFake: ["Date", "setInterval", "clearInterval"],
        });

        requestMock.mockResolvedValueOnce(createChallenge());

        render(<OtpForm mode="registration" />);

        fillMobile();

        await act(async () => {
            submitForm();
        });

        fillCode();

        act(() => {
            vi.advanceTimersByTime(120000);
        });

        expect(screen.getByRole("button", {
            name: "تکمیل ثبت‌نام",
        })).toBeDisabled();

        submitForm();

        expect(verifyMock).not.toHaveBeenCalled();
    });

    it("replaces the context when an OTP is resent", async () => {
        vi.useFakeTimers({
            toFake: ["Date", "setInterval", "clearInterval"],
        });

        const nextContext =
            "223e4567-e89b-42d3-a456-426614174000";

        requestMock
            .mockResolvedValueOnce(createChallenge())
            .mockImplementationOnce(async () =>
                createChallenge(nextContext),
            );

        verifyMock.mockResolvedValueOnce(undefined);

        render(<OtpForm mode="registration" />);

        fillMobile();

        await act(async () => {
            submitForm();
        });

        fillCode("004218");

        act(() => {
            vi.advanceTimersByTime(60000);
        });

        await act(async () => {
            fireEvent.click(screen.getByRole("button", {
                name: "ارسال مجدد کد",
            }));
        });

        expect(requestMock).toHaveBeenCalledTimes(2);

        expect(screen.getByLabelText("کد تأیید"))
            .toHaveValue("");

        fillCode("123456");

        await act(async () => {
            submitForm();
        });

        expect(verifyMock).toHaveBeenCalledWith(
            "registration",
            {
                mobile: "+989121234567",
                context_id: nextContext,
                code: "123456",
            },
        );
    });
});