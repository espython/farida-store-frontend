// W4 #229: the Arabic catalog without a translation plugin (infra/wordpress/mu-plugins/farida-arabic.php).
// Creates a product with Arabic fields and one without, then checks what the Store API answers for
// lang=en and lang=ar, search in both languages, the English fallback and the cart. Cleans up after itself.
//
//   node --env-file=.env.local spike-arabic.mjs
const WP = process.env.WP_URL || "http://localhost:8080";
const { WC_KEY, WC_SECRET } = process.env;
if (!WC_KEY || !WC_SECRET) throw new Error("Missing WC_KEY / WC_SECRET (see README)");
const basic = "Basic " + Buffer.from(`${WC_KEY}:${WC_SECRET}`).toString("base64");
const RUN = Date.now().toString(36);

let failed = 0;
const check = (name, ok, note = "") => {
  if (!ok) failed++;
  console.log(`${ok ? "PASS" : "FAIL"}  ${name}${note ? `  -- ${note}` : ""}`);
};
const admin = async (path, method = "GET", body) =>
  (await fetch(`${WP}/wp-json/wc/v3${path}`, { method, headers: { Authorization: basic, "Content-Type": "application/json" }, body: body && JSON.stringify(body) })).json();
const store = async (path, query) => {
  const res = await fetch(`${WP}/wp-json/wc/store/v1${path}?${new URLSearchParams(query)}`);
  return { status: res.status, json: await res.json().catch(() => null) };
};

const nameAr = `غلاية اختبار ${RUN}`;
const translated = await admin("/products", "POST", {
  name: `Spike kettle ${RUN}`,
  short_description: "Short in English",
  description: "Long in English",
  regular_price: "500",
  meta_data: [
    { key: "_farida_name_ar", value: nameAr },
    { key: "_farida_short_description_ar", value: "وصف مختصر" },
    { key: "_farida_description_ar", value: "وصف كامل" },
  ],
});
const plain = await admin("/products", "POST", { name: `Spike plain ${RUN}`, regular_price: "300" });

try {
  const en = await store(`/products/${translated.id}`, { lang: "en" });
  const ar = await store(`/products/${translated.id}`, { lang: "ar" });
  check("lang=en keeps the English name", en.json?.name === `Spike kettle ${RUN}`, en.json?.name);
  check("lang=ar answers the Arabic name", ar.json?.name === nameAr, ar.json?.name);
  check("lang=ar answers the Arabic short description", /وصف مختصر/.test(ar.json?.short_description ?? ""));
  check("lang=ar answers the Arabic description", /وصف كامل/.test(ar.json?.description ?? ""));
  check("price is the same in both languages", en.json?.prices?.price === ar.json?.prices?.price, `${en.json?.prices?.price} / ${ar.json?.prices?.price}`);
  const noLang = await store(`/products/${translated.id}`, {});
  check("no lang: English", noLang.json?.name === `Spike kettle ${RUN}`);

  const fallback = await store(`/products/${plain.id}`, { lang: "ar" });
  check("no Arabic filled in: English shown", fallback.json?.name === `Spike plain ${RUN}`, fallback.json?.name);

  const list = await store("/products", { include: `${translated.id},${plain.id}`, lang: "ar" });
  check("lists are translated too", list.json?.some?.((p) => p.name === nameAr));

  for (const [q, lang] of [["غلاية اختبار", "ar"], ["غلاية اختبار", "en"], [`Spike kettle ${RUN}`, "ar"]]) {
    const r = await store("/products", { search: q, lang });
    check(`search "${q}" (lang=${lang}) finds it`, r.json?.some?.((p) => p.id === translated.id));
  }
  const none = await store("/products", { search: `لا يوجد ${RUN}`, lang: "ar" });
  check("search for something absent finds nothing", Array.isArray(none.json) && none.json.length === 0);

  const cats = await store("/products/categories", { lang: "ar" });
  check("categories answer with lang=ar", cats.status === 200 && Array.isArray(cats.json));

  // The cart (the storefront's signed-in cart and checkout pass lang too). A Cart-Token stands in for the nonce.
  const first = await fetch(`${WP}/wp-json/wc/store/v1/cart`);
  const cartToken = first.headers.get("cart-token");
  const cartCall = async (path, query, body) => {
    const res = await fetch(`${WP}/wp-json/wc/store/v1/cart${path}?${new URLSearchParams(query)}`, {
      method: body ? "POST" : "GET",
      headers: { "Cart-Token": cartToken, "Content-Type": "application/json" },
      body: body && JSON.stringify(body),
    });
    return res.json();
  };
  const added = await cartCall("/add-item", { lang: "ar" }, { id: translated.id, quantity: 1 });
  check("cart change answers the Arabic name (lang=ar)", added.items?.some((i) => i.name === nameAr), JSON.stringify(added.items?.map((i) => i.name)));
  const cartEn = await cartCall("", { lang: "en" });
  check("cart in English (lang=en)", cartEn.items?.some((i) => i.name === `Spike kettle ${RUN}`));
  const items = await cartCall("/items", { lang: "ar" });
  check("cart items list in Arabic", Array.isArray(items) && items.some((i) => i.name === nameAr));
} finally {
  await admin(`/products/${translated.id}?force=true`, "DELETE");
  await admin(`/products/${plain.id}?force=true`, "DELETE");
}
console.log(failed ? `\n${failed} failed` : "\nall passed");
process.exitCode = failed ? 1 : 0;
