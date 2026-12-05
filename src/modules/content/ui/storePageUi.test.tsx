import { describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import { NextIntlClientProvider } from "next-intl";
import type { ReactNode } from "react";
import en from "../../../../messages/en.json";
import ar from "../../../../messages/ar.json";
import { axeViolations } from "@/test/axe";
import type { StorePage } from "../domain/StorePage";

vi.mock("@/navigation", () => ({
  Link: ({ href, children, ...rest }: { href: string; children: ReactNode }) => (
    <a href={href} data-localized="true" {...rest}>
      {children}
    </a>
  ),
}));

import StorePageView from "./StorePageView";
import StorePageLinks from "./StorePageLinks";

const wrap = (ui: ReactNode, locale: "en" | "ar" = "en") =>
  render(
    <NextIntlClientProvider locale={locale} messages={locale === "en" ? en : ar} timeZone="Africa/Cairo">
      {ui}
    </NextIntlClientProvider>
  );

const shipping: StorePage = {
  key: "shipping",
  title: "Shipping",
  updatedAt: "2026-11-10T09:00:00.000Z",
  blocks: [
    { kind: "heading", level: 2, text: "Delivery times" },
    { kind: "paragraph", runs: [{ text: "Ask " }, { text: "us", href: "/contact" }, { text: " or " }, { text: "the map", href: "https://maps.example" }, { text: "." }] },
    { kind: "list", ordered: true, items: [[{ text: "Cairo", bold: true }], [{ text: "Giza" }]] },
  ],
};

describe("store pages UI", () => {
  it("shows the page text with safe links and the last change", async () => {
    const { container } = wrap(<StorePageView pageKey="shipping" page={shipping} />);
    expect(screen.getByRole("heading", { level: 2, name: "Delivery times" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "us" })).toHaveAttribute("data-localized", "true");
    expect(screen.getByRole("link", { name: "the map" })).toHaveAttribute("rel", "noopener noreferrer");
    expect(screen.getAllByRole("listitem")).toHaveLength(2);
    expect(screen.getByText("Cairo").tagName).toBe("STRONG");
    expect(screen.getByText("Last updated 10 November 2026")).toBeInTheDocument();
    expect(await axeViolations(container)).toEqual([]);
  });

  it("opens FAQ answers one question at a time", async () => {
    const faq: StorePage = {
      key: "faq",
      title: "FAQ",
      updatedAt: null,
      blocks: [
        { kind: "heading", level: 2, text: "Do you deliver?" },
        { kind: "paragraph", runs: [{ text: "Yes, everywhere." }] },
        { kind: "heading", level: 2, text: "Can I pay cash?" },
        { kind: "paragraph", runs: [{ text: "On delivery." }] },
      ],
    };
    const { container } = wrap(<StorePageView pageKey="faq" page={faq} />);
    const question = screen.getByText("Do you deliver?");
    const details = question.closest("details") as HTMLDetailsElement;
    expect(details.open).toBe(false);
    fireEvent.click(question.closest("summary") as HTMLElement);
    expect(details.open).toBe(true);
    expect(container.querySelectorAll("details")).toHaveLength(2);
    expect(await axeViolations(container)).toEqual([]);
  });

  it("shows a note with a contact link until the page is written", async () => {
    const { container } = wrap(<StorePageView pageKey="terms" page={null} />, "ar");
    expect(screen.getByRole("status")).toHaveTextContent("نجهّز هذه الصفحة الآن");
    expect(screen.getByRole("link", { name: "تواصل معنا" })).toHaveAttribute("href", "/contact");
    expect(await axeViolations(container)).toEqual([]);
  });

  it("links every store page from the footer", async () => {
    const { container } = wrap(<StorePageLinks />);
    const nav = screen.getByRole("navigation", { name: "Shop information" });
    expect(nav.querySelectorAll("a")).toHaveLength(6);
    expect(screen.getByRole("link", { name: "Returns and refunds" })).toHaveAttribute("href", "/returns");
    expect(await axeViolations(container)).toEqual([]);
  });
});
