import { describe, expect, it } from "vitest";
import { toContactDetails } from "./contactDetailsMapper";

describe("contact details mapper", () => {
  it("maps WordPress contact info and drops anything malformed", () => {
    const d = toContactDetails({
      phone: "01095670936",
      whatsapp: "not a number",
      email: "help@shop.eg",
      address: { en: " 5 Tahrir St, Cairo ", ar: "5 شارع التحرير، القاهرة" },
      hours: { en: "Sun–Thu: 10–22", ar: 7 },
      map: { lat: 30.0444, lng: 31.2357 },
      social: { facebook: "https://www.facebook.com/farida", instagram: "javascript:alert(1)", tiktok: "", twitter: "https://x.com/farida" },
    });
    expect(d).toEqual({
      phone: "01095670936",
      whatsapp: null,
      email: "help@shop.eg",
      address: { en: "5 Tahrir St, Cairo", ar: "5 شارع التحرير، القاهرة" },
      hours: { en: "Sun–Thu: 10–22", ar: "" },
      map: { lat: 30.0444, lng: 31.2357 },
      social: [{ network: "facebook", url: "https://www.facebook.com/farida" }],
    });
  });

  it("treats a missing or broken answer as empty", () => {
    for (const dto of [null, "oops", {}]) {
      expect(toContactDetails(dto)).toMatchObject({ phone: null, whatsapp: null, email: null, map: null, social: [] });
    }
  });
});
