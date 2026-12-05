#!/bin/sh
# Seeds sample store pages (F5): About us, Shipping and FAQ in both languages, so the
# storefront pages have text on staging. Privacy, terms and returns stay unwritten (the
# storefront shows "being prepared"). The owner's real texts replace these on production.
# Runs inside the wpcli container after setup.sh. Skips if any store page exists.
#   docker compose --profile tools run --rm wpcli sh /seed-pages.sh
set -eu

if [ "$(wp post list --post_type=farida_page --post_status=any --format=count)" != "0" ]; then
  echo "Store pages exist; nothing seeded."
  exit 0
fi

page() { # key lang title content
  id=$(wp post create --post_type=farida_page --post_status=publish --post_title="$3" --post_content="$4" --porcelain)
  wp post meta update "$id" _farida_page_key "$1" >/dev/null
  wp post meta update "$id" _farida_lang "$2" >/dev/null
  echo "$1 ($2): $id"
}

page about en "About Farida" "Farida is a family kitchen-appliance shop (sample text for staging).

<h2>What we sell</h2>
Blenders, coffee machines, cookware and small appliances from brands we use at home.

<h2>Why shop with us</h2>
<ul>
	<li><strong>Cash on delivery</strong> everywhere in Egypt</li>
	<li>A 2-year warranty on every appliance</li>
	<li>Real people on the phone: <a href=\"/contact\">contact us</a></li>
</ul>"
page about ar "عن فريدة" "فريدة متجر عائلي لأجهزة المطبخ (نص تجريبي لبيئة الاختبار).

<h2>ماذا نبيع</h2>
خلاطات وماكينات قهوة وأدوات طهي وأجهزة صغيرة من ماركات نستخدمها في بيوتنا.

<h2>لماذا تتسوق معنا</h2>
<ul>
	<li><strong>الدفع عند الاستلام</strong> في كل محافظات مصر</li>
	<li>ضمان سنتين على كل جهاز</li>
	<li>فريق حقيقي يرد عليك: <a href=\"/contact\">تواصل معنا</a></li>
</ul>"
page shipping en "Shipping and delivery" "Sample text for staging.

<h2>Delivery times</h2>
<ol>
	<li>Cairo and Giza: 1 to 2 working days</li>
	<li>Other governorates: 3 to 5 working days</li>
</ol>
<h2>Fees</h2>
Free delivery in Cairo and Giza on orders over <strong>2,000 EGP</strong>. The fee for your address shows at checkout."
page shipping ar "الشحن والتوصيل" "نص تجريبي لبيئة الاختبار.

<h2>مدة التوصيل</h2>
<ol>
	<li>القاهرة والجيزة: يوم إلى يومين عمل</li>
	<li>باقي المحافظات: ٣ إلى ٥ أيام عمل</li>
</ol>
<h2>الرسوم</h2>
توصيل مجاني للقاهرة والجيزة للطلبات فوق <strong>٢٬٠٠٠ جنيه</strong>. تظهر رسوم عنوانك عند إتمام الطلب."
page faq en "Frequently asked questions" "Sample text for staging.

<h2>Can I pay cash on delivery?</h2>
Yes. Every order is paid in cash when it arrives.

<h2>Can I cancel an order?</h2>
Yes, until it is sent out, from <a href=\"/userorders\">your orders</a>.

<h2>How do I return an item?</h2>
Within 14 days of delivery, from the order page."
page faq ar "الأسئلة الشائعة" "نص تجريبي لبيئة الاختبار.

<h2>هل يمكنني الدفع عند الاستلام؟</h2>
نعم. تُدفع كل الطلبات نقداً عند وصولها.

<h2>هل يمكنني إلغاء الطلب؟</h2>
نعم، قبل خروجه للتوصيل، من <a href=\"/userorders\">طلباتي</a>.

<h2>كيف أُرجع منتجاً؟</h2>
خلال ١٤ يوماً من التوصيل، من صفحة الطلب."
