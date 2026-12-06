# ترجمه فارسی readme برای translate.wordpress.org

وردپرس readme را فقط به انگلیسی قبول می کند. متن فارسی را اینجا ثبت کنید:
https://translate.wordpress.org/projects/wp-plugins/irancheck/stable-readme/fa/default/

هر متن انگلیسی را در جستجوی همان صفحه پیدا کنید و ترجمه کنارش را بگذارید. کدها، لینک ها و تگ های HTML مثل `<strong>` و `<code>` را همان طور نگه دارید.

| English | فارسی |
|---|---|
| Iran Check - Website Access Checker for Iran and the World | ایران چک - بررسی دسترسی جهانی و داخلی سایت |
| Check if a site is reachable from inside Iran and from the world. Detects filtering and geo-blocking, monitors uptime and sends alerts. | بررسی دسترسی سایت از داخل ایران و خارج، تشخیص فیلتر و تحریم، مانیتورینگ و هشدار در تلگرام، بله، پیامک و ایمیل. |
| Iran Check shows whether your website or server opens from inside Iran and from abroad. Checks are run by the free check-host.net service. | ایران چک نشان می دهد سایت یا سرور شما از داخل ایران و از خارج باز می شود یا نه. بررسی ها با سرویس رایگان check-host.net انجام می شود. |
| Features | امکانات |
| Quick check: enter a domain, IP or URL and see results from nodes in Iran and abroad. | بررسی سریع: دامنه، IP یا آدرس را وارد کنید و نتیجه را از نودهای ایران و خارج ببینید. |
| Automatic verdict: shows filtering, geo-blocking, slowness and downtime in plain words. | تشخیص خودکار: فیلتر، تحریم، کندی و قطعی را به زبان ساده نشان می دهد. |
| Check types: HTTP, Ping, TCP, UDP, DNS and Traceroute. | انواع بررسی: HTTP، Ping، TCP، UDP، DNS و Traceroute. |
| Monitoring: automatic checks, daily uptime, incident history, SSL and domain expiry alerts. | مانیتورینگ: بررسی خودکار، آپتایم روزانه، ثبت رخدادها و هشدار انقضای SSL و دامنه. |
| Alerts: Telegram, Bale, SMS (Kavenegar and Melipayamak), email and webhook. | هشدار: تلگرام، بله، پیامک (کاوه نگار و ملی پیامک)، ایمیل و وب هوک. |
| Bot: ask for the status from Telegram or Bale with `/status`, `/check` and `/incidents`. | ربات: وضعیت را با دستورهای `/status`، `/check` و `/incidents` از تلگرام یا بله بپرسید. |
| Status page: with the `[irancheck_status]` shortcode. | صفحه وضعیت: با شورت کد `[irancheck_status]`. |
| Public checker: with the `[irancheck]` shortcode or the Iran Check block, with a rate limit and a built-in captcha. | ابزار عمومی: با شورت کد `[irancheck]` یا بلوک ایران چک، با محدودیت و کپچای داخلی. |
| Fully Persian: right-to-left layout, Jalali dates and the bundled Vazirmatn font. | کاملا فارسی: راست به چپ، تاریخ شمسی و فونت وزیرمتن همراه افزونه. |
| For developers: REST API and WP-CLI commands. | برای توسعه دهنده: REST API و دستورهای WP-CLI. |
| Shortcodes | شورت کدها |
| `scope` can be `both`, `iran` or `world`. | مقدار `scope` می تواند `both`، `iran` یا `world` باشد. |
| External services | سرویس های بیرونی |
| The plugin connects to these services only when a check runs or an alert is sent: | افزونه فقط هنگام بررسی یا فرستادن هشدار به این سرویس ها وصل می شود: |
| check-host.net: the address you check. | check-host.net: آدرسی که بررسی می کنید. |
| Telegram (`api.telegram.org`), only if you turn it on: the alert text. | تلگرام (`api.telegram.org`)، فقط اگر روشن کنید: متن هشدار. |
| Bale (`tapi.bale.ai`), only if you turn it on: the alert text. | بله (`tapi.bale.ai`)، فقط اگر روشن کنید: متن هشدار. |
| Kavenegar and Melipayamak, only if you turn them on: the alert text and recipient numbers. | کاوه نگار و ملی پیامک، فقط اگر روشن کنید: متن هشدار و شماره گیرنده. |
| Your webhook, only if you turn it on: the alert as JSON. | وب هوک شما، فقط اگر روشن کنید: هشدار به صورت JSON. |
| rdap.org and whois.nic.ir: the monitored domain name, once a day, to read its expiry date. | rdap.org و whois.nic.ir: نام دامنه مانیتور، روزی یک بار برای تاریخ انقضا. |
| The monitored site: once a day, to read its SSL certificate expiry date. | سایت مانیتورشده: روزی یک بار برای خواندن تاریخ انقضای گواهی SSL. |
| Emails are sent with WordPress' own `wp_mail()`. No data is sent to the plugin author. | ایمیل ها با `wp_mail()` خود وردپرس فرستاده می شوند. هیچ داده ای برای سازنده افزونه فرستاده نمی شود. |
| Custom themes and plugins | قالب و افزونه اختصاصی |
| See custom WordPress themes and plugins at WPKala (wpkala.com). | قالب ها و افزونه های اختصاصی وردپرس را در وردپرس کالا (wpkala.com) ببینید. |
| Credits | اعتبار |
| Vazirmatn font by Saber Rastikerdar, under the SIL Open Font License 1.1 (`assets/fonts/OFL.txt`). | فونت وزیرمتن از صابر راستی کردار، با مجوز SIL Open Font License 1.1 (`assets/fonts/OFL.txt`). |
| Install and activate the plugin. | افزونه را نصب و فعال کنید. |
| Set up alerts in Iran Check → Settings. | در ایران چک ← تنظیمات هشدارها را تنظیم کنید. |
| Run your first check in Iran Check → Overview. | در ایران چک ← نمای کلی اولین بررسی را انجام دهید. |
| For exact monitor timing, use a system cron instead of WP-Cron. The command is shown in Settings → Advanced. | برای زمان بندی دقیق مانیتورها، کرون سیستم را به جای WP-Cron بگذارید. دستور آن در تنظیمات ← پیشرفته هست. |
| Do I need an API key? | کلید API لازم است؟ |
| No. The plugin uses the free check-host.net API. | نه. افزونه از API رایگان check-host.net استفاده می کند. |
| How does it tell filtering from downtime? | فیلتر را از قطعی چطور جدا می کند؟ |
| If nodes in Iran get no answer but nodes abroad do, it is probably filtering. If none get an answer, the server is down. A 403 or 451 error means the server or its CDN blocks that side. | اگر نودهای ایران جواب نگیرند ولی نودهای خارج بگیرند، احتمالا فیلتر است. اگر هیچ کدام جواب نگیرند، سرور قطع است. خطای 403 یا 451 یعنی سرور یا CDN آن طرف را بسته است. |
| Can visitors use it too? | بازدیدکننده ها هم می توانند استفاده کنند؟ |
| Yes. Turn on the public checker in Settings and put the shortcode or block on a page. | بله. ابزار عمومی را در تنظیمات روشن کنید و شورت کد یا بلوک را در صفحه بگذارید. |
| Can I remove the "Themes & plugins" menu link? | لینک «قالب و افزونه اختصاصی» را می شود از منو برداشت؟ |
| Yes, with this code: | بله، با این کد: |
| Overview: quick check, monitors and recent checks. | نمای کلی: بررسی سریع، مانیتورها و بررسی های اخیر. |
| Check result: Iran and abroad side by side. | نتیجه بررسی: ایران و خارج کنار هم. |
| Monitors with 30-day uptime. | مانیتورها با آپتایم ۳۰ روزه. |
| Monitor page: response time chart, SSL and domain expiry, incidents. | صفحه مانیتور: نمودار زمان پاسخ، انقضای SSL و دامنه و رخدادها. |
| Alerts: Telegram, Bale, SMS, email and webhook. | هشدارها: تلگرام، بله، پیامک، ایمیل و وب هوک. |
| Public checker and status page on the site. | ابزار عمومی و صفحه وضعیت در سایت. |
