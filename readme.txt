=== Iran Check - Website Access Checker for Iran and the World ===
Contributors: mihancyber
Tags: iran, ping, uptime, persian, farsi
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check if a site is reachable from inside Iran and from the world. Detects filtering and geo-blocking, monitors uptime and sends alerts.

== Description ==

Iran Check shows whether your website or server opens from inside Iran and from abroad. Checks are run by the free check-host.net service.

= Features =

* **Quick check:** enter a domain, IP or URL and see results from nodes in Iran and abroad.
* **Automatic verdict:** shows filtering, geo-blocking, slowness and downtime in plain words.
* **Check types:** HTTP, Ping, TCP, UDP, DNS and Traceroute.
* **Monitoring:** automatic checks, daily uptime, incident history, SSL and domain expiry alerts.
* **Alerts:** Telegram, Bale, SMS (Kavenegar and Melipayamak), email and webhook.
* **Bot:** ask for the status from Telegram or Bale with `/status`, `/check` and `/incidents`.
* **Status page:** with the `[irancheck_status]` shortcode.
* **Public checker:** with the `[irancheck]` shortcode or the Iran Check block, with a rate limit and a built-in captcha.
* **Fully Persian:** right-to-left layout, Jalali dates and the bundled Vazirmatn font.
* **For developers:** REST API and WP-CLI commands.

= Shortcodes =

`[irancheck types="http,ping" scope="both"]`

`scope` can be `both`, `iran` or `world`.

`[irancheck_status ids="1,2" days="30"]`

= External services =

The plugin connects to these services only when a check runs or an alert is sent:

* **check-host.net:** the address you check. [About](https://check-host.net/about) · [API](https://check-host.net/about/api)
* **Telegram** (`api.telegram.org`), only if you turn it on: the alert text. [Terms](https://telegram.org/tos) · [Privacy](https://telegram.org/privacy)
* **Bale** (`tapi.bale.ai`), only if you turn it on: the alert text. [Terms](https://ble.ir/terms) · [Privacy](https://ble.ir/privacy)
* **Kavenegar** (`api.kavenegar.com`) and **Melipayamak** (`rest.payamak-panel.com`), only if you turn them on: the alert text and recipient numbers.
* **Your webhook**, only if you turn it on: the alert as JSON.
* **rdap.org** and **whois.nic.ir:** the monitored domain name, once a day, to read its expiry date.
* **The monitored site:** once a day, to read its SSL certificate expiry date.

Emails are sent with WordPress' own `wp_mail()`. No data is sent to the plugin author.

= Custom themes and plugins =

See custom WordPress themes and plugins at [WPKala (wpkala.com)](https://wpkala.com).

= Credits =

Vazirmatn font by Saber Rastikerdar, under the SIL Open Font License 1.1 (`assets/fonts/OFL.txt`).

== Installation ==

1. Install and activate the plugin.
2. Set up alerts in **Iran Check → Settings**.
3. Run your first check in **Iran Check → Overview**.

For exact monitor timing, use a system cron instead of WP-Cron. The command is shown in **Settings → Advanced**.

== Frequently Asked Questions ==

= Do I need an API key? =

No. The plugin uses the free check-host.net API.

= How does it tell filtering from downtime? =

If nodes in Iran get no answer but nodes abroad do, it is probably filtering. If none get an answer, the server is down. A 403 or 451 error means the server or its CDN blocks that side.

= Can visitors use it too? =

Yes. Turn on the public checker in Settings and put the shortcode or block on a page.

= Can I remove the "Themes & plugins" menu link? =

Yes, with this code: `add_filter( 'irancheck_show_shop_link', '__return_false' );`

== Screenshots ==

1. Overview: quick check, monitors and recent checks.
2. Check result: Iran and abroad side by side.
3. Monitors with 30-day uptime.
4. Monitor page: response time chart, SSL and domain expiry, incidents.
5. Alerts: Telegram, Bale, SMS, email and webhook.
6. Public checker and status page on the site.

== Changelog ==

= 1.1.1 =
* New: "Themes & plugins" link to WPKala in the Iran Check menu.

= 1.1.0 =
* New: Telegram and Bale bot, SMS and webhook alerts.
* New: SSL and domain expiry alerts, maintenance windows.
* New: status page, response time chart, dashboard widget and WP-CLI.
* New: confirmed filtering detection and results per operator.
* New: Persian translation and Vazirmatn font.
* Improved: simpler admin screens, and a few bug fixes.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.1.1 =
Everything in 1.1.0 plus the WPKala link. The database is upgraded automatically.
