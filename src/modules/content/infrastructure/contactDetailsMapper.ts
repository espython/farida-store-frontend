import { SOCIAL_NETWORKS, toEmail, toMapLocation, toPhone, toSocialUrl, type ContactDetails, type Localized } from "../domain/ContactDetails";
import type { WpContactInfoDto } from "./wpContactDto";

const text = (v: unknown) => (typeof v === "string" ? v.trim() : "");
const localized = (v: { en?: unknown; ar?: unknown } | null | undefined): Localized => ({ en: text(v?.en), ar: text(v?.ar) });

/** WordPress contact info → ContactDetails; anything malformed is left out, never shown. */
export function toContactDetails(dto: unknown): ContactDetails {
  const d = (dto && typeof dto === "object" ? dto : {}) as WpContactInfoDto;
  return {
    phone: toPhone(d.phone),
    whatsapp: toPhone(d.whatsapp),
    email: toEmail(d.email),
    address: localized(d.address),
    hours: localized(d.hours),
    map: toMapLocation(d.map),
    social: SOCIAL_NETWORKS.flatMap((network) => {
      const url = toSocialUrl(network, d.social?.[network]);
      return url ? [{ network, url }] : [];
    }),
  };
}
