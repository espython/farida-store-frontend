import type { MetadataRoute } from "next";
import { absoluteUrl } from "@/shared/lib/siteUrl";

// Read per request: SITE_NOINDEX is a runtime setting of the deployment (staging), not of the build.
export const dynamic = "force-dynamic";

/** Private and per-shopper pages; the catalog stays crawlable. */
const PRIVATE_PATHS = [
  "/api/",
  "/*/cart",
  "/*/order",
  "/*/payment-callback",
  "/*/trackorder",
  "/*/user",
  "/*/wishlist",
  "/*/login",
  "/*/register",
  "/*/search",
];

/** Staging and other non-public copies set SITE_NOINDEX=1: no crawler may index any page. */
export const isNoIndexSite = (value = process.env.SITE_NOINDEX) => value === "1" || value === "true";

export default function robots(): MetadataRoute.Robots {
  if (isNoIndexSite()) return { rules: { userAgent: "*", disallow: "/" } };
  return {
    rules: { userAgent: "*", allow: "/", disallow: PRIVATE_PATHS },
    sitemap: absoluteUrl("/sitemap.xml"),
  };
}
