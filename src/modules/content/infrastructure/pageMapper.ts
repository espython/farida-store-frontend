import { decodeEntities } from "@/shared/lib/htmlText";
import { isStorePageKey, type StorePage } from "../domain/StorePage";
import { htmlToBlocks } from "./pageHtml";
import type { WpPageDto } from "./wpPageDto";

const isoDate = (raw: unknown): string | null => {
  if (typeof raw !== "string") return null;
  const time = Date.parse(raw);
  return Number.isNaN(time) ? null : new Date(time).toISOString();
};

export function toStorePage(dto: WpPageDto): StorePage | null {
  if (!dto || !isStorePageKey(dto.key)) return null;
  return {
    key: dto.key,
    title: decodeEntities(typeof dto.title === "string" ? dto.title : "").replace(/\s+/g, " ").trim(),
    blocks: htmlToBlocks(typeof dto.content === "string" ? dto.content : ""),
    updatedAt: isoDate(dto.modified),
  };
}

/** One page per key (the first wins, WordPress sends the last changed first). */
export function toStorePages(data: unknown): StorePage[] {
  const out = new Map<string, StorePage>();
  for (const dto of Array.isArray(data) ? (data as WpPageDto[]) : []) {
    const page = toStorePage(dto);
    if (page && !out.has(page.key)) out.set(page.key, page);
  }
  return Array.from(out.values());
}
