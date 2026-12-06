=== IranCheck ===
Contributors: mihancyber
Tags: iran, uptime, monitoring, ping, filtering
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check whether a site or server is reachable from inside Iran and from the world. Detects filtering and geo-blocking, monitors uptime, sends alerts.

== Description ==

IranCheck brings the power of check-host.net into your WordPress dashboard, built for Iranian site owners.

**One address, two views.** Enter a domain, IP or URL and see within seconds how it answers from six nodes inside Iran (Tehran, Shiraz, Qom, on different operators) and from nodes around the world.

**Automatic verdicts.** Instead of raw numbers you get an explanation:

* *Reachable* – every node got a valid answer.
* *Possible filtering* – Iranian nodes time out or get reset while foreign nodes answer normally.
* *Blocks Iran* – Iranian nodes receive 403/451 while foreign nodes get 200 (sanction-style geo-blocking).
* *Blocks abroad* – foreign nodes are denied while Iranian nodes are fine.
* *Slow*, *Partial*, *Down* – with the reasons listed.

**Check types:** HTTP, Ping, TCP, UDP, DNS and Traceroute.

**Smart modes:** Iran and abroad, Iran only, sanction check, or custom nodes.

**Filtering signature.** Answers from the national filtering server (10.10.34.x) are marked as confirmed filtering, and failures are grouped by Iranian operator (MCI, Irancell, TCI, Shatel, …).

**Monitoring.** Turn any check into a monitor that runs every 1 to 1440 minutes. Uptime and response time are kept per day for Iran and for abroad, every status change is recorded as an incident, and SSL certificate and domain expiry are watched (for .ir domains only when IRNIC shows the date; most hide it). Maintenance windows mute alerts.

**Alerts** via Telegram, Bale (ble.ir), SMS (Kavenegar, Melipayamak), email and webhook. Alert on state changes or on every failure, get a daily summary, and keep quiet hours.

**Telegram and Bale bot.** Ask the bot `/status`, `/check example.ir` or `/incidents` from your phone. Only allowed chats get answers.

**Status page.** Show chosen monitors on your site with `[irancheck_status]`.

**Public checker.** Offer the tool to your visitors with the `[irancheck]` shortcode or the IranCheck block. Protected by a per-IP hourly limit and a built-in arithmetic captcha that needs no external service.

**Persian friendly.** Persian translation included, RTL layouts, Solar Hijri (Jalali) dates and Persian digits, Persian (IDN) domains. The Vazirmatn font is bundled with the plugin, so no font is loaded from Google or any other server.

**REST API.** Every function is available under `irancheck/v1` for your own tools, authenticated with an API key. WP-CLI: `wp irancheck check|monitors|run|maintenance`.

= Shortcode =

`[irancheck types="http,ping" scope="both" title="Is your site reachable from Iran?"]`

* `types` – any of `http,ping,tcp,dns`.
* `scope` – `both`, `iran` or `world`.

`[irancheck_status ids="1,2" days="30" title="Status"]`

* `ids` – monitor IDs; empty shows every monitor marked “Show on the status page”.

= External services =

This plugin relies on third-party services. Data is only sent when you (or your visitors, if the public checker is enabled) run a check or when an alert is sent.

