// The shop's contact details, edited in WordPress (Contact details screen): support phone, WhatsApp, email,
// store address and hours, map location, social links. Pure domain: no React, Redux, Next or WordPress.
import type { Locale } from "@/shared/kernel/Locale";

export type SocialNetwork = "facebook" | "instagram" | "tiktok";
export const SOCIAL_NETWORKS: readonly SocialNetwork[] = ["facebook", "instagram", "tiktok"];

export interface Localized {
  en: string;
  ar: string;
}

export interface MapLocation {
  lat: number;
  lng: number;
}

export interface ContactDetails {
  phone: string | null;
  whatsapp: string | null;
  email: string | null;
  address: Localized;
  /** One period per line. */
  hours: Localized;
  map: MapLocation | null;
  social: { network: SocialNetwork; url: string }[];
}

export const emptyContactDetails = (): ContactDetails => ({
  phone: null,
  whatsapp: null,
  email: null,
  address: { en: "", ar: "" },
  hours: { en: "", ar: "" },
  map: null,
  social: [],
});

const SOCIAL_HOSTS: Record<SocialNetwork, string[]> = {
  facebook: ["facebook.com", "fb.com"],
  instagram: ["instagram.com"],
  tiktok: ["tiktok.com"],
};

/** 6–15 digits, spaces allowed, an optional leading +; null for anything else. */
export function toPhone(value: unknown): string | null {
  if (typeof value !== "string") return null;
  const v = value.trim().replace(/[\s\-.]+/g, " ");
  const digits = v.replace(/\D/g, "");
  return /^\+?\d[\d ]*\d$/.test(v) && digits.length >= 6 && digits.length <= 15 ? v : null;
}

export function toEmail(value: unknown): string | null {
  return typeof value === "string" && /^[^\s@<>"]+@[^\s@<>"]+\.[^\s@<>"]+$/.test(value.trim()) ? value.trim() : null;
}

/** An https link on the network's own site, or null. */
export function toSocialUrl(network: SocialNetwork, value: unknown): string | null {
  if (typeof value !== "string" || !value) return null;
  try {
    const u = new URL(value);
    const host = u.hostname.toLowerCase();
    const ok = u.protocol === "https:" && SOCIAL_HOSTS[network].some((h) => host === h || host.endsWith(`.${h}`));
    return ok ? u.toString() : null;
  } catch {
    return null;
  }
}

export function toMapLocation(value: unknown): MapLocation | null {
  const v = value as { lat?: unknown; lng?: unknown } | null;
  const lat = typeof v?.lat === "number" ? v.lat : NaN;
  const lng = typeof v?.lng === "number" ? v.lng : NaN;
  return Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180 ? { lat, lng } : null;
}

/** tel: link: digits and a leading +. */
export const telHref = (phone: string) => `tel:${phone.replace(/(?!^\+)[^\d]/g, "")}`;

/** WhatsApp link (international number without +): an Egyptian 01… number becomes 201…. */
export function whatsappHref(number: string): string {
  const digits = number.replace(/\D/g, "");
  const international = number.trim().startsWith("+") ? digits : /^01\d{9}$/.test(digits) ? `2${digits}` : digits;
  return `https://wa.me/${international}`;
}

/** Google Maps: an embeddable map and a link that opens the place. */
export const mapEmbedSrc = ({ lat, lng }: MapLocation, locale: Locale) =>
  `https://maps.google.com/maps?q=${lat},${lng}&z=16&hl=${locale}&output=embed`;
export const mapLinkHref = ({ lat, lng }: MapLocation) => `https://www.google.com/maps/search/?api=1&query=${lat},${lng}`;

/** The details in one language: address and hours lines, and whether there is anything to show. */
export function inLanguage(details: ContactDetails, locale: Locale) {
  const lines = (s: string) => s.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
  const address = details.address[locale].trim();
  const hours = lines(details.hours[locale]);
  return {
    ...details,
    address,
    hours,
    hasStore: Boolean(address || hours.length || details.map),
    hasAny: Boolean(details.phone || details.whatsapp || details.email || address || hours.length || details.map),
  };
}
