import { AppError } from "@/shared/kernel/AppError";
import { decodeEntities } from "@/shared/lib/htmlText";
import { DEFAULT_LOCALE, type Locale } from "@/shared/kernel/Locale";
import { wooFetch } from "@/shared/infrastructure/wooClient.server";
import { serializedPerKey } from "@/shared/infrastructure/perKeyQueue.server";
import { canCancel } from "../domain/cancellation";
import { isOrderNumber, ORDERS_PER_PAGE, type Order, type OrderPage } from "../domain/Order";
import { canRequestReturn, type ReturnRequest } from "../domain/ReturnRequest";
import { toOrder, toOrderSummary, type OrderProductRefs } from "./orderMapper";
import { cancelNote, returnNote } from "./orderNotes";
import { isKnownWooStatus, isListedWooStatus } from "./statusMapper";
import type { StoreProductRef, WcOrder, WcOrderListItem } from "./wcOrderDto";

// Orders are read with the server keys (customers cannot read wc/v3), so the
// caller must pass a customer id WordPress verified (verifiedCaller in app/api).
// Woo's `customer=0` means guest orders: never let an empty or zero id through.
const requireCustomer = (customerId: string) => {
  if (!/^[1-9]\d*$/.test(customerId)) throw new AppError("unauthenticated", "Sign in to see your orders", 401);
};

const notFound = () => new AppError("not_found", "Not found", 404);

const intHeader = (headers: Headers, name: string, fallback: number) => {
  const n = Number.parseInt(headers.get(name) ?? "", 10);
  return Number.isFinite(n) && n >= 0 ? n : fallback;
};

/** One page of the customer's orders, newest first. */
export async function listOrders(customerId: string, page: number): Promise<OrderPage> {
  requireCustomer(customerId);
  const res = await wooFetch<WcOrderListItem[]>({
    path: "/wc/v3/orders",
    auth: "keys",
    query: {
      customer: customerId,
      page,
      per_page: ORDERS_PER_PAGE,
      orderby: "date",
      order: "desc",
      _fields: "id,status,currency,date_created,total,line_items",
    },
  });
  return {
    orders: res.data.filter((o) => isListedWooStatus(o.status)).map(toOrderSummary),
    page,
    totalPages: Math.max(1, intHeader(res.headers, "x-wp-totalpages", 1)),
    total: intHeader(res.headers, "x-wp-total", res.data.length),
  };
}

/**
 * The order's products in the catalog: slug for the links and name in `locale` (the order itself stores
 * the English name). A missing or failing lookup only drops links and keeps the stored names.
 */
async function productsOf(productIds: number[], locale: Locale): Promise<OrderProductRefs> {
  const ids = productIds.filter((id, i) => id > 0 && productIds.indexOf(id) === i);
  if (!ids.length) return {};
  try {
    const { data } = await wooFetch<StoreProductRef[]>({
      path: "/wc/store/v1/products",
      query: { include: ids.join(","), per_page: ids.length, _fields: "id,slug,name", lang: locale },
      next: { revalidate: 300, tags: ["catalog"] },
    });
    return Object.fromEntries(
      data.map((p) => [String(p.id), { slug: p.slug, title: p.name ? decodeEntities(p.name) : undefined }])
    );
  } catch {
    return {};
  }
}

const withProducts = async (data: WcOrder, locale: Locale) =>
  toOrder(data, await productsOf(data.line_items.map((l) => l.product_id), locale));

/** The raw order if it is the customer's and listed; anyone else's is "not found". */
async function readOwnOrder(orderId: string, customerId: string): Promise<WcOrder> {
  requireCustomer(customerId);
  if (!isOrderNumber(orderId)) throw notFound();
  const { data } = await wooFetch<WcOrder>({
    path: `/wc/v3/orders/${orderId}`,
    auth: "keys",
    // Woo answers 404 for an unknown id and 400 for some malformed ones.
    mapError: (status) => (status === 404 || status === 400 ? notFound() : undefined),
  });
  if (String(data.customer_id) !== customerId || !isListedWooStatus(data.status)) throw notFound();
  return data;
}

/** One of the customer's orders; anyone else's, or a hidden one, is "not found". */
export async function getOrder(orderId: string, customerId: string, locale: Locale = DEFAULT_LOCALE): Promise<Order> {
  return withProducts(await readOwnOrder(orderId, customerId), locale);
}

/** Sets the order's Woo status and leaves a private note for the shop (a failed note is only logged). */
async function changeStatus(orderId: string, status: string, note: string): Promise<WcOrder> {
  const { data } = await wooFetch<WcOrder>({ method: "PUT", path: `/wc/v3/orders/${orderId}`, auth: "keys", body: { status } });
  try {
    await wooFetch({ method: "POST", path: `/wc/v3/orders/${orderId}/notes`, auth: "keys", body: { note, customer_note: false } });
  } catch (err) {
    console.error(`[orders] note on order ${orderId} failed`, err);
  }
  return data;
}

// Cancel and return run one at a time per order, re-reading it first, so a
// double click or two tabs change it once. Woo has no conditional update: if
// the shop changes the order in the moment between the read and the write,
// the customer's change wins (the shop sees it in the order notes).

/** Cancels one of the customer's orders if it is still cancellable; an already cancelled order is returned as is. */
export function cancelOrder(orderId: string, customerId: string, locale: Locale = DEFAULT_LOCALE): Promise<Order> {
  return serializedPerKey(`order:${orderId}`, async () => {
    const raw = await readOwnOrder(orderId, customerId);
    const order = toOrder(raw);
    if (order.status === "cancelled") return withProducts(raw, locale);
    // An unknown status reads as "placed" but may mean the order already left (a status the owner added).
    if (!isKnownWooStatus(raw.status) || !canCancel(order)) throw new AppError("not_cancellable", "This order can no longer be cancelled", 409);
    return withProducts(await changeStatus(orderId, "cancelled", cancelNote()), locale);
  });
}

/** Asks for a return of a delivered order within the return window; a second request is returned as is. */
export function requestReturn(
  orderId: string,
  customerId: string,
  request: ReturnRequest,
  { now = new Date(), locale = DEFAULT_LOCALE }: { now?: Date; locale?: Locale } = {}
): Promise<Order> {
  return serializedPerKey(`order:${orderId}`, async () => {
    const raw = await readOwnOrder(orderId, customerId);
    const order = toOrder(raw);
    if (order.status === "return_requested") return withProducts(raw, locale);
    if (!canRequestReturn(order, now)) throw new AppError("not_returnable", "This order can no longer be returned", 409);
    return withProducts(await changeStatus(orderId, "return-requested", returnNote(request)), locale);
  });
}
