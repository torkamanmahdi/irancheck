# راهنمای مشارکت

ممنون که می‌خواهید در بهتر شدن ایران‌چک کمک کنید! 🙏

## گزارش باگ

1. اول [Issueهای موجود](https://github.com/torkamanmahdi/irancheck/issues) را بگردید که تکراری نباشد.
2. از [فرم گزارش باگ](https://github.com/torkamanmahdi/irancheck/issues/new?template=bug_report.yml) استفاده کنید و نسخه وردپرس، PHP و افزونه را بنویسید.
3. اگر مشکل در تشخیص وضعیت است (مثلا «فیلتر» نشان می‌دهد ولی نیست)، نوع بررسی و خروجی نودها را هم بفرستید.

> ⚠️ مشکلات امنیتی را در Issue عمومی ننویسید. [سیاست امنیتی](SECURITY.md) را ببینید.

## ارسال Pull Request

1. ریپو را Fork کنید و یک شاخه با نام گویا بسازید، مثلا `fix/telegram-timeout` یا `feature/discord-alerts`.
2. تغییرات را کوچک و متمرکز نگه دارید؛ هر PR یک موضوع.
3. پیش از ارسال، سینتکس PHP را بررسی کنید:
   ```bash
   find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l
   ```
4. اگر رفتار یا تنظیمی عوض شده، `README.md`، `readme.txt` و `CHANGELOG.md` را هم به‌روز کنید.

## قواعد کدنویسی

- پیروی از [استانداردهای کدنویسی وردپرس](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/) (تب برای تورفتگی، فاصله داخل پرانتزها).
- حداقل نسخه‌ها: **PHP 8.1** و **وردپرس 6.2**.
- همه کلاس‌ها در فضای نام `IranCheck\` و فایل‌ها با الگوی `includes/<زیرپوشه>/class-<نام>.php`.
- همه متن‌های رابط کاربری باید قابل ترجمه باشند و text domain آن‌ها `irancheck` باشد: `__( 'Text', 'irancheck' )`.
- رشته‌های منبع به انگلیسی نوشته می‌شوند؛ ترجمه فارسی از طریق [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/irancheck/) انجام می‌شود.
- ورودی‌ها را sanitize و خروجی‌ها را escape کنید و برای فرم‌ها و درخواست‌ها از nonce و بررسی دسترسی استفاده کنید.

## پیام کامیت

کوتاه و گویا، ترجیحا به انگلیسی و با پیشوند [Conventional Commits](https://www.conventionalcommits.org/):

```text
fix: handle Bale API timeout
feat: add Discord alert channel
docs: update shortcode examples
```

## انتشار نسخه (ویژه نگه‌دارنده)

1. نسخه را در `irancheck.php` (هدر و `IRANCHECK_VERSION`)، `readme.txt` (`Stable tag`) و `blocks/checker/block.json` به‌روز کنید.
2. `CHANGELOG.md` را تکمیل کنید.
3. تگ بزنید و push کنید: `git tag v1.0.1 && git push origin v1.0.1`.
   GitHub Actions به‌طور خودکار فایل `irancheck.zip` را می‌سازد و Release را منتشر می‌کند.
   همزمان workflow «WordPress.org» نسخه را در مخزن SVN وردپرس (`trunk`، `tags/<نسخه>` و تصاویر `.github/screenshots`) منتشر می‌کند.

برای انتشار در وردپرس، یک بار در Settings ← Secrets and variables ← Actions دو secret بسازید:

- `SVN_USERNAME`: نام کاربری wordpress.org (`mihancyber`)
- `SVN_PASSWORD`: رمز SVN که در پروفایل wordpress.org بخش Account & Security ساخته می‌شود (رمز ورود معمولی کار نمی‌کند)

برای انتشار تگی که از قبل وجود دارد: Actions ← WordPress.org ← Run workflow و در «Use workflow from» تگ را انتخاب کنید.

تغییر فقط در `readme.txt` یا تصاویر `.github/screenshots` نسخه جدید لازم ندارد: با push به `main`، workflow «WordPress.org readme» فقط همین‌ها را در وردپرس به‌روز می‌کند.

`readme.txt` باید انگلیسی باشد (قانون وردپرس). ترجمه فارسی آن در `.github/readme-fa.md` است و در translate.wordpress.org ثبت می شود.
