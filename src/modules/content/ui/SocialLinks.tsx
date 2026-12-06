"use client";
import { useTranslations } from "next-intl";
import type { ReactNode } from "react";
import { FaFacebookF, FaInstagram, FaTiktok } from "react-icons/fa";
import { useContactDetails } from "../application/useContactDetails";
import type { SocialNetwork } from "../domain/ContactDetails";

const ICONS: Record<SocialNetwork, ReactNode> = {
  facebook: <FaFacebookF aria-hidden="true" />,
  instagram: <FaInstagram aria-hidden="true" />,
  tiktok: <FaTiktok aria-hidden="true" />,
};
const NAMES: Record<SocialNetwork, string> = { facebook: "Facebook", instagram: "Instagram", tiktok: "TikTok" };

/** Footer: the social profiles set in WordPress (Contact details); nothing when none is set. */
export default function SocialLinks() {
  const t = useTranslations("contactDetails");
  const { social } = useContactDetails();
  if (social.length === 0) return null;
  return (
    <ul className="flex gap-2" aria-label={t("social")}>
      {social.map((s) => (
        <li key={s.network}>
          <a
            href={s.url}
            target="_blank"
            rel="noopener noreferrer"
            aria-label={NAMES[s.network]}
            className="w-11 h-11 grid place-items-center rounded-full bg-white text-garden hover:bg-sand transition-colors"
          >
            {ICONS[s.network]}
          </a>
        </li>
      ))}
    </ul>
  );
}
