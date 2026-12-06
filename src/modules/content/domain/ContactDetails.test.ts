import { describe, expect, it } from "vitest";
import { emptyContactDetails, inLanguage, mapEmbedSrc, mapLinkHref, telHref, toEmail, toMapLocation, toPhone, toSocialUrl, whatsappHref } from "./ContactDetails";

describe("contact details rules", () => {
  it("accepts phone numbers, rejects the rest", () => {
    expect([toPhone("01095670936"), toPhone(" 010 9567-0936 "), toPhone("+20 10 9567 0936")]).toEqual(["01095670936", "010 9567 0936", "+20 10 9567 0936"]);
    expect([toPhone("call us"), toPhone("12345"), toPhone("0109567093612345678"), toPhone(""), toPhone(42)]).toEqual([null, null, null, null, null]);
  });

  it("builds tel: and WhatsApp links; an Egyptian 01… number becomes international", () => {
    expect(telHref("010 9567 0936")).toBe("tel:01095670936");
    expect(telHref("+20 10 9567 0936")).toBe("tel:+201095670936");
    expect(whatsappHref("01095670936")).toBe("https://wa.me/201095670936");
    expect(whatsappHref("+20 10 9567 0936")).toBe("https://wa.me/201095670936");
  });

  it("checks emails and social links (https, on the network's own site)", () => {
    expect([toEmail("help@shop.eg"), toEmail("not an email"), toEmail("a@b")]).toEqual(["help@shop.eg", null, null]);
    expect(toSocialUrl("facebook", "https://www.facebook.com/farida")).toBe("https://www.facebook.com/farida");
    expect(toSocialUrl("instagram", "https://instagram.com/farida")).toBe("https://instagram.com/farida");
    expect([toSocialUrl("facebook", "http://facebook.com/x"), toSocialUrl("facebook", "https://evil.com/facebook.com"), toSocialUrl("tiktok", "javascript:alert(1)"), toSocialUrl("facebook", "https://notfacebook.com")]).toEqual([null, null, null, null]);
  });

  it("keeps map locations in range and builds Google Maps links", () => {
    expect(toMapLocation({ lat: 30.0444, lng: 31.2357 })).toEqual({ lat: 30.0444, lng: 31.2357 });
    expect([toMapLocation({ lat: 95, lng: 0 }), toMapLocation({ lat: "30", lng: 31 }), toMapLocation(null)]).toEqual([null, null, null]);
    expect(mapEmbedSrc({ lat: 30.0444, lng: 31.2357 }, "ar")).toBe("https://maps.google.com/maps?q=30.0444,31.2357&z=16&hl=ar&output=embed");
    expect(mapLinkHref({ lat: 30.0444, lng: 31.2357 })).toBe("https://www.google.com/maps/search/?api=1&query=30.0444,31.2357");
  });

  it("picks one language: address, hours lines, and what there is to show", () => {
    const d = { ...emptyContactDetails(), address: { en: "Cairo", ar: "القاهرة" }, hours: { en: "Sun–Thu: 10–22\n\nFri: 14–22 ", ar: "" } };
    expect(inLanguage(d, "en")).toMatchObject({ address: "Cairo", hours: ["Sun–Thu: 10–22", "Fri: 14–22"], hasStore: true, hasAny: true });
    expect(inLanguage(d, "ar")).toMatchObject({ address: "القاهرة", hours: [] });
    expect(inLanguage(emptyContactDetails(), "en")).toMatchObject({ hasStore: false, hasAny: false });
    expect(inLanguage({ ...emptyContactDetails(), phone: "01095670936" }, "en")).toMatchObject({ hasStore: false, hasAny: true });
  });
});