* **check-host.net** – every check is performed by the public check-host.net API. The target host name or URL you enter is sent to `check-host.net`, and the results are fetched from it. The node list is also fetched from there. The service does not publish separate terms or privacy pages; see [About](https://check-host.net/about), [FAQ](https://check-host.net/about/faq) and [API documentation](https://check-host.net/about/api).
* **Telegram Bot API** (`api.telegram.org`) – only when you enable Telegram alerts; the alert text is sent to the chat you configured. With bot commands on, the plugin registers a webhook on your site and replies to allowed chats. [Terms](https://telegram.org/tos) · [Privacy](https://telegram.org/privacy)
* **Bale Bot API** (`tapi.bale.ai`) – only when you enable Bale alerts; the alert text is sent to the chat you configured. With bot commands on, the plugin registers a webhook on your site and replies to allowed chats. [Terms](https://ble.ir/terms) · [Privacy](https://ble.ir/privacy)
* **SMS: Kavenegar** (`api.kavenegar.com`) – only when you enable SMS alerts with this provider; the alert text and recipient numbers are sent. [kavenegar.com](https://kavenegar.com/)
* **SMS: Melipayamak** (`rest.payamak-panel.com`) – only when you enable SMS alerts with this provider; the alert text and recipient numbers are sent. [melipayamak.com](https://www.melipayamak.com/)
* **Your webhook** – only when you enable it; alerts are posted as JSON to the URL you set.
* **RDAP (`rdap.org`) and WHOIS (`whois.nic.ir`)** – once a day for HTTP/TCP monitors, the monitored domain name is sent to look up its expiry date. [rdap.org](https://about.rdap.org/) · [IRNIC](https://www.nic.ir/)
* **Your monitored site** – once a day the plugin opens a TLS connection to the monitored host to read its certificate expiry date.
* **Email** – sent through WordPress' own `wp_mail()`; no third-party service is contacted by this plugin.

No data is sent to the plugin author.

= Credits =

Vazirmatn font by Saber Rastikerdar, licensed under the SIL Open Font License 1.1 (`assets/fonts/OFL.txt`).

== Installation ==

1. Upload the `irancheck` folder to `/wp-content/plugins/` or install it from the plugin directory.
2. Activate the plugin.
3. Open **IranCheck → Settings** to configure alerts, then run your first check from **IranCheck → Overview**.

For precise monitor intervals, disable WP-Cron in `wp-config.php` (`define( 'DISABLE_WP_CRON', true );`) and call `wp-cron.php` every minute from your system cron. The exact command is shown under **Settings → Advanced**.

== Frequently Asked Questions ==

= Do I need an API key for check-host.net? =

No. The plugin uses the free public API. An hourly quota (configurable) protects you from overusing it.

= How does the plugin tell filtering from downtime? =

It compares the same check from Iranian and foreign nodes. If Iranian nodes time out while foreign nodes succeed, filtering is likely. If both fail, the server is down. If one side receives 403/451, the server (or its CDN) is blocking that side.

= Can visitors check their own sites on my website? =

Yes. Enable the public checker in Settings and use the shortcode or block. Visitors are limited per IP and must answer a simple arithmetic question. Private network addresses cannot be checked from the public tool.

= Does it work with a Persian WordPress? =

Yes. With the site language set to Persian the plugin switches to Persian text, Jalali dates and Persian digits. You can also force the calendar and digits in Settings.

== Screenshots ==

1. Overview: quick check, monitors and recent checks.
2. Check result: Iran and abroad side by side, with every node.
3. Monitors with 30-day uptime and incidents.
4. Monitor page: latency chart, SSL and domain expiry, incidents.
5. Alerts: Telegram, Bale, SMS, email and webhook, with bot commands.
6. Public checker and status page on the site.

== Changelog ==

= 1.1.1 =
* New: "Themes & plugins" link to wpkala.com in the IranCheck menu (opens in a new tab; hide it with the `irancheck_show_shop_link` filter).

= 1.1.0 =
* New: Telegram and Bale bot commands (/status, /check, /incidents).
* New: SMS (Kavenegar, Melipayamak) and webhook alerts; alert on status changes and partial outages.
* New: SSL and domain expiry alerts, maintenance windows, recovery threshold.
* New: status page shortcode, latency chart, dashboard widget, WP-CLI commands.
* New: confirmed-filtering detection (10.10.34.x) and per-operator results.
* New: bundled Persian translation and Vazirmatn font.
* Improved: simpler admin screens with fewer pages and shorter texts.
* Improved: monitors no longer use the manual hourly quota; cron work is split across ticks; daily stats survive history cleanup.
* Improved: visitor IP behind Cloudflare/Arvan, honeypot, stateless captcha, anonymized IPs, reuse of recent public results.
* Fixed: history cleanup stopping at 500 rows; days grouped in UTC instead of site time.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.1.1 =
Includes everything in 1.1.0: bot commands, SMS and webhook alerts, expiry alerts, status page and a simpler admin. Database is upgraded automatically.

= 1.1.0 =
Bot commands, SMS and webhook alerts, expiry alerts, status page and a simpler admin. Database is upgraded automatically.

= 1.0.0 =
Initial release.
