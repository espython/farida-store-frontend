import { NextResponse } from "next/server";
import { defineRoute } from "@/shared/infrastructure/bff";
import { getContactDetails } from "@/modules/content/index.server";

// The shop's contact details (WordPress, Contact details screen): phone, WhatsApp, email, store address,
// hours, map and social links, both languages. Public.
export const { GET, POST, PUT, PATCH, DELETE, OPTIONS } = defineRoute({
  GET: async () => NextResponse.json(await getContactDetails(), { headers: { "Cache-Control": "public, max-age=60" } }),
});
