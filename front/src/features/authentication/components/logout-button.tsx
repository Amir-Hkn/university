"use client";
import { useRef, useState } from "react";
import { Alert, Button } from "antd";
import { HttpError } from "@/lib/http/http-error";
import {logout} from "@/features/authentication/services/authentication.service";
import {getAuthenticationErrorMessage} from "@/features/authentication/utils/authentication-error-message";
import {navigateAfterLogout} from "@/features/authentication/utils/authentication-navigation";

export default function LogoutButton() {
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const submissionLock = useRef(false);

    async function handleLogout(): Promise<void> {
        if (submissionLock.current) {
            return;
        }

        submissionLock.current = true;
        setIsSubmitting(true);
        setErrorMessage(null);

        try {
            await logout();
        } catch (error) {
            if (!(error instanceof HttpError && error.status === 401)) {
                setErrorMessage(
                    getAuthenticationErrorMessage(
                        error,
                        "logout",
                    ),
                );

                submissionLock.current = false;
                setIsSubmitting(false);
                return;
            }
        }
        navigateAfterLogout();
    }

    return (
        <div className="flex flex-col gap-3">
            {errorMessage && (
                <Alert
                    type="error"
                    title={errorMessage}
                    showIcon
                />
            )}

            <Button
                danger
                htmlType="button"
                loading={isSubmitting}
                disabled={isSubmitting}
                onClick={handleLogout}
            >
                خروج از حساب کاربری
            </Button>
        </div>
    );
}
