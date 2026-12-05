import { useLocale, useTranslations } from "next-intl";
import { TfiWrite } from "react-icons/tfi";
import { Link } from "@/navigation";
import EmptyState from "@/shared/ui/EmptyState";
import { hasContent, toFaq, type StorePage, type StorePageKey } from "../domain/StorePage";
import PageText from "./PageText";

const formatDate = (iso: string, locale: string) =>
  new Intl.DateTimeFormat(locale === "ar" ? "ar-EG" : "en-GB", { dateStyle: "long", timeZone: "Africa/Cairo" }).format(new Date(iso));

/**
 * A store page edited in WordPress (About us, legal and trust pages). FAQ
 * questions open one by one. Until the owner publishes the page, a short note
 * points to the contact page.
 */
const StorePageView = ({ pageKey, page }: { pageKey: StorePageKey; page: StorePage | null }) => {
  const t = useTranslations("storePages");
  const locale = useLocale();

  if (!hasContent(page))
    return (
      <EmptyState
        role="status"
        icon={<TfiWrite aria-hidden="true" />}
        title={t("comingTitle")}
        text={t("comingText")}
        action={
          <Link href="/contact" className="inline-flex items-center min-h-[44px] px-6 rounded-full bg-garden text-white hover:bg-garden/90">
            {t("contact")}
          </Link>
        }
      />
    );

  const faq = pageKey === "faq" ? toFaq(page.blocks) : null;
  return (
    <article className="bg-white rounded-3xl px-5 py-8 md:px-10 md:py-10 max-w-3xl mx-auto">
      {faq ? (
        <>
          <PageText blocks={faq.intro} />
          <div className="flex flex-col divide-y divide-line">
            {faq.entries.map((entry, i) => (
              <details key={i} className="group py-2">
                <summary className="flex items-center justify-between gap-4 min-h-[44px] cursor-pointer font-display text-lg list-none [&::-webkit-details-marker]:hidden">
                  <h2>{entry.question}</h2>
                  <span aria-hidden="true" className="text-2xl leading-none transition-transform group-open:rotate-45">
                    +
                  </span>
                </summary>
                <div className="pt-2">
                  <PageText blocks={entry.answer} />
                </div>
              </details>
            ))}
          </div>
        </>
      ) : (
        <PageText blocks={page.blocks} />
      )}
      {page.updatedAt && <p className="mt-8 text-sm text-garden-muted">{t("updated", { date: formatDate(page.updatedAt, locale) })}</p>}
    </article>
  );
};

export default StorePageView;
