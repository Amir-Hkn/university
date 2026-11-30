export class InvalidSessionResponseError extends Error {
    constructor() {
        super("The authentication session response is invalid.");
        this.name = "InvalidSessionResponseError";
    }
}