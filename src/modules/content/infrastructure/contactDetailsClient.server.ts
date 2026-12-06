import { wooFetch } from "@/shared/infrastructure/wooClient.server";
import type { ContactDetails } from "../domain/ContactDetails";
import { CONTENT_CACHE_TAG } from "./contentClient.server";
import { toContactDetails } from "./contactDetailsMapper";

/** The shop's contact details (public; cached for a minute). */
export async function getContactDetails(): Promise<ContactDetails> {
  const { data } = await wooFetch<unknown>({
    path: "/farida/v1/contact-info",
    next: { revalidate: 60, tags: [CONTENT_CACHE_TAG] },
  });
  return toContactDetails(data);
}
