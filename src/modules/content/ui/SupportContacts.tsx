"use client";
import { useTranslations } from "next-intl";
import { FaWhatsapp } from "react-icons/fa";
import { TfiEmail, TfiHeadphone } from "react-icons/tfi";
import { useContactDetails } from "../application/useContactDetails";
import { telHref, whatsappHref } from "../domain/ContactDetails";

const row = "flex items-center gap-3 min-h-[44px] hover:text-saffron-ink";

/** Footer: the support phone, WhatsApp and email set in WordPress (Contact details); nothing when empty. */
export default function SupportContacts() {
  const t = useTranslations("contactDetails");
  const { phone, whatsapp, email } = useContactDetails();
  if (!phone && !whatsapp && !email) return null;
  return (
    <>
      {phone && (
        <a href={telHref(phone)} className={row}>
          <TfiHeadphone aria-hidden="true" />
          <span>
            <span className="block text-sm text-garden-muted">{t("phone")}</span>
            <span dir="ltr">{phone}</span>
          </span>
        </a>
      )}
      {whatsapp && (
        <a href={whatsappHref(whatsapp)} target="_blank" rel="noopener noreferrer" className={row}>
          <FaWhatsapp aria-hidden="true" />
          <span>
            <span className="block text-sm text-garden-muted">{t("whatsapp")}</span>
            <span dir="ltr">{whatsapp}</span>
          </span>
        </a>
      )}
      {email && (
        <a href={`mailto:${email}`} className={row}>
          <TfiEmail aria-hidden="true" />
          <span>
            <span className="block text-sm text-garden-muted">{t("email")}</span>
            <span dir="ltr">{email}</span>
          </span>
        </a>
      )}
    </>
  );
}
