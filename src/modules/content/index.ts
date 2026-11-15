// Public API of the content context (client-safe). Server code is in ./index.server.
export type { PromoLink, PromoPlacement, Promotion, Promotions } from "./domain/Promotion";
export { STORE_PAGE_KEYS, hasContent, isStorePageKey, pageSummary } from "./domain/StorePage";
export type { ContentBlock, StorePage, StorePageKey, TextRun } from "./domain/StorePage";

// Application: store wiring and use cases.
export { contentApi } from "./application/contentApi";
export { CONTENT_KEY, contentActions, contentReducer, initialContentState } from "./application/contentSlice";
export type { ContentState } from "./application/contentSlice";
export { useAnnouncementBar, usePromotions } from "./application/usePromotions";

// UI.
export { default as AnnouncementBar } from "./ui/AnnouncementBar";
export { default as HeroBanners } from "./ui/HeroBanners";
export { default as MiniPromos } from "./ui/MiniPromos";
export { default as StorePageView } from "./ui/StorePageView";
export { default as StorePageLinks } from "./ui/StorePageLinks";
