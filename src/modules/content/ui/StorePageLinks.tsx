import { useTranslations } from "next-intl";
import { Link } from "@/navigation";
import { STORE_PAGE_KEYS } from "../domain/StorePage";

/** Footer links to About us and the legal and trust pages. */
const StorePageLinks = () => {
  const t = useTranslations("storePages");
  return (
    <nav aria-labelledby="store-pages-heading" className="flex flex-col gap-3">
      <h2 id="store-pages-heading" className="font-display text-xl">
        {t("linksLabel")}
      </h2>
      <ul className="flex flex-col">
        {STORE_PAGE_KEYS.map((key) => (
          <li key={key}>
            <Link href={`/${key}`} className="inline-flex items-center min-h-[44px] hover:text-saffron-ink">
              {t(key)}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
};

export default StorePageLinks;
