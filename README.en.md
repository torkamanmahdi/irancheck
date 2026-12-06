<p align="center">
  <img src=".github/screenshots/banner-1544x500.png" alt="IranCheck" width="100%">
</p>

# IranCheck

**Is your website reachable from inside Iran? Is it filtered? Does it geo-block Iranian visitors?**

[فارسی](README.md) · [WordPress.org](https://wordpress.org/plugins/irancheck/) · [Latest release](https://github.com/torkamanmahdi/irancheck/releases/latest)

IranCheck is a WordPress plugin that checks whether a website or server is reachable from inside Iran and from the rest of the world, using the public [check-host.net](https://check-host.net) API. It compares six Iranian nodes (Tehran, Shiraz, Qom, on different operators) with nodes around the world to detect filtering and geo-blocking, monitors uptime, and sends alerts via Telegram, Bale and email.

## Features

- **Automatic verdicts**: *Reachable*, *Possible filtering*, *Blocks Iran* (403/451 sanction-style geo-blocking), *Blocks abroad*, *Slow*, *Partial*, *Down*, each with the reasons listed.
- **Check types**: HTTP, Ping, TCP, UDP, DNS and Traceroute.
- **Smart modes**: compare Iran and the world, "is it filtered in Iran?", "does it block Iranian visitors?", or pick nodes manually.
- **Monitoring**: every 1 to 1440 minutes, separate uptime for Iran and abroad, incidents with start, end and probable cause.
- **Alerts**: Telegram, Bale (ble.ir) and email; on state change or every failure, daily summary, quiet hours.
- **Public checker**: `[irancheck]` shortcode or block, per-IP hourly limit and a built-in arithmetic captcha.
- **Persian friendly**: RTL, Solar Hijri (Jalali) dates, Persian digits, IDN domains, bundled Vazirmatn font.
- **REST API** under `irancheck/v1`, authenticated with the `X-IranCheck-Key` header.

## Requirements

WordPress 6.2+ and PHP 8.1+.

## Installation

Install it from the WordPress plugin directory, upload `irancheck.zip` from the [latest release](https://github.com/torkamanmahdi/irancheck/releases/latest), or clone into `wp-content/plugins`:

```bash
git clone https://github.com/torkamanmahdi/irancheck.git
```

## Privacy

Data is only sent to check-host.net (and Telegram/Bale if enabled) when a check runs or an alert is sent. No data is sent to the plugin author. See the [Persian README](README.md#سرویسهای-خارجی-و-حریم-خصوصی) or [readme.txt](readme.txt) for details.

## License

[GPLv2 or later](LICENSE). Made by [Mahdi Torkaman](https://mahditorkaman.com). If IranCheck helps you, a ⭐ is appreciated.
