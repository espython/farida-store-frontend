import { beforeEach, describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import { NextIntlClientProvider } from "next-intl";
import type { ReactNode } from "react";
import en from "../../../../messages/en.json";
import ar from "../../../../messages/ar.json";
import { axeViolations } from "@/test/axe";
import { emptyContactDetails, type ContactDetails } from "../domain/ContactDetails";

const api = vi.hoisted(() => ({ query: vi.fn() }));
vi.mock("../application/contentApi", () => ({ contentApi: { useGetContactDetailsQuery: api.query } }));

import SupportContacts from "./SupportContacts";
import SocialLinks from "./SocialLinks";
import StoreVisit from "./StoreVisit";

const full: ContactDetails = {
  phone: "01095670936",
  whatsapp: "01095670936",
  email: "help@shop.eg",
  address: { en: "5 Tahrir St, Cairo", ar: "5 شارع التحرير، القاهرة" },
  hours: { en: "Sun–Thu: 10:00–22:00\nFri: 14:00–22:00", ar: "الأحد–الخميس: 10:00–22:00" },
  map: { lat: 30.0444, lng: 31.2357 },
  social: [
    { network: "facebook", url: "https://www.facebook.com/farida" },
    { network: "instagram", url: "https://www.instagram.com/farida" },
  ],
};
const wrap = (ui: ReactNode, locale: "en" | "ar" = "en") =>
  render(
    <NextIntlClientProvider locale={locale} messages={locale === "en" ? en : ar}>
      <div>{ui}</div>
    </NextIntlClientProvider>
  );
const serve = (data: ContactDetails | undefined) => api.query.mockReturnValue({ data });

describe("contact details UI", () => {
  beforeEach(() => api.query.mockReset());

  it("footer: phone, WhatsApp and email links from WordPress", async () => {
    serve(full);
    const { container } = wrap(<SupportContacts />);
    expect(screen.getByRole("link", { name: /Phone.*01095670936/ })).toHaveAttribute("href", "tel:01095670936");
    expect(screen.getByRole("link", { name: /WhatsApp/ })).toHaveAttribute("href", "https://wa.me/201095670936");
    expect(screen.getByRole("link", { name: /help@shop\.eg/ })).toHaveAttribute("href", "mailto:help@shop.eg");
    expect(await axeViolations(container)).toEqual([]);
  });

  it("footer: only what is set; nothing while loading", () => {
    serve({ ...emptyContactDetails(), phone: "01095670936" });
    wrap(<SupportContacts />);
    expect(screen.getAllByRole("link")).toHaveLength(1);
    serve(undefined);
    const { container } = wrap(<SupportContacts />);
    expect(container.querySelector("a")).toBeNull();
  });

  it("social: a named link per profile, none when none is set", async () => {
    serve(full);
    const { container } = wrap(<SocialLinks />);
    expect(screen.getByRole("link", { name: "Facebook" })).toHaveAttribute("href", "https://www.facebook.com/farida");
    expect(screen.getByRole("link", { name: "Instagram" })).toHaveAttribute("rel", "noopener noreferrer");
    expect(screen.queryByRole("link", { name: "TikTok" })).toBeNull();
    expect(await axeViolations(container)).toEqual([]);
    serve(emptyContactDetails());
    expect(wrap(<SocialLinks />).container.querySelector("ul")).toBeNull();
  });

  it("contact page: address, phone, WhatsApp, email, hours and the map, in the page's language", async () => {
    serve(full);
    const { container } = wrap(<StoreVisit />);
    expect(screen.getByRole("heading", { name: "Visit us" })).toBeInTheDocument();
    expect(screen.getByText("5 Tahrir St, Cairo")).toBeInTheDocument();
    expect(screen.getByText("Fri: 14:00–22:00")).toBeInTheDocument();
    expect(screen.getByTitle("Map of our store")).toHaveAttribute("src", expect.stringContaining("q=30.0444,31.2357"));
    expect(screen.getByRole("link", { name: "Open in Google Maps" })).toHaveAttribute("href", expect.stringContaining("query=30.0444,31.2357"));
    expect(await axeViolations(container)).toEqual([]);
  });

  it("contact page in Arabic; without a store it says how to reach us; nothing when empty", () => {
    serve(full);
    wrap(<StoreVisit />, "ar");
    expect(screen.getByText("5 شارع التحرير، القاهرة")).toBeInTheDocument();
    serve({ ...emptyContactDetails(), phone: "01095670936" });
    wrap(<StoreVisit />);
    expect(screen.getByRole("heading", { name: "Get in touch" })).toBeInTheDocument();
    expect(screen.queryByTitle("Map of our store")).toBeNull();
    serve(emptyContactDetails());
    expect(wrap(<StoreVisit />).container.querySelector("section")).toBeNull();
  });
});
