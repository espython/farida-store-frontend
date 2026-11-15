import type { Metadata } from "next";
import { getTranslations, unstable_setRequestLocale } from "next-intl/server";
import PageTitle from "@/components/PageTitle";
import { hasContent, pageSummary, StorePageView } from "@/modules/content";
import type { StorePage, StorePageKey } from "@/modules/content";
import { getStorePage } from "@/modules/content/index.server";
import { isLocale, LOCALES } from "@/shared/kernel/Locale";
import { ogLocale, SITE_URL } from "@/shared/lib/siteUrl";
import PageContainer from "@/shared/ui/PageContainer";

interface StorePageProps {
  params: { locale: string };
}

/** Undefined when the shop is unreachable (metadata then stays generic); null when not published yet. */
async function load(locale: string, key: StorePageKey): Promise<StorePage | null | undefined> {
  if (!isLocale(locale)) return undefined;
  try {
    return await getStorePage(locale, key);
  } catch {
    return undefined;
  }
}

/**
 * The route files of About us and the legal and trust pages (F5 #224, #198):
 * the text comes from WordPress (Store pages), cached for a minute.
 */
export function storePageRoute(key: StorePageKey) {
  const path = (locale: string) => `/${locale}/${key}`;

  async function generateMetadata({ params: { locale } }: StorePageProps): Promise<Metadata> {
    const page = await load(locale, key);
    const t = await getTranslations({ locale, namespace: "storePages" });
    const title = page?.title || t(key);
    const description = page ? pageSummary(page) || undefined : undefined;
    return {
      metadataBase: new URL(SITE_URL),
      title,
      description,
      // Not written yet: keep the placeholder out of search results.
      robots: hasContent(page) ? undefined : { index: false, follow: true },
      alternates: {
        canonical: path(locale),
        languages: Object.fromEntries(LOCALES.map((l) => [l, path(l)])),
      },
      openGraph: isLocale(locale)
        ? { type: "website", url: path(locale), title, description, locale: ogLocale(locale) }
        : undefined,
    };
  }

  async function Page({ params: { locale } }: StorePageProps) {
    unstable_setRequestLocale(locale);
    // Unlike the metadata, the page shows the shop being unreachable (error page with retry).
    const page = isLocale(locale) ? await getStorePage(locale, key) : null;
    const t = await getTranslations({ locale, namespace: "storePages" });
    return (
      <>
        <PageTitle title={page?.title || t(key)} />
        <PageContainer className="pt-6 pb-8">
          <StorePageView pageKey={key} page={page} />
        </PageContainer>
      </>
    );
  }

  return { generateMetadata, Page };
}
