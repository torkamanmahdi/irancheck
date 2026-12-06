=== ایران چک | Iran Check | بررسی دسترسی جهانی و داخلی سایت ===
Contributors: mihancyber
Tags: iran, ping, uptime, persian, farsi
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

ببینید سایت شما از داخل ایران و خارج باز می شود یا نه. تشخیص فیلتر و تحریم، مانیتورینگ و هشدار.

== Description ==

ایران چک نشان می دهد سایت شما از داخل ایران و از خارج باز می شود یا نه، و اگر نه، دلیلش فیلتر است، تحریم یا قطعی سرور.

* **بررسی سریع** از نودهای ایران و خارج: HTTP، Ping، TCP، UDP، DNS و Traceroute
* **مانیتورینگ** خودکار با آپتایم روزانه و هشدار انقضای SSL و دامنه
* **هشدار** در تلگرام، بله، پیامک، ایمیل و وب هوک
* **صفحه وضعیت** و **ابزار عمومی** برای بازدیدکننده ها با شورت کد `[irancheck_status]` و `[irancheck]`
* **کاملا فارسی** با تاریخ شمسی و فونت وزیرمتن

= قالب و افزونه اختصاصی =

قالب و افزونه اختصاصی برای سایت خود می خواهید؟ در **[وردپرس کالا (wpkala.com)](https://wpkala.com)** قالب ها و افزونه های حرفه ای وردپرس را ببینید یا سفارش طراحی اختصاصی بدهید.

= In English =

Iran Check shows whether your website is reachable from inside Iran and from the rest of the world, using the free check-host.net service. It detects filtering and geo-blocking, monitors uptime, and sends alerts via Telegram, Bale, SMS, email and webhook. Custom WordPress themes and plugins: [wpkala.com](https://wpkala.com).

= سرویس های بیرونی =

افزونه فقط هنگام بررسی یا فرستادن هشدار به این سرویس ها وصل می شود. هیچ داده ای برای سازنده افزونه فرستاده نمی شود.

* [check-host.net](https://check-host.net/about): آدرسی که بررسی می کنید.
* تلگرام (`api.telegram.org`) و بله (`tapi.bale.ai`): متن هشدار، اگر روشن کنید. [قوانین تلگرام](https://telegram.org/tos) · [حریم خصوصی تلگرام](https://telegram.org/privacy) · [قوانین بله](https://ble.ir/terms) · [حریم خصوصی بله](https://ble.ir/privacy)
* کاوه نگار (`api.kavenegar.com`) و ملی پیامک (`rest.payamak-panel.com`): متن هشدار و شماره گیرنده، اگر روشن کنید.
* وب هوک شما: هشدار به صورت JSON، اگر روشن کنید.
* rdap.org و whois.nic.ir، و خود سایت مانیتورشده: روزی یک بار برای تاریخ انقضای دامنه و SSL.

فونت وزیرمتن از صابر راستی کردار، با مجوز SIL Open Font License 1.1.

== Installation ==

1. افزونه را نصب و فعال کنید.
2. در **ایران چک ← تنظیمات** هشدارها را تنظیم کنید.
3. در **ایران چک ← نمای کلی** اولین بررسی را انجام دهید.

== Frequently Asked Questions ==

= کلید API لازم است؟ =

نه. بررسی ها با سرویس رایگان check-host.net انجام می شود.

= فیلتر را از قطعی چطور جدا می کند؟ =

اگر نودهای ایران جواب نگیرند ولی نودهای خارج بگیرند، احتمالا فیلتر است. اگر هیچ کدام جواب نگیرند، سرور قطع است.

= لینک «قالب و افزونه اختصاصی» را می شود از منو برداشت؟ =

بله: `add_filter( 'irancheck_show_shop_link', '__return_false' );`

== Screenshots ==

1. نمای کلی: بررسی سریع و مانیتورها.
2. نتیجه بررسی: ایران و خارج کنار هم.
3. مانیتورها با آپتایم ۳۰ روزه.
4. صفحه مانیتور: نمودار زمان پاسخ و رخدادها.
5. تنظیمات هشدار.
6. ابزار عمومی و صفحه وضعیت در سایت.

== Changelog ==

= 1.1.1 =
* لینک «قالب و افزونه اختصاصی» به وردپرس کالا در منوی افزونه.

= 1.1.0 =
* ربات تلگرام و بله، هشدار پیامکی و وب هوک، هشدار انقضای SSL و دامنه.
* صفحه وضعیت، نمودار زمان پاسخ، ترجمه فارسی و فونت وزیرمتن.

= 1.0.0 =
* نسخه اول.

== Upgrade Notice ==

= 1.1.1 =
همه امکانات 1.1.0 به اضافه لینک وردپرس کالا.
