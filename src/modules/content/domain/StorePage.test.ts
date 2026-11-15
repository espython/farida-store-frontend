import { describe, expect, it } from "vitest";
import { hasContent, isStorePageKey, pageSummary, toFaq, toPageLink, type StorePage } from "./StorePage";

const page = (over: Partial<StorePage> = {}): StorePage => ({ key: "about", title: "About", blocks: [], updatedAt: null, ...over });

describe("store pages", () => {
  it("knows its page keys", () => {
    expect(["about", "privacy", "terms", "shipping", "returns", "faq"].every(isStorePageKey)).toBe(true);
    expect(isStorePageKey("contact")).toBe(false);
    expect(isStorePageKey(undefined)).toBe(false);
  });

  it("accepts store paths, https, mailto and tel links only", () => {
    expect(toPageLink(" /en/contact ")).toBe("/en/contact");
    expect(toPageLink("https://farida.example/a?b=c")).toBe("https://farida.example/a?b=c");
    expect(toPageLink("mailto:store@farida.com")).toBe("mailto:store@farida.com");
    expect(toPageLink("tel:+20 108 995 3368")).toBe("tel:+20 108 995 3368");
    for (const bad of ["//evil", "/\\evil", "http://x", "javascript:x", "mailto:a@b?cc=c@d", "tel:abc", "ftp://x", 5]) expect(toPageLink(bad)).toBeNull();
  });

  it("treats a page without text as not written", () => {
    expect(hasContent(null)).toBe(false);
    expect(hasContent(page())).toBe(false);
    expect(hasContent(page({ blocks: [{ kind: "heading", level: 2, text: "x" }] }))).toBe(true);
  });

  it("groups the FAQ by question", () => {
    const answer = { kind: "paragraph" as const, runs: [{ text: "Yes." }] };
    expect(
      toFaq([{ kind: "paragraph", runs: [{ text: "Intro" }] }, { kind: "heading", level: 2, text: "COD?" }, answer, { kind: "heading", level: 3, text: "Empty?" }])
    ).toEqual({
      intro: [{ kind: "paragraph", runs: [{ text: "Intro" }] }],
      entries: [
        { question: "COD?", answer: [answer] },
        { question: "Empty?", answer: [] },
      ],
    });
  });

  it("summarizes the first paragraph in at most 160 characters", () => {
    expect(pageSummary(page({ blocks: [{ kind: "heading", level: 2, text: "H" }, { kind: "paragraph", runs: [{ text: "We are " }, { text: "Farida", bold: true }] }] }))).toBe("We are Farida");
    const long = pageSummary(page({ blocks: [{ kind: "paragraph", runs: [{ text: "word ".repeat(60) }] }] }));
    expect(long.length).toBeLessThanOrEqual(160);
    expect(long.endsWith("…")).toBe(true);
    expect(pageSummary(page())).toBe("");
  });
});
