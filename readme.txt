=== IranCheck ===
Contributors: mihancyber
Tags: iran, uptime, monitoring, ping, filtering
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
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

**Smart modes:** “Compare Iran and the world”, “Is it filtered in Iran?”, “Does it block Iranian visitors?”, or pick nodes manually.

**Monitoring.** Turn any check into a monitor that runs every 1 to 1440 minutes. Uptime is tracked separately for Iran and for abroad, and every status change is recorded as an incident with its start, end and probable cause.

**Alerts** via Telegram, Bale (ble.ir) and email. Alert only on state changes or on every failure, get a daily summary, and keep quiet hours.

**Public checker.** Offer the tool to your visitors with the `[irancheck]` shortcode or the IranCheck block. Protected by a per-IP hourly limit and a built-in arithmetic captcha that needs no external service.

**Persian friendly.** Translation-ready (Persian translation via translate.wordpress.org), RTL layouts, Solar Hijri (Jalali) dates and Persian digits, Persian (IDN) domains.

**REST API.** Every function is available under `irancheck/v1` for your own tools, authenticated with an API key.

= Shortcode =

`[irancheck types="http,ping" scope="both" title="Is your site reachable from Iran?"]`

* `types` – any of `http,ping,tcp,dns`.
* `scope` – `both`, `iran` or `world`.

= External services =

This plugin relies on third-party services. Data is only sent when you (or your visitors, if the public checker is enabled) run a check or when an alert is sent.

* **check-host.net** – every check is performed by the public check-host.net API. The target host name or URL you enter is sent to `check-host.net`, and the results are fetched from it. The node list is also fetched from there. The service does not publish separate terms or privacy pages; see [About](https://check-host.net/about), [FAQ](https://check-host.net/about/faq) and [API documentation](https://check-host.net/about/api).
* **Telegram Bot API** (`api.telegram.org`) – only when you enable Telegram alerts; the alert text is sent to the chat you configured. [Terms](https://telegram.org/tos) · [Privacy](https://telegram.org/privacy)
* **Bale Bot API** (`tapi.bale.ai`) – only when you enable Bale alerts; the alert text is sent to the chat you configured. [Terms](https://ble.ir/terms) · [Privacy](https://ble.ir/privacy)
* **Email** – sent through WordPress' own `wp_mail()`; no third-party service is contacted by this plugin.

No data is sent to the plugin author.

== Installation ==

1. Upload the `irancheck` folder to `/wp-content/plugins/` or install it from the plugin directory.
2. Activate the plugin.
3. Open **IranCheck → Settings** to configure alerts, then run your first check from **IranCheck → New check**.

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

1. Dashboard with the Iran / world matrix.
2. New check with smart modes and node selection.
3. Live results with verdict and per-node details.
4. Monitors with 30-day uptime and incidents.
5. Settings and alert channels.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
