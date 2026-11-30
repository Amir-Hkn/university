export class HttpError extends Error {
    constructor(
        public readonly status: number,
        public readonly payload: unknown = null,
    ) {
        super(`HTTP request failed with status ${status}`);
        this.name = "HttpError";
    }
}
