import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";

import Header from "@/components/public/header";

vi.mock("next/image", () => ({
    default: () => null,
}));

vi.mock(
    "@/components/public/header/Navigation",
    () => ({
        default: () => null,
    }),
);

describe("Header account navigation", () => {
    it("links users to the centralized dashboard entry", () => {
        render(<Header />);

        const accountLink = screen.getByRole("link", {
            name: "حساب کاربری",
        });

        expect(accountLink).toHaveAttribute(
            "href",
            "/dashboard",
        );
    });
});
