import { wooFetch } from "@/shared/infrastructure/wooClient.server";
import type { Locale } from "@/shared/kernel/Locale";
import type { StorePage, StorePageKey } from "../domain/StorePage";
import { CONTENT_CACHE_TAG } from "./contentClient.server";
import { toStorePages } from "./pageMapper";

/** The published store pages in one language (public; cached for a minute). */
export async function listStorePages(locale: Locale): Promise<StorePage[]> {
  const { data } = await wooFetch<unknown>({
    path: "/farida/v1/pages",
    query: { lang: locale },
    next: { revalidate: 60, tags: [CONTENT_CACHE_TAG] },
  });
  return toStorePages(data);
}

/** One store page, or null while the owner has not published it. */
export async function getStorePage(locale: Locale, key: StorePageKey): Promise<StorePage | null> {
  return (await listStorePages(locale)).find((p) => p.key === key) ?? null;
}
