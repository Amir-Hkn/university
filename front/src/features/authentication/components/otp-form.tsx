"use client";

import {useEffect, useId, useRef, useState} from "react";
import type { FormEvent } from "react";
import Link from "next/link";
import { Alert, Button, ConfigProvider, Input } from "antd";
import { HttpError } from "@/lib/http/http-error";
import {AUTHENTICATION_ROUTES} from "@/features/authentication/config/authentication-routes";
import {OTP_CODE_LENGTH} from "@/features/authentication/constants/authentication.constants";
import {requestOtp, verifyOtp} from "@/features/authentication/services/otp.service";
import type {OtpMode, OtpChallenge} from "@/features/authentication/types/otp.types";
import {normalizeMobileNumber, normalizeOtpCode, isValidOtpCode, getRemainingSeconds, formatCountdown} from "@/features/authentication/utils/otp.utils";
import {getOtpErrorMessage} from "@/features/authentication/utils/otp-error-message";
import {navigateAfterLogin} from "@/features/authentication/utils/authentication-navigation";

interface OtpFormProps {
    mode: OtpMode;
}

type ActiveChallenge = OtpChallenge & {
    mobile: string;
};

const OtpForm = ({ mode }: OtpFormProps) => {
    const mobileId = useId();
    const codeId = useId();

    const [mobile, setMobile] = useState("");
    const [code, setCode] = useState("");
    const [challenge, setChallenge] = useState<ActiveChallenge | null>(null);
    const [currentTime, setCurrentTime] = useState(0);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isCompleted, setIsCompleted] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    const submissionLock = useRef(false);

    useEffect(() => {
        if (!challenge || isCompleted) {
            return;
        }

        const timer = window.setInterval(() => {
            setCurrentTime(Date.now());
        }, 1000);

        return () => window.clearInterval(timer);
    }, [challenge, isCompleted]);

    const expirationSeconds = challenge
        ? getRemainingSeconds(
            challenge.expiresAt,
            currentTime,
        )
        : 0;

    const resendSeconds = challenge
        ? getRemainingSeconds(
            challenge.resendAvailableAt,
            currentTime,
        )
        : 0;

    async function issueOtp(destination: string): Promise<void> {
        if (submissionLock.current) {
            return;
        }

        submissionLock.current = true;
        setIsSubmitting(true);
        setErrorMessage(null);

        try {
            const result = await requestOtp(mode, destination);

            setCurrentTime(Date.now());

            setChallenge({
                ...result,
                mobile: destination,
            });

            setMobile(destination);
            setCode("");
        } catch (error) {
            setErrorMessage(getOtpErrorMessage(error, "issue"));
        } finally {
            submissionLock.current = false;
            setIsSubmitting(false);
        }
    }

    function complete(): void {
        setIsCompleted(true);
        setChallenge(null);
        setCode("");

        if (mode === "login") {
            navigateAfterLogin();
        }
    }

    async function submitVerification(activeChallenge: ActiveChallenge): Promise<void> {
        if (submissionLock.current) {
            return;
        }

        if (Date.now() >= activeChallenge.expiresAt) {
            setCurrentTime(Date.now());
            setErrorMessage("اعتبار کد به پایان رسیده است.");
            return;
        }

        const normalizedCode = normalizeOtpCode(code);

        if (!isValidOtpCode(normalizedCode)) {
            setErrorMessage("کد تأیید شش‌رقمی را وارد کنید.");
            return;
        }

        submissionLock.current = true;
        setIsSubmitting(true);
        setErrorMessage(null);

        try {
            await verifyOtp(mode, {
                mobile: activeChallenge.mobile,
                context_id: activeChallenge.contextId,
                code: normalizedCode,
            });

            complete();
        } catch (error) {
            if (
                mode === "login"
                && error instanceof HttpError
                && error.status === 409
            ) {
                complete();
            } else {
                setCode("");
                setErrorMessage(getOtpErrorMessage(error, "verify"));
            }
        } finally {
            submissionLock.current = false;
            setIsSubmitting(false);
        }
    }

    async function handleSubmit(event: FormEvent<HTMLFormElement>): Promise<void> {
        event.preventDefault();

        if (submissionLock.current || isCompleted) {
            return;
        }

        if (challenge) {
            await submitVerification(challenge);
            return;
        }

        const destination = normalizeMobileNumber(mobile);

        if (!destination) {
            setErrorMessage("شماره موبایل معتبر وارد کنید.");
            return;
        }

        await issueOtp(destination);
    }

    async function resendOtp(): Promise<void> {
        if (!challenge || submissionLock.current || Date.now() < challenge.resendAvailableAt) {
            return;
        }

        setCode("");

        await issueOtp(challenge.mobile);
    }

    function changeMobile(): void {
        if (submissionLock.current) {
            return;
        }

        setChallenge(null);
        setCode("");
        setErrorMessage(null);
    }

    if (isCompleted) {
        return mode === "registration" ? (
            <section className="space-y-4">
                <Alert
                    type="success"
                    showIcon
                    title="ثبت‌نام با موفقیت انجام شد."
                    description="برای ورود به حساب، کد ورود جدید دریافت کنید. ممکن است لازم باشد تا پایان محدودیت ارسال مجدد صبر کنید."
                />

                <Link
                    href={AUTHENTICATION_ROUTES.OTP_LOGIN}
                    className="block text-center text-blue-600"
                >
                    ورود به حساب کاربری
                </Link>
            </section>
        ) : (
            <p role="status">در حال انتقال به پنل کاربری...</p>
        );
    }

    return (
        <ConfigProvider direction="rtl">
            <form
                aria-label="فرم کد یک‌بارمصرف"
                className="space-y-4"
                onSubmit={handleSubmit}
                noValidate
            >
                {errorMessage && (
                    <Alert
                        type="error"
                        title={errorMessage}
                        showIcon
                    />
                )}
                {!challenge ? (
                    <>
                        <label htmlFor={mobileId}>
                            شماره موبایل
                        </label>

                        <Input
                            id={mobileId}
                            size="large"
                            dir="ltr"
                            type="tel"
                            autoComplete="tel"
                            maxLength={32}
                            value={mobile}
                            disabled={isSubmitting}
                            placeholder="09121234567"
                            onChange={(event) =>
                                setMobile(event.target.value)
                            }
                        />
                        <div className={"mb-10"}></div>

                        <Button
                            type="primary"
                            htmlType="submit"
                            size="large"
                            block
                            loading={isSubmitting}
                            disabled={isSubmitting}
                        >
                            دریافت کد تأیید
                        </Button>
                    </>
                ) : (
                    <>
                        <Alert
                            type="info"
                            showIcon
                            title={
                                mode === "login"
                                    ? "اگر شماره متعلق به حساب واجد شرایط باشد، کد ورود ارسال می‌شود."
                                    : "کد تأیید ارسال‌شده را وارد کنید."
                            }
                        />

                        <p dir="ltr" className="text-center">
                            {challenge.mobile}
                        </p>

                        <label htmlFor={codeId}>
                            کد تأیید
                        </label>

                        <Input
                            id={codeId}
                            dir="ltr"
                            size="large"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={OTP_CODE_LENGTH}
                            value={code}
                            disabled={
                                isSubmitting
                                || expirationSeconds === 0
                            }
                            onChange={(event) =>
                                setCode(normalizeOtpCode(
                                    event.target.value,
                                ))
                            }
                        />

                        <p className="text-sm text-gray-500">
                            {expirationSeconds > 0
                                ? `اعتبار کد: ${formatCountdown(
                                    expirationSeconds,
                                )}`
                                : "اعتبار کد به پایان رسیده است."}
                        </p>

                        <Button
                            type="primary"
                            htmlType="submit"
                            size="large"
                            block
                            loading={isSubmitting}
                            disabled={
                                isSubmitting
                                || expirationSeconds === 0
                            }
                        >
                            {mode === "registration"
                                ? "تکمیل ثبت‌نام"
                                : "ورود به حساب کاربری"}
                        </Button>

                        <Button
                            htmlType="button"
                            block
                            disabled={
                                isSubmitting
                                || resendSeconds > 0
                            }
                            onClick={resendOtp}
                        >
                            {resendSeconds > 0
                                ? `ارسال مجدد تا ${formatCountdown(
                                    resendSeconds,
                                )}`
                                : "ارسال مجدد کد"}
                        </Button>

                        <Button
                            htmlType="button"
                            type="link"
                            block
                            disabled={isSubmitting}
                            onClick={changeMobile}
                        >
                            تغییر شماره موبایل
                        </Button>
                    </>
                )}
            </form>
        </ConfigProvider>
    );
};

export default OtpForm;