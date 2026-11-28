# MuChat for PrestaShop — release and acceptance

## همگام‌سازی خودکار برگه‌ها در نسخهٔ ۱٫۱٫۱

اتصال جدید و ارتقای فروشگاه متصل به نسخهٔ ۱٫۱٫۱، برگه‌های عمومی را در همگام‌سازی کاتالوگ وارد پایگاه دانش همان ایجنت می‌کند. گزینهٔ برگه‌ها از فرم تنظیمات فروشگاه حذف شد. در موچت، مقدار پیش‌فرض `sync_public_pages` برای هر اتصال فعال است و مقدار صریح آن هنگام اتصال مجدد حفظ می‌شود. `cms_enabled` در وضعیت همگام‌سازی نشان می‌دهد برگه‌ها در آن فروشگاه قابل دریافت بوده‌اند. نسخهٔ ۱٫۱٫۰ ماژول تا زمان ارتقا همچنان از تنظیم قبلی خودش پیروی می‌کند.

روی فروشگاه فارسی از قبل متصل، یک برگهٔ مرجوعی منتشر شد و ویجت عبارت تصادفی داخل برگه را در پاسخ صحیح برگرداند. پس از حذف برگهٔ آزمایشی، ۵ برگه و ۳۲۲۸ محصول آمادهٔ پاسخ‌گویی باقی ماندند. خاموش‌کردن تنظیم داخلی موچت در یک تراکنش آزمایشی فقط برگه‌ها را از دسترس بازیابی خارج کرد. عرضهٔ این تغییر شامل بک‌اند، کارگر همگام‌سازی، داشبورد و ZIP ماژول است.

## آزمون نسخهٔ ۱٫۱٫۰ در ۲۶ نوامبر ۲۰۲۶

بستهٔ نصب از داشبورد محلی دانلود شد. SHA-256 آن `1fced574970c067d6591757b58e04756680100dcfeeceb22d6c0a866e394f65a` است. هر ۲۰ فایل داخل ZIP با سورس و فایل‌های نصب‌شده روی دو فروشگاه آزمایشی یکسان بودند. فروشگاه فارسی ۳۲۲۸ محصول آمادهٔ جست‌وجو داشت.

| مسیر | آنچه بررسی شد |
| --- | --- |
| نصب و ارتقا | نصب ZIP، ارتقای صف موجود، حذف، نصب مجدد و جداسازی دو فروشگاه روی پرستاشاپ ۸٫۲٫۹ با PHP ۷٫۲ و ۸٫۱ و پرستاشاپ ۹٫۲٫۱ با PHP ۸٫۱ و ۸٫۵ گذشت. ارتقای دو فروشگاه پابرجا تنظیمات اتصال را حفظ کرد. |
| سفارش عضو | یک مشتری آزمایشی وارد فروشگاه شد، نشست ویجت با توکن امضاشده شناسایی شد و مشتری دربارهٔ آخرین سفارش خودش پرسید. هر دو کد رهگیری از یک حامل با صفرهای ابتدایی در خروجی اکشن و جواب نهایی دیده شدند. |
| سفارش مهمان | با مرجع دارای پیشوند # و موبایل صورتحساب درست، ویجت وضعیت پرداخت هنگام تحویل، هزینهٔ ارسال و وضعیت رهگیری را برگرداند. با مرجع تنها، ویجت شمارهٔ تلفن خواست. |
| مرسوله و یادداشت | چند ردیف حامل در ۸٫۲ و مرسوله‌های بومی در ۹٫۲ آزموده شدند. سرویسی که فقط نام حامل داشت به‌عنوان بستهٔ ارسال‌شده گزارش نشد. فقط پیام عمومی کارمند روی همان سفارش و فروشگاه برگردانده شد. |
| شناسایی و موبایل | گزینه‌های نمایش به مهمان، شناسایی عضو و اشتراک مشخصات مستقل‌اند. در مرورگر، توکن عضو پس از فعال‌سازی اشتراک شامل نام و ایمیل شد. شمارهٔ صورتحساب تأییدنشده ماند. یک ماژول آزمایشی از طریق هوک واقعی شمارهٔ تأییدشده و فیلد پیک را ارائه کرد. نمایش فیلدهای انتخابی از مدل Order هم بررسی شد. خروج در یک تب، ویجت شناسایی‌شدهٔ تب دوم را بست. |
| پایگاه دانش | پنج صفحهٔ عمومی از HTTP وارد شدند. در آزمون بعدی، پردازشگرهای فعال یک صفحهٔ جدید فارسی با عبارت مرجوعی تصادفی را نمایه کردند. کاربر از چت دربارهٔ آن پرسید و عبارت درست را دریافت کرد. با خاموش‌کردن گزینه، صفحات از بازیابی خارج شدند. فیلتر انتشار، noindex، دستهٔ والد غیرفعال و فروشگاه دیگر نیز آزموده شد. |
| ویجت و کاتالوگ | چهار بررسی زندهٔ ویجت، هویت، دسترسی کاتالوگ و پیگیری سفارش موفق بودند. در یک اجرای اولیه تولید پاسخ قیمت محصول لغو شد. تکرار همان پرسش در ویجت پاسخ قیمت داد. |
| بک‌اند و داشبورد | ۳۹۲ تست مرتبط بک‌اند با PostgreSQL و Redis آزمایشی و چهار تست بارگذار ویجت گذشتند. فرمت و lint بک‌اند، lint داشبورد و بررسی نوع TypeScript موفق بودند. |

برای تکرار آزمون‌های بومی، [مجموعهٔ سازگاری](compatibility.sh) و [ماتریس نسخه‌های PHP](../.github/workflows/module.yml) را ببینید. آزمون‌های مرسوله و داده‌های سفارش با جدول‌های موقت محدود به همان اتصال کار می‌کنند. افزونهٔ نمونهٔ موبایل و پیک فقط در فروشگاه موقت نصب می‌شود. اتصال مستقیم یک افزونهٔ تجاری OTP یا حمل‌ونقل به نسخه و شیوهٔ ذخیره‌سازی همان افزونه بستگی دارد.


## بازبینی نسخهٔ ۱٫۰٫۱ در ۲۶ نوامبر ۲۰۲۶

مبنای مقایسه افزونهٔ وردپرس موچت ۳٫۰٫۱۲ بود. مسیر اتصال به ایجنت، نمایش ویجت، هویت مشتری، جست‌وجوی محصول، تأیید سفارش مهمان و مالکیت سفارش بررسی شد. ووکامرس از API و فهرست اصطلاحات خودش استفاده می‌کند. در پرستاشاپ، هوک تغییر را در فروشگاه ثبت می‌کند و پردازشگر موچت تغییرات را می‌خواند. این طراحی درخواست شبکه‌ای به مسیر ثبت سفارش اضافه نمی‌کند. وردپرس برای مخاطبان ویجت تنظیمات بیشتری دارد. کنترل ماژول پرستاشاپ در این نسخه روشن یا خاموش کردن ویجت هر فروشگاه است.

| مسیر | آزمون و نتیجه |
| --- | --- |
| نصب و ارتقا | ZIP در دو فروشگاه موجود ارتقا یافت. روی دو نصب تمیز نیز نصب، ارتقا با یک تغییر در صف، حذف و نصب مجدد انجام شد. محیط‌ها پرستاشاپ ۸٫۲٫۹ با PHP ۸٫۱٫۳۴ و پرستاشاپ ۹٫۲٫۱ با PHP ۸٫۵٫۱۳ بودند. |
| تغییرات بومی | تغییر مقدار بومی ویژگی، اجرای هوک واقعی `ProductAttribute` و انتشار برچسب عمومی گروه در هر دو نسخه آزموده شد. آزمون دائمی در [مجموعهٔ سازگاری](compatibility.sh) اجرا می‌شود. |
| کاتالوگ | ۳۲۲۸ محصول و ۱۳۶۷۹ گزینهٔ فروش در موچت با دادهٔ خوانده‌شده از هستهٔ فروشگاه فارسی تطبیق داده شدند. برای شناسه‌ها، قیمت جاری و عادی، موجودی، ویژگی‌ها، SKU و URL گزینه‌ها اختلافی ثبت نشد. هر محصول ساده در تعداد گزینه‌های فروش یک بار حساب شده است. |
| موجودی و ایندکس | تغییر تعداد بین دو مقدار قابل‌فروش رویدادی برای همان تنوع ایجاد نکرد. فروش آخرین واحد، وضعیت همان گزینه را تغییر داد و متن امبدینگ ثابت ماند. در اولین اجرای هم‌زمان با بازخوانی کاتالوگ، تست هش نتیجهٔ قطعی نداد. دو اجرای بعدی این رفتار را تأیید کردند. |
| بازیابی و لینک | در سؤال ۳۱ قیمت درست بود و مدل گاهی شناسهٔ تنوع محصول دیگری را در لینک می‌گذاشت. پاسخ جریانی اکنون برای URL بومی با محصول و مشخصات تنوع قابل‌تشخیص، آدرس یکتای همان گزینه را از شواهد همان پرسش برمی‌دارد. مسیرهای سفارشی بدون شناسه یا با تطبیق مبهم مشمول این تصحیح نیستند. |
| فیلتر فروشگاه | مدل بر اساس سؤال، برچسب‌های دسته، ویژگی تنوع و مشخصهٔ ثابت را از همان فروشگاه می‌گیرد. آزمون قطعات خودرو شامل سازگاری با چند خودرو، سمت نصب، موجودی و تداخل نام مشخصهٔ محصول با ویژگی تنوع است. در فروشگاه فارسی نیز فیلتر چندمشخصه با گزینه‌های بومی مقایسه شد. |
| حساب مشتری و چندفروشگاهی | هویت مهمان، ورود و خروج مشتری و امضای هویت ویجت در فروشگاه واقعی آزموده شد. مرجع و مشخصات صحیح مهمان و هویت مالک به سفارش دسترسی داشتند. اطلاعات اشتباه و مالک فروشگاه دیگر نتیجه‌ای نگرفتند. در هر دو نسخه، کلیدها، تغییرات در صف و دیدپذیری محصول بین دو فروشگاه جدا ماندند. |
| پردازشگر و داشبورد | پاک‌سازی ۲۹۲۸ رکورد غیرفعال قبلی به پایان رسید. هر ۳۲۲۸ محصول فعال آماده بود. داشبورد در نشست واقعی موبایلی اتصال فروشگاه و ZIP جدید را نشان داد و ویجت در صفحهٔ محصول بارگذاری شد. |

در دور نهایی ویجت، ۳۴ پرسش از ۲۶ نوع سناریو از مسیر عمومی برای ایجنت متصل فرستاده شد. هر ۳۴ پاسخ به مشتری رسید و با دادهٔ مرجع تطبیق داشت. هر ۱۶ لینک متمایز در ویترین باز شد و شناسهٔ محصول و تنوع انتخاب‌شده بررسی شد. این دور بازآزمایی هدفمند است. گزارش ۵۰۰ سؤال مربوط به اجرای قبلی است.

- سه صورت‌بندی سؤال ۳۱، قیمت ۱٬۳۱۸٬۰۰۰ تومان و لینک تنوع ۸۷۲۹۵ از محصول ۳۱۴۶۳ را دادند. زمان اجرای جست‌وجوی کاتالوگ در بازپخش محلی از حدود ۶٫۴ ثانیه به ۰٫۶۱ تا ۰٫۷۵ ثانیه رسید. این اندازه‌گیری فقط اجرای کوئری کاتالوگ را پوشش می‌دهد.
- در سؤال ترکیبی، مشتری از دستهٔ لگینگ زنانه یک گزینهٔ رکاب‌دار با مبدأ برند چین، رنگ مشکی، سایز ۱ و سقف ۱٬۶۰۰٬۰۰۰ تومان خواست. تنها تطبیق مرجع تنوع ۵۰۰۶ از محصول ۳۱۹۹ بود. ویجت همان گزینه را با قیمت ۱٬۵۹۸٬۳۴۰ تومان لینک کرد.
- ۶۰۹ تست مرتبط با پرستاشاپ، جست‌وجو، سفارش و مسیرهای چت و ۱۳۰ تست تکمیلی کاتالوگ وردپرس گذشتند. آزمون‌های وابسته به PostgreSQL و Redis روی نمونه‌های آزمایشی جداگانه اجرا شدند. بررسی نوع‌ها و lint در بک‌اند و داشبورد گذشت. پوشش صنف قطعات خودرو از دادهٔ آزمایشی در PostgreSQL می‌آید. آزمون سرتاسری ویجت روی فروشگاه فارسی پوشاک اجرا شد.

برای تکرار آزمون بومی از `tests/compatibility.sh 8.2.9-apache 18482` و `tests/compatibility.sh 9.2.1-apache 18492` استفاده کنید. رفتار هوک موجودی را می‌توان با [مستند رسمی پرستاشاپ](https://devdocs.prestashop-project.org/9/modules/concepts/hooks/list-of-hooks/actionupdatequantity/) مقایسه کرد. بستهٔ این بازبینی [نسخهٔ ۱٫۰٫۱](../../muchat-dashboard/apps/dashboard/public/integrations/muchat-prestashop-1.0.1.zip) است. فایل‌های داخل آن و SHA-256 نسخهٔ سرو‌شده توسط داشبورد با منبع تطبیق داده شدند.

## Deployment

1. Apply the additive enum migration from `muchat-fastapi/scripts/sql/add_prestashop_integration.sql` to the target PostgreSQL database before starting new application code. For an existing installation upgrading to 1.1.0, `muchat-fastapi/scripts/sql/add_prestashop_pages.sql` adds the new page type. Both scripts are safe to rerun. Check the integration and datasource enum values on the target.
2. Deploy the API, dashboard (including the ZIP and its checksum), workers and Beat configuration from the same release. Workers must consume `datasource_prestashop_tasks` and `datasource_prestashop_product_tasks`. A Beat entry publishes the central scheduler every 30 seconds. Set the normal MuChat credential-encryption keys consistently on API and workers.
3. Pilot one shop. Confirm a public shop HTTPS URL, operational widget channel, product quota, successful return from dashboard consent, first full catalog pass and increasing ready count. Look up a known variant, switch its last unit to unavailable and verify the result under the correct agent. Test a guest order with matching and incorrect details and a signed-in customer's own order.
4. Monitor last-success time, received/ready counts, pending cursor, quota indication, sync errors and queue backlog. For an outage use pause to retain the last catalog, resync for a new full pass, or disconnect to withdraw the shop and revoke credentials. Disable the shop widget separately if needed. For rollback, disconnect the pilot and restore the previous application builds. Preserve the additive database schema.

## Local checks, 25 November 2026

- PrestaShop 9.2.1, Persian, IRT, Tehran, with 3,228 public product records. Only 493 source pages have full detail. The other 2,735 have sitemap data and hidden prices. Catalog checks exercised pagination, a known ten-option product, zero quota and a quota of 4,000 in an isolated local QA organization.
- On product 37189, a positive-to-positive stock change produced no pending product event. Selling the last unit changed the matching option only. The semantic document hash remained stable, and the initial stock was restored.
- Signed-in widget identity validated through the MuChat verifier. Login and logout changed the session identity. On the 8.2 demo store, the invoice phone, guest email, both fields together and the owning identity each returned the known order. Incorrect guest details and a different customer did not. The recent-order result was capped at three.
- All 3,228 product records reached the ready state in the local vector pipeline. Exact variant and attribute filtering matched the available option at the converted IRR budget and excluded it one rial below the boundary.
- A second shop on the same installation in both 8.2.9 and 9.2.1 rejected the first shop’s key and kept its own unpublished product hidden. Its acknowledgment did not clear the first shop’s event, and the same customer ID could not read the first shop’s order.
- Native module installation, conditional acknowledgments, upgrade with a pending change and clean reinstall are covered by `tests/compatibility.sh`. The script creates and removes its own shop and database. The final ZIP also uploaded and installed successfully through the 9.2.1 back-office Module Manager. The matrix targets official 8.2.9 images with PHP 7.2/8.1 and 9.2.1 images with PHP 8.1/8.5.
- The mobile browser test selected the QA agent in the actual consent screen and returned to the connected back office. On a 390 px viewport it also checked the download link, connected-shop card, layout width and the widget on the real Persian product page. The dashboard session belongs to an isolated QA owner and is removed after the test. A second harness calls the consent route with a synthetic principal for quicker protocol tests.

### Performance

PrestaShop 8.2.9 / PHP 8.1 demo shop, 50 measured product saves and 50 native wire-payment order validations per mode after five warmups. Modes were interleaved in a repeatable shuffled order. Times are the p95 of the PHP operation in milliseconds.

| Operation | Module off | Connected | MuChat offline |
| --- | ---: | ---: | ---: |
| Save one product | 24.31 | 26.23 | 26.55 |
| Validate one order | 35.56 | 42.61 | 40.02 |

The local acceptance budget was an increase of at most the larger of 10 ms and 5% over baseline. This test measures server-side operations in the demo store. The `tests/benchmark.py` command creates test orders and changes demo stock and is scoped to the disposable `muchat-ps82` container.

### Reproduction

From the sandbox run `tests/compatibility.sh 8.2.9-7.2-apache` or pass another official matrix tag and an unused local port. With MuChat's local backend running and its local virtual environment active, run `tests/connect-local.py`, `tests/stock-local.py` `tests/identity-local.py` and `tests/dashboard-local.py` as Python scripts from the backend's working directory. These tests use local QA accounts only. The source for the shop module lives in `module/muchat`.
