// Store pages edited in WordPress (F5 #224, #198): About us and the legal and
// trust pages. The text is kept as plain structure (headings, paragraphs, lists,
// bold, links), never as HTML. Pure domain: no React, Redux, Next or WordPress.

export const STORE_PAGE_KEYS = ["about", "privacy", "terms", "shipping", "returns", "faq"] as const;
export type StorePageKey = (typeof STORE_PAGE_KEYS)[number];

export const isStorePageKey = (value: unknown): value is StorePageKey =>
  typeof value === "string" && (STORE_PAGE_KEYS as readonly string[]).includes(value);

/** A piece of running text; `href` is already checked by `toPageLink`. */
export interface TextRun {
  text: string;
  bold?: boolean;
  href?: string;
}

export type ContentBlock =
  | { kind: "heading"; level: 2 | 3; text: string }
  | { kind: "paragraph"; runs: TextRun[] }
  | { kind: "list"; ordered: boolean; items: TextRun[][] };

export interface StorePage {
  key: StorePageKey;
  title: string;
  blocks: ContentBlock[];
  /** ISO date of the last change, or null when unknown. */
  updatedAt: string | null;
}

/** Storefront paths ("/en/contact", not "//host"), https addresses, mailto: and tel:; anything else is no link. */
export function toPageLink(raw: unknown): string | null {
  if (typeof raw !== "string") return null;
  const href = raw.trim();
  if (/^\/(?![/\\])[^\s\\]*$/.test(href)) return href;
  if (/^mailto:[^\s@/:]+@[^\s@/:]+$/i.test(href)) return href;
  if (/^tel:\+?[0-9\s().-]{3,20}$/i.test(href)) return href;
  if (/^https:\/\/[^\s/\\]+[^\s\\]*$/i.test(href)) {
    try {
      return new URL(href).protocol === "https:" ? href : null;
    } catch {
      return null;
    }
  }
  return null;
}

/** A page with nothing to read is treated as not written yet. */
export const hasContent = (page: StorePage | null | undefined): page is StorePage =>
  Boolean(page && page.blocks.length > 0);

export interface FaqEntry {
  question: string;
  answer: ContentBlock[];
}

/**
 * FAQ layout: every heading is a question and the blocks up to the next heading
 * its answer. Blocks before the first heading are an introduction.
 */
export function toFaq(blocks: ContentBlock[]): { intro: ContentBlock[]; entries: FaqEntry[] } {
  const intro: ContentBlock[] = [];
  const entries: FaqEntry[] = [];
  for (const block of blocks) {
    if (block.kind === "heading") entries.push({ question: block.text, answer: [] });
    else (entries.length ? entries[entries.length - 1].answer : intro).push(block);
  }
  return { intro, entries };
}

/** Plain text of the first paragraph, for the meta description (at most 160 characters). */
export function pageSummary(page: StorePage): string {
  const first = page.blocks.find((b) => b.kind === "paragraph");
  if (!first || first.kind !== "paragraph") return "";
  const text = first.runs.map((r) => r.text).join("").replace(/\s+/g, " ").trim();
  return text.length > 160 ? `${text.slice(0, 157).trimEnd()}…` : text;
}
