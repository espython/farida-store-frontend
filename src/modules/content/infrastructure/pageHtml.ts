import { decodeEntities } from "@/shared/lib/htmlText";
import { toPageLink, type ContentBlock, type TextRun } from "../domain/StorePage";

// WordPress page HTML → plain blocks (headings, paragraphs, lists of text runs
// with bold and checked links). Everything else is dropped, so the storefront
// renders text only and never needs dangerouslySetInnerHTML.

const DROPPED = /<(script|style|template|iframe|object|svg|math|noscript|textarea|select|head|title)\b[\s\S]*?<\/\1\s*>/gi;
const TOKEN = /<!--[\s\S]*?(?:-->|$)|<(\/?)([a-zA-Z][a-zA-Z0-9]*)\b((?:[^>"']|"[^"]*"|'[^']*')*)>|([^<]+)|</g;
const BLOCK = new Set(["p", "div", "section", "article", "blockquote", "figure", "figcaption", "header", "footer", "main", "aside", "table", "tr", "pre", "address", "dl", "dt", "dd", "hr"]);
const HEADING = /^h([1-6])$/;
const BOLD = new Set(["strong", "b"]);

function hrefOf(attrs: string): string | null {
  const m = /(?:^|\s)href\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'>]+))/i.exec(attrs);
  return m ? toPageLink(decodeEntities(m[1] ?? m[2] ?? m[3] ?? "")) : null;
}

/** Joins runs with the same look, trims the edges and line breaks, drops empty runs. */
function tidy(runs: TextRun[]): TextRun[] {
  const merged: TextRun[] = [];
  for (const run of runs) {
    const last = merged[merged.length - 1];
    if (last && Boolean(last.bold) === Boolean(run.bold) && last.href === run.href) last.text += run.text;
    else merged.push({ ...run });
  }
  for (const run of merged) run.text = run.text.replace(/ *\n */g, "\n");
  const kept = merged.filter((r) => r.text !== "");
  if (kept.length) {
    kept[0].text = kept[0].text.replace(/^[\s]+/, "");
    kept[kept.length - 1].text = kept[kept.length - 1].text.replace(/[\s]+$/, "");
  }
  return kept.filter((r) => r.text !== "").map((r) => ({ text: r.text, ...(r.bold ? { bold: true } : {}), ...(r.href ? { href: r.href } : {}) }));
}

export function htmlToBlocks(html: string): ContentBlock[] {
  const blocks: ContentBlock[] = [];
  /** The text being collected: a paragraph, a heading or a list item. */
  let current: { kind: "paragraph" | "item" } | { kind: "heading"; level: 2 | 3 } | null = null;
  let runs: TextRun[] = [];
  /** The outermost open list; nested lists add their items to it. */
  let list: { ordered: boolean; items: TextRun[][] } | null = null;
  let depth = 0;
  let bold = 0;
  const links: (string | null)[] = [];

  const flush = () => {
    if (!current) return;
    const kept = tidy(runs);
    if (current.kind === "heading") {
      const text = kept.map((r) => r.text).join("").replace(/\s+/g, " ").trim();
      if (text) blocks.push({ kind: "heading", level: current.level, text });
    } else if (kept.length) {
      if (current.kind === "item" && list) list.items.push(kept);
      else blocks.push({ kind: "paragraph", runs: kept });
    }
    current = null;
    runs = [];
  };

  const addText = (text: string) => {
    if (!current) {
      if (!text.trim()) return;
      current = { kind: list ? "item" : "paragraph" };
    }
    const href = links.length ? links[links.length - 1] : null;
    runs.push({ text, ...(bold > 0 ? { bold: true } : {}), ...(href ? { href } : {}) });
  };

  for (const m of Array.from(html.replace(DROPPED, "").matchAll(TOKEN))) {
    const [whole, closing, rawTag, attrs, text] = m;
    if (text !== undefined || whole === "<") {
      addText(decodeEntities(text ?? whole).replace(/\s+/g, " "));
      continue;
    }
    if (!rawTag) continue; // a comment
    const tag = rawTag.toLowerCase();
    const heading = HEADING.exec(tag);

    if (tag === "ul" || tag === "ol") {
      flush();
      if (!closing) {
        if (depth++ === 0) list = { ordered: tag === "ol", items: [] };
      } else if (depth > 0 && --depth === 0 && list) {
        if (list.items.length) blocks.push({ kind: "list", ordered: list.ordered, items: list.items });
        list = null;
      }
    } else if (tag === "li") {
      flush();
      if (!closing && list) current = { kind: "item" };
    } else if (heading) {
      flush();
      // The page title is the h1; headings in the text are h2, and h3 below it.
      if (!closing && !list) current = { kind: "heading", level: Number(heading[1]) <= 2 ? 2 : 3 };
    } else if (BLOCK.has(tag)) {
      // Inside a list item, wpautop's <p> is part of the item.
      if (!(list && current?.kind === "item")) flush();
    } else if (tag === "br") {
      if (current) addText("\n");
    } else if (tag === "td" || tag === "th") {
      if (closing) addText(" ");
    } else if (BOLD.has(tag)) {
      bold = Math.max(0, bold + (closing ? -1 : 1));
    } else if (tag === "a") {
      if (closing) links.pop();
      else links.push(hrefOf(attrs ?? ""));
    }
  }
  flush();
  if (list && list.items.length) blocks.push({ kind: "list", ordered: list.ordered, items: list.items });
  return blocks;
}
