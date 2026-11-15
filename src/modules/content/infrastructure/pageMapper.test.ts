import { describe, expect, it } from "vitest";
import { toStorePages } from "./pageMapper";

describe("toStorePages", () => {
  it("maps known pages, first per key wins, unknown and bad entries dropped", () => {
    const pages = toStorePages([
      { key: "shipping", title: "Shipping &amp; delivery", content: "<p>Fast</p>", modified: "2026-11-10T09:00:00+00:00" },
      { key: "shipping", title: "Older", content: "<p>Old</p>", modified: "2026-01-01T00:00:00+00:00" },
      { key: "contact", title: "Nope", content: "<p>x</p>", modified: "" },
      null,
      { key: "faq", title: 5, content: null, modified: "not a date" },
    ]);
    expect(pages).toEqual([
      { key: "shipping", title: "Shipping & delivery", blocks: [{ kind: "paragraph", runs: [{ text: "Fast" }] }], updatedAt: "2026-11-10T09:00:00.000Z" },
      { key: "faq", title: "", blocks: [], updatedAt: null },
    ]);
  });

  it("answers an empty list for anything but an array", () => {
    expect(toStorePages({ code: "rest_no_route" })).toEqual([]);
  });
});
