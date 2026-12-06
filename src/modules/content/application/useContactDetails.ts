"use client";
import { useLocale } from "next-intl";
import type { Locale } from "@/shared/kernel/Locale";
import { emptyContactDetails, inLanguage } from "../domain/ContactDetails";
import { contentApi } from "./contentApi";

const EMPTY = emptyContactDetails();

/** The shop's contact details in the page's language; empty while loading or if WordPress is unreachable. */
export const useContactDetails = () => {
  const locale = useLocale() as Locale;
  const { data } = contentApi.useGetContactDetailsQuery();
  return { ...inLanguage(data ?? EMPTY, locale), locale };
};
