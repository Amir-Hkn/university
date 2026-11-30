"use client";

import { useRef, useState } from "react";

import {
    Alert,
    Button,
    ConfigProvider,
    Form,
    Input,
} from "antd";

import { HttpError } from "@/lib/http/http-error";
import {login} from "@/features/authentication/services/authentication.service";
import type {LoginCredentials} from "@/features/authentication/types/authentication.types";
import {getAuthenticationErrorMessage} from "@/features/authentication/utils/authentication-error-message";
import {navigateAfterLogin} from "@/features/authentication/utils/authentication-navigation";

export default function LoginForm() {
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const submissionLock = useRef(false);

    async function handleSubmit(values: LoginCredentials): Promise<void> {
        if (submissionLock.current) {
            return;
        }

        submissionLock.current = true;
        setIsSubmitting(true);
        setErrorMessage(null);

        try {
            await login({
                identifier: values.identifier.trim(),
                password: values.password
            });
        } catch (error) {
            if (!(error instanceof HttpError && error.status === 409)) {
                setErrorMessage(
                    getAuthenticationErrorMessage(error, "login")
                );

                submissionLock.current = false;
                setIsSubmitting(false);
                return;
            }
        }
        navigateAfterLogin();
    }

    return (
        <ConfigProvider direction="rtl">
            <Form<LoginCredentials>
                name="login"
                aria-label="فرم ورود"
                layout="vertical"
                onFinish={handleSubmit}
                disabled={isSubmitting}
                requiredMark={false}
                autoComplete="on"
            >
                {errorMessage && (
                    <Alert
                        type="error"
                        title={errorMessage}
                        showIcon
                        className="mb-4"
                    />
                )}

                <Form.Item
                    name="identifier"
                    label="ایمیل یا شماره موبایل"
                    rules={[
                        {
                            required: true,
                            whitespace: true,
                            message: "نام کاربری را وارد کنید.",
                        },
                        {
                            max: 254,
                            message: "نام کاربری بیش از حد طولانی است.",
                        },
                    ]}
                >
                    <Input
                        size="large"
                        autoComplete="username"
                        placeholder="Email or mobile"
                        dir="ltr"
                    />
                </Form.Item>

                <Form.Item
                    name="password"
                    label="رمز عبور"
                    rules={[
                        {
                            required: true,
                            message: "رمز عبور را وارد کنید.",
                        },
                        {
                            max: 1024,
                            message: "رمز عبور بیش از حد طولانی است.",
                        },
                    ]}
                >
                    <Input.Password
                        size="large"
                        autoComplete="current-password"
                        placeholder="Password"
                        dir="ltr"
                    />
                </Form.Item>

                <Button
                    type="primary"
                    htmlType="submit"
                    size="large"
                    loading={isSubmitting}
                    disabled={isSubmitting}
                    block
                >
                    ورود به حساب کاربری
                </Button>
            </Form>
        </ConfigProvider>
    );
}
