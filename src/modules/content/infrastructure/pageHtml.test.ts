import { describe, expect, it } from "vitest";
import { htmlToBlocks } from "./pageHtml";

describe("htmlToBlocks", () => {
  it("keeps headings, paragraphs, lists, bold and line breaks", () => {
    const html = `<h2>Delivery</h2>\n<p>We deliver in <strong>2&ndash;4 days</strong>.<br />\nCairo &amp; Giza first.</p>\n<h4>Fees</h4><ul>\n<li>Cairo: 50 EGP</li>\n<li><p>Other <b>governorates</b></p></li>\n</ul><ol><li>One</li></ol>`;
    expect(htmlToBlocks(html)).toEqual([
      { kind: "heading", level: 2, text: "Delivery" },
      { kind: "paragraph", runs: [{ text: "We deliver in " }, { text: "2–4 days", bold: true }, { text: ".\nCairo & Giza first." }] },
      { kind: "heading", level: 3, text: "Fees" },
      { kind: "list", ordered: false, items: [[{ text: "Cairo: 50 EGP" }], [{ text: "Other " }, { text: "governorates", bold: true }]] },
      { kind: "list", ordered: true, items: [[{ text: "One" }]] },
    ]);
  });

  it("keeps safe links and drops the rest of the tag", () => {
    const html = `<p><a href="/contact" onclick="x()">Contact</a>, <a href='https://maps.example/x'>map</a>, <a href="mailto:store@farida.com">mail</a>, <a href=tel:01089953368>call</a></p>`;
    expect(htmlToBlocks(html)).toEqual([
      {
        kind: "paragraph",
        runs: [
          { text: "Contact", href: "/contact" },
          { text: ", " },
          { text: "map", href: "https://maps.example/x" },
          { text: ", " },
          { text: "mail", href: "mailto:store@farida.com" },
          { text: ", " },
          { text: "call", href: "tel:01089953368" },
        ],
      },
    ]);
  });

  it.each(["javascript:alert(1)", "JaVaScRiPt&#58;alert(1)", "//evil.example", "http://plain.example", "data:text/html,x", "/\\evil.example", "vbscript:x"])(
    "drops the link %s but keeps its text",
    (href) => {
      expect(htmlToBlocks(`<p><a href="${href}">Click</a></p>`)).toEqual([{ kind: "paragraph", runs: [{ text: "Click" }] }]);
    }
  );

  it("drops scripts, styles, frames, comments, images and tag attributes", () => {
    const html = `<script>alert(1)</script><style>p{}</style><!-- note --><p onmouseover="x()">Hi<img src=x onerror=alert(1)><iframe src="https://x"></iframe><svg><script>y()</script></svg> there</p><p></p><p>   </p>`;
    expect(htmlToBlocks(html)).toEqual([{ kind: "paragraph", runs: [{ text: "Hi there" }] }]);
  });

  it("keeps markup-like text as text", () => {
    expect(htmlToBlocks("<p>a &lt;b&gt; c < d</p>")).toEqual([{ kind: "paragraph", runs: [{ text: "a <b> c < d" }] }]);
  });

  it("reads bare text, nested lists and unclosed tags", () => {
    expect(htmlToBlocks("Intro text<ul><li>A<ul><li>A1</li></ul></li><li>B")).toEqual([
      { kind: "paragraph", runs: [{ text: "Intro text" }] },
      { kind: "list", ordered: false, items: [[{ text: "A" }], [{ text: "A1" }], [{ text: "B" }]] },
    ]);
    expect(htmlToBlocks("")).toEqual([]);
  });

  it("keeps Arabic text", () => {
    expect(htmlToBlocks("<h2>الشحن</h2><p>نوصل خلال <strong>٢–٤ أيام</strong></p>")).toEqual([
      { kind: "heading", level: 2, text: "الشحن" },
      { kind: "paragraph", runs: [{ text: "نوصل خلال " }, { text: "٢–٤ أيام", bold: true }] },
    ]);
  });
});
