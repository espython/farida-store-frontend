"use client";
import { useTranslations } from "next-intl";
import { FaWhatsapp } from "react-icons/fa";
import { LuClock, LuMail, LuMapPin, LuPhone } from "react-icons/lu";
import { useContactDetails } from "../application/useContactDetails";
import { mapEmbedSrc, mapLinkHref, telHref, whatsappHref } from "../domain/ContactDetails";

/** Contact page: how to reach the shop and where it is, as set in WordPress (Contact details). */
export default function StoreVisit() {
  const t = useTranslations("contactDetails");
  const { phone, whatsapp, email, address, hours, map, hasStore, hasAny, locale } = useContactDetails();
  if (!hasAny) return null;
  const icon = "mt-1 shrink-0 text-garden";
  return (
    <section aria-labelledby="contact-visit" className="bg-white rounded-3xl p-5 md:p-6 flex flex-col gap-4">
      <h2 id="contact-visit" className="font-display text-xl md:text-2xl">
        {hasStore ? t("visitTitle") : t("reachTitle")}
      </h2>
      <ul className="flex flex-col gap-4">
        {address && (
          <li className="flex items-start gap-3">
            <LuMapPin aria-hidden="true" className={icon} />
            <span className="whitespace-pre-line">
              <span className="sr-only">{t("address")}: </span>
              {address}
            </span>
          </li>
        )}
        {phone && (
          <li className="flex items-start gap-3">
            <LuPhone aria-hidden="true" className={icon} />
            <a href={telHref(phone)} className="font-semibold underline underline-offset-4" aria-label={`${t("call")} ${phone}`}>
              <bdi>{phone}</bdi>
            </a>
          </li>
        )}
        {whatsapp && (
          <li className="flex items-start gap-3">
            <FaWhatsapp aria-hidden="true" className={icon} />
            <a href={whatsappHref(whatsapp)} target="_blank" rel="noopener noreferrer" className="font-semibold underline underline-offset-4">
              {t("chat")} <bdi>{whatsapp}</bdi>
            </a>
          </li>
        )}
        {email && (
          <li className="flex items-start gap-3">
            <LuMail aria-hidden="true" className={icon} />
            <a href={`mailto:${email}`} className="underline underline-offset-4">
              <bdi>{email}</bdi>
            </a>
          </li>
        )}
        {hours.length > 0 && (
          <li className="flex items-start gap-3">
            <LuClock aria-hidden="true" className={icon} />
            <span className="flex flex-col text-garden-muted">
              <span className="sr-only">{t("hours")}:</span>
              {hours.map((line) => (
                <span key={line}>{line}</span>
              ))}
            </span>
          </li>
        )}
      </ul>
      {map && (
        <div className="flex flex-col gap-2">
          <div className="rounded-2xl overflow-hidden bg-sand aspect-[4/3]">
            <iframe title={t("map")} src={mapEmbedSrc(map, locale)} className="w-full h-full border-0" loading="lazy" referrerPolicy="no-referrer-when-downgrade" />
          </div>
          <a href={mapLinkHref(map)} target="_blank" rel="noopener noreferrer" className="text-sm underline underline-offset-4 self-start">
            {t("openMap")}
          </a>
        </div>
      )}
    </section>
  );
}
