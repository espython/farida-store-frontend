import { afterEach, describe, expect, it, vi } from "vitest";
import { configureStore } from "@reduxjs/toolkit";
import { baseApi, LOCALE_HEADER } from "./baseApi";

const probeApi = baseApi.injectEndpoints({
  endpoints: (build) => ({ probe: build.query<unknown, void>({ query: () => "probe" }) }),
});

/** The x-locale header of the request the shop API client sends while the page has this <html lang>. */
async function sentLocale(lang: string): Promise<string | null> {
  document.documentElement.lang = lang;
  const fetchMock = vi.fn(async () => new Response("{}", { status: 200, headers: { "Content-Type": "application/json" } }));
  vi.stubGlobal("fetch", fetchMock);
  // The browser resolves /api/shop/... against the page; Node's Request needs an absolute URL.
  const NodeRequest = globalThis.Request;
  vi.stubGlobal("Request", class extends NodeRequest {
    constructor(input: RequestInfo | URL, init?: RequestInit) {
      super(typeof input === "string" ? new URL(input, "https://shop.test") : input, init);
    }
  });
  const store = configureStore({
    reducer: { [baseApi.reducerPath]: baseApi.reducer },
    middleware: (getDefault) => getDefault().concat(baseApi.middleware),
  });
  await store.dispatch(probeApi.endpoints.probe.initiate(undefined, { forceRefetch: true }));
  const request = (fetchMock.mock.calls[0] as unknown as [Request])[0];
  return request.headers.get(LOCALE_HEADER);
}

describe("shop API client", () => {
  afterEach(() => {
    vi.unstubAllGlobals();
    document.documentElement.lang = "";
  });

  it("sends the page's language so the BFF answers product names in it", async () => {
    expect(await sentLocale("ar")).toBe("ar");
    expect(await sentLocale("en")).toBe("en");
  });

  it("sends no language when the page has none", async () => {
    expect(await sentLocale("")).toBeNull();
  });
});
