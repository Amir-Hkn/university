import { HttpError } from "@/lib/http/http-error";

type AuthenticationOperation = "login" | "logout";

export function getAuthenticationErrorMessage(
    error: unknown,
    operation: AuthenticationOperation,
): string {
    if (error instanceof HttpError) {
        switch (error.status) {
            case 401:
                return operation === "login"
                    ? "نام کاربری یا رمز عبور صحیح نیست."
                    : "نشست کاربری شما منقضی شده است.";

            case 403:
                return "دسترسی شما به این عملیات مجاز نیست.";

            case 409:
                return "شما قبلاً وارد حساب کاربری شده‌اید.";

            case 419:
                return "اعتبار درخواست منقضی شده است. دوباره تلاش کنید.";

            case 422:
                return "اطلاعات واردشده معتبر نیست.";

            case 429:
                return "تعداد درخواست‌ها بیش از حد مجاز است. کمی بعد تلاش کنید.";

            case 500:
            case 502:
            case 503:
            case 504:
                return "سرویس موقتاً در دسترس نیست.";
        }
    }

    if (error instanceof TypeError) {
        return "ارتباط با سرور برقرار نشد.";
    }

    return "خطایی رخ داده است. دوباره تلاش کنید.";
}
