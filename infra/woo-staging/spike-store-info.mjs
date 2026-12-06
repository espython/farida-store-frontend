// Contact details (infra/wordpress/mu-plugins/farida-store-info.php): the public route the storefront reads.
// The admin screen (who may edit it, what it refuses) is checked in a browser; see the README findings.
//
//   node spike-store-info.mjs
const WP = process.env.WP_URL || "http://localhost:8080";
let failed = 0;
const check = (name, ok, note = "") => {
  if (!ok) failed++;
  console.log(`${ok ? "PASS" : "FAIL"}  ${name}${note ? `  -- ${note}` : ""}`);
};

const res = await fetch(`${WP}/wp-json/farida/v1/contact-info`);
const d = await res.json();
check("public, no sign-in", res.status === 200, `${res.status}`);
check("cached a minute", res.headers.get("cache-control") === "public, max-age=60", res.headers.get("cache-control") ?? "");
check("every field present", ["phone", "whatsapp", "email", "address", "hours", "map", "social"].every((k) => k in d), Object.keys(d).join(","));
check("address and hours in both languages", ["address", "hours"].every((k) => typeof d[k]?.en === "string" && typeof d[k]?.ar === "string"));
check("map is null or numbers", d.map === null || (typeof d.map.lat === "number" && typeof d.map.lng === "number"), JSON.stringify(d.map));
check("social: facebook, instagram, tiktok only", JSON.stringify(Object.keys(d.social ?? {})) === JSON.stringify(["facebook", "instagram", "tiktok"]));
check("social links are https or empty", Object.values(d.social ?? {}).every((u) => u === "" || String(u).startsWith("https://")));
const write = await fetch(`${WP}/wp-json/farida/v1/contact-info`, { method: "POST", body: "{}" });
check("no writing through the route", write.status === 404 || write.status === 405, `${write.status}`);
check("not on wp/v2/settings for visitors", (await fetch(`${WP}/wp-json/wp/v2/settings`)).status === 401);
console.log(failed ? `\n${failed} failed` : "\nall passed");
process.exitCode = failed ? 1 : 0;
