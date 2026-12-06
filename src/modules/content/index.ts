// Public API of the content context (client-safe). Server code is in ./index.server.
export type { PromoLink, PromoPlacement, Promotion, Promotions } from "./domain/Promotion";
export type { ContactDetails, SocialNetwork } from "./domain/ContactDetails";
export { STORE_PAGE_KEYS, hasContent, isStorePageKey, pageSummary } from "./domain/StorePage";
export type { ContentBlock, StorePage, StorePageKey, TextRun } from "./domain/StorePage";

// Application: store wiring and use cases.
export { contentApi } from "./application/contentApi";
export { CONTENT_KEY, contentActions, contentReducer, initialContentState } from "./application/contentSlice";
export type { ContentState } from "./application/contentSlice";
export { useAnnouncementBar, usePromotions } from "./application/usePromotions";
export { useContactDetails } from "./application/useContactDetails";

// UI.
export { default as AnnouncementBar } from "./ui/AnnouncementBar";
export { default as HeroBanners } from "./ui/HeroBanners";
export { default as MiniPromos } from "./ui/MiniPromos";
export { default as StorePageView } from "./ui/StorePageView";
export { default as StorePageLinks } from "./ui/StorePageLinks";
export { default as SupportContacts } from "./ui/SupportContacts";
export { default as SocialLinks } from "./ui/SocialLinks";
export { default as StoreVisit } from "./ui/StoreVisit";
