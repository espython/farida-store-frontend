import PageTitle from "@/components/PageTitle";
import React from "react";
import ComplaintForm from "./components/ComplaintForm";
import { unstable_setRequestLocale } from "next-intl/server";
import { useTranslations } from "next-intl";
import PageContainer from "@/shared/ui/PageContainer";
import { StoreVisit } from "@/modules/content";

interface ContactPageProps {
  params: { locale: string };
}

const ContactPage = ({ params: { locale } }: ContactPageProps) => {
  unstable_setRequestLocale(locale);

  const t = useTranslations("contactPage");

  return (
    <>
      <PageTitle title={t("title")} />
      <PageContainer className="pt-6 pb-8">
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
          <div className="lg:col-span-7">
            <ComplaintForm />
          </div>
          <div className="lg:col-span-5 flex flex-col gap-6">
            <StoreVisit />
          </div>
        </div>
      </PageContainer>
    </>
  );
};

export default ContactPage;
