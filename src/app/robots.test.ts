import { afterEach, describe, expect, it } from "vitest";
import robots, { isNoIndexSite } from "./robots";

describe("robots.txt", () => {
  afterEach(() => {
    delete process.env.SITE_NOINDEX;
  });

  it("lets crawlers in, except private pages, and names the sitemap", () => {
    const r = robots();
    expect(r.rules).toMatchObject({ userAgent: "*", allow: "/" });
    expect((r.rules as { disallow: string[] }).disallow).toContain("/api/");
    expect(r.sitemap).toMatch(/\/sitemap\.xml$/);
  });

  it("keeps every crawler out of a copy marked SITE_NOINDEX (staging)", () => {
    process.env.SITE_NOINDEX = "1";
    expect(robots()).toEqual({ rules: { userAgent: "*", disallow: "/" } });
  });

  it("reads only 1 or true as on", () => {
    expect([isNoIndexSite("1"), isNoIndexSite("true"), isNoIndexSite(""), isNoIndexSite("0"), isNoIndexSite(undefined)]).toEqual([true, true, false, false, false]);
  });
});
