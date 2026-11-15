// Store pages spike for F5 (#224, #198): the farida/v1/pages route from
// infra/wordpress/mu-plugins/farida-pages.php, against the local staging stack
// after setup.sh and seed-pages.sh. Read-only except a few temporary entries.
//
//   node spike-pages.mjs
import { execFileSync } from "node:child_process";

const BASE = process.env.WP_URL || "http://localhost:8080";
const results = [];
const check = (name, ok, note = "") => {
  results.push({ ok });
  console.log(`${ok ? "PASS" : "FAIL"}  ${name}${note ? `  -- ${note}` : ""}`);
};
const get = async (path, tries = 3) => {
  let res;
  try {
    res = await fetch(`${BASE}/wp-json${path}`);
  } catch (e) {
    if (tries > 1) return get(path, tries - 1); // the local Apache sometimes drops a kept-alive socket
    throw e;
  }
  return { status: res.status, json: await res.json().catch(() => null), cc: res.headers.get("cache-control") };
};
const wp = (...args) => execFileSync("docker", ["compose", "--profile", "tools", "run", "--rm", "-T", "wpcli", "wp", ...args], { encoding: "utf8", stdio: ["ignore", "pipe", "ignore"] }).trim();
const create = (status, title, content, key, lang) => {
  const id = wp("post", "create", "--post_type=farida_page", `--post_status=${status}`, `--post_title=${title}`, `--post_content=${content}`, "--porcelain");
  if (key) wp("post", "meta", "update", id, "_farida_page_key", key);
  if (lang) wp("post", "meta", "update", id, "_farida_lang", lang);
  return id;
};

const en = await get("/farida/v1/pages?lang=en");
const ar = await get("/farida/v1/pages?lang=ar");
check("public 200 per language, cacheable", en.status === 200 && ar.status === 200 && /max-age=60/.test(en.cc ?? ""), en.cc);
const keys = (l) => l.map((p) => p.key).sort().join();
check("seeded: about, faq, shipping per language", keys(en.json) === "about,faq,shipping" && keys(ar.json) === "about,faq,shipping", `${keys(en.json)} / ${keys(ar.json)}`);
check("language filter", en.json.every((p) => !/[؀-ۿ]/.test(p.title)) && ar.json.every((p) => /[؀-ۿ]/.test(p.title)));
const about = en.json.find((p) => p.key === "about");
check("shape has no internal fields", Object.keys(about).sort().join() === "content,key,modified,title");
check("content is paragraphs (wpautop), headings, lists, links", /<p>/.test(about.content) && /<h2>/.test(about.content) && /<li>/.test(about.content) && /href="\/contact"/.test(about.content));
check("modified is an ISO date", !Number.isNaN(Date.parse(about.modified)), about.modified);
check("lang required, en|ar only", (await get("/farida/v1/pages")).status === 400 && (await get("/farida/v1/pages?lang=fr")).status === 400);
check("not exposed on wp/v2", (await get("/wp/v2/farida_page")).status === 404 && [401, 404].includes((await get("/wp/v2/types/farida_page")).status));

const made = [];
try {
  made.push(create("draft", "Draft terms", "<p>Draft</p>", "terms", "en"));
  made.push(create("publish", "No language", "<p>x</p>", "privacy"));
  made.push(create("publish", "Unknown page", "<p>x</p>", "careers", "en"));
  made.push(create("publish", "Unsafe returns", `<p onclick="x()">Hi<script>alert(1)</script><iframe src="https://x"></iframe> <a href="javascript:alert(1)">there</a></p>`, "returns", "en"));
  const after = (await get("/farida/v1/pages?lang=en")).json;
  check("draft hidden", !after.some((p) => p.key === "terms"));
  check("no language stored: hidden", !after.some((p) => p.key === "privacy"));
  check("unknown page key: hidden", !after.some((p) => p.title === "Unknown page"));
  const unsafe = after.find((p) => p.key === "returns")?.content ?? "";
  check("scripts (with their text), frames, handlers and javascript: links stripped", unsafe.includes("Hi") && !/script|>[^<]*alert|iframe|onclick|javascript:/i.test(unsafe), unsafe);
  // A second published About: the last changed wins.
  made.push(create("publish", "About (newer)", "<p>Newer</p>", "about", "en"));
  const newest = (await get("/farida/v1/pages?lang=en")).json.filter((p) => p.key === "about");
  check("one entry per page, the last changed wins", newest.length === 1 && newest[0].title === "About (newer)", JSON.stringify(newest.map((p) => p.title)));
} finally {
  wp("post", "delete", ...made, "--force");
}
console.log(`\n${results.filter((r) => r.ok).length} of ${results.length} passed`);
