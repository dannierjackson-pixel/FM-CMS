# FM Client Ad Server – Setup Guide

Single-site ad server for Family Market CMS. Advertisers register, submit ads for review, top up a wallet via Stripe, and the site owner serves approved ads in zone iframes.

## Quick start

1. **Edit `ads-config.php`**
   - Set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` (or use `ads-config.local.php` / environment values).
   - Set `ADS_BASE_PATH` (e.g. `/FM-CMS/ad-system`) and `ADS_SITE_ORIGIN` (e.g. `https://yoursite.com`). `ADS_SITE_ORIGIN` is needed for email links and Stripe redirects.
2. **Create an empty MySQL/MariaDB database** that matches `DB_NAME`.
3. **Open `/ad-system/install.php`** in the browser.
   - Fresh install: it creates the tables and the first admin account.
   - Existing install: sign in as admin first. The same page becomes the **database updater** and keeps all existing data.
   - You can also run `update-adserver.sql` in phpMyAdmin on an older install.
4. Sign in at `login.php`. Advertisers use `register.php`. A new advertiser account is created with the `advertiser` role.
5. **Serve ads** with an iframe:

   ```html
   <iframe src="/FM-CMS/ad-system/serve-ad.php?zone=sidebar"
           title="Advertisement"
           loading="lazy"
           style="border:0;width:300px;height:250px;"></iframe>
   ```

   Zones: `main`, `mobile`, `articles`, `sidebar`, `video` (change in `ADS_ZONES`).

## Database and upgrades

- Fresh schema: `schema.sql`.
- Upgrade older installs: `update-adserver.sql` or `install.php` -> **Update database**.
- The updater creates missing tables and adds missing columns, including `target_states`, `weekly_summary_enabled`, `password_resets` and `ad_admin_audit`.
- After an update, open **Admin > Health** (`admin-health.php`) and check that every check says OK.

## Payments (Stripe Checkout and automatic top-up)

No card data is stored on your server. Advertisers choose a preset amount on `top-up.php` and pay on Stripe's hosted page. The webhook credits `wallet_transactions`.

1. Create a Stripe account and get keys from the Dashboard -> Developers -> API keys.
2. Put keys in `ads-config.local.php` or the environment:
   - `FM_ADS_STRIPE_SECRET` (`sk_test_...` or live key)
   - `FM_ADS_STRIPE_WEBHOOK_SECRET` (from the webhook endpoint below)
   - `FM_ADS_STRIPE_PUBLISHABLE` (optional, reserved)
3. In Stripe Dashboard -> Developers -> Webhooks -> Add endpoint:
   - URL: `https://yoursite.com/ad-system/stripe-webhook.php`
   - Events: `checkout.session.completed` and `payment_intent.succeeded`
   - Copy the signing secret into `FM_ADS_STRIPE_WEBHOOK_SECRET`.
   - `checkout.session.completed` credits wallet top-ups and saves cards for automatic top-up.
   - `payment_intent.succeeded` completes an automatic top-up credit if the cron request is interrupted or Stripe retries.
4. Confirm `ADS_SITE_ORIGIN` matches your real HTTPS origin.
5. Advertiser flow: Dashboard -> **Add funds** -> choose amount -> Stripe -> return to `top-up-success.php`.

Preset amounts are in `ADS_TOPUP_PRESETS_CENTS` (default $10, $25, $50, $100).

Stripe can deliver the same webhook event more than once. Duplicate deliveries are safe. The webhook checks the checkout status and the automatic top-up status inside a locked database transaction. Wallet credits use the Stripe Checkout session ID or PaymentIntent ID as a unique reference. A duplicate delivery returns HTTP 200 and does not add a second wallet credit.

Until Stripe keys are set, `top-up.php` shows a clear "not configured" message and does not break the rest of the app.

## Other sites, WordPress folders and subdomains

You can install FM CMS in a folder inside another site (for example `/fm-cms/` inside a WordPress site) or on a subdomain (for example `https://ads.example.com/`). Set `ADS_BASE_PATH` and `ADS_SITE_ORIGIN` to the public address of that install. For a folder install use `ADS_BASE_PATH=/fm-cms/ad-system` and `ADS_SITE_ORIGIN=https://example.com`; for a subdomain install use `ADS_BASE_PATH=/ad-system` and `ADS_SITE_ORIGIN=https://ads.example.com`.

Other sites you own can use absolute zone iframe URLs such as `https://example.com/fm-cms/ad-system/serve-ad.php?zone=sidebar`. For a video ad over a video on another site, put `data-video-ad-src` on the wrapper around the video, load `assets/js/video-overlay.js` from your FM CMS address, and allow framing and scripts from your FM CMS address if that site has a security policy. See the main `README.txt` for both embed snippets and WordPress notes.

Cross-site iframes may lose session cookies, so daily impression caps and click dedupe may not hold on other sites. All sites share the same zone ads, and reports do not split results by site.

## Account security

- **Login limits:** 10 failed or successful sign-in attempts per IP per 15 minutes, and 5 per account email per 15 minutes. A correct sign-in clears both counters. Limits are stored in the system temp folder (`fmcms-ads-throttle.json`).
- **Sign-up limit:** 5 new accounts per IP per hour.
- **Password reset:** `login.php` -> **Forgot password** (`forgot-password.php`). The server emails a one-time link that expires in 1 hour. Request limits: 5 per IP per hour and 3 per email per hour. The page always shows the same reply, so it does not reveal if an account exists.
- Reset links use `reset-password.php?token=...`. A used or expired link is rejected.

## Cron, health checks and alerts

Run `php ad-system/cron.php` every 5 minutes (Windows Task Scheduler, XAMPP Cron Runner, or a host cron job). Without command line access, set `ADS_CRON_KEY` (or `FM_ADS_CRON_KEY`) and open `/ad-system/cron.php?key=YOUR_KEY` on a schedule.

- Each cron run records the time, status (`ok` or `error`), error text and counts in the system temp folder (`fmcms-ads-cron-status.json`).
- If the cron reports an error or has not run for more than 15 minutes, admin views and the health page send one alert email per 6 hours to the admin address.
- **Admin > Health** (`admin-health.php`) shows:
  - database connection and required tables
  - `target_states` database column check
  - last cron time, status and error
  - uploads folder and temp folder write access
  - admin email recipients
  - a **Send test email** button
- Admin email addresses come from `ADS_ADMIN_EMAIL`, or from active admin accounts when that value is empty.

## Admin billing tools

Open **Admin > Billing** (`admin-billing.php`):

- **Wallet adjustment or refund:** choose an advertiser, type (`adjustment` or `refund`), add or remove funds, amount and note. A refund can only add funds. A deduction cannot take the balance below zero. Each change writes a `wallet_transactions` row, a receipt and an audit log entry.
- **Receipts:** each top-up, refund or adjustment has a printable receipt at `receipt.php?id=...`. Advertisers see their own receipts on **My account** (`account.php`). Admins can open any receipt.
- **Failed automatic top-ups:** shows failed or `requires_action` attempts from `auto_reload_log`. **Retry on next cron** clears the 1-hour cooldown for that attempt so the next cron run tries the saved card again. Check that the advertiser has automatic top-up on and a saved card.

## Destination URL safety

- Ads must use a public `http` or `https` URL.
- The server blocks local and private network hosts: `localhost`, `*.local`, `*.internal`, `*.home.arpa`, loopback, private ranges (10.x, 172.16-31.x, 192.168.x), link-local / metadata addresses (169.254.x), and IPv6 loopback/private addresses. URLs with a user name or password are rejected.
- Plain `http`, URL shorteners and direct IP addresses show warnings.
- **Review ads** and the ad page show a review checklist: destination link, link warnings, media file, video length and alt text.
- The checkout/serve redirect also checks the destination URL before redirecting.

## Admin audit log

Open **Admin > Audit log** (`admin-audit.php`). It shows the last 250 admin actions: ad approve/reject, ad delete, advertiser suspend/activate, price changes, wallet adjustments/refunds, automatic top-up retries, test email and database upgrades. The log stores the admin user, action, details and time.

## Advertiser reports and weekly summaries

- **Reports** (`reports.php`) gives advertisers a date range (last 7, 30 or 90 days), totals, a per-zone breakdown, spend per ad, budget left, and a budget pacing guide based on the remaining total budget and end date.
- **Weekly summary email:** every Monday the cron sends active advertisers a summary of the last 7 days. Advertisers can turn this off in **My account > Update details** with the checkbox **Send me a weekly performance summary email**. The setting is stored in `users.weekly_summary_enabled` (default on).

## Security

- Keep real secrets only in `ads-config.local.php` or environment variables. Never commit them.
- The installer needs no login only when there are no users yet. After the first admin exists, it requires an admin sign-in.
- Keep `uploads/.htaccess` and `ad-system/uploads/.htaccess`.
- Prefer HTTPS (session cookie `secure` flag follows HTTPS).
- Use the CMS **Admin > Password** page for the CMS admin password, and **My account** or **Forgot password** for ad server accounts.
- CMS security headers in `.htaccess`: `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, and HSTS on HTTPS. Cross-site ad iframes are not blocked by `X-Frame-Options`.
- Media uploads allow only JPG, PNG, GIF and WebP. SVG uploads are disabled in the CMS logo setting and media library to prevent script injection.

## Automated checks

Run locally:

```bash
php tests/run-tests.php
```

The test file covers money formatting and parsing, budget limits, end dates, state/region targeting, destination URL safety and warnings, rate limit buckets, the ad review checklist, SQL file execution, ad rate selection and password reset input checks. GitHub Actions runs `php -l` on all PHP files and the test runner on every push and pull request (`.github/workflows/tests.yml`).

## Core files

| File | Role |
|------|------|
| `ads-config.php` | DB, zones, paths, Stripe and mail constants |
| `db.php` | `$pdo` connection |
| `lib.php` | Shared helpers (wallet, Stripe, pricing, targeting, URL safety, health, cron, audit, resets) |
| `auth.php` | Sessions, CSRF, login/admin gates |
| `install.php` / `schema.sql` / `update-adserver.sql` | Fresh install, schema and upgrades |
| `login.php` `register.php` `logout.php` | Accounts, login limits |
| `forgot-password.php` `reset-password.php` | Password reset |
| `dashboard.php` `reports.php` `ad.php` | Advertiser dashboard, reports and ad view |
| `create-ad.php` `edit-ad.php` `delete-ad.php` | Ad management |
| `top-up.php` `top-up-success.php` `stripe-webhook.php` | Wallet funding |
| `receipt.php` | Wallet receipts |
| `admin-ads.php` `admin-users.php` `admin-overview.php` `admin-pricing.php` | Review and advertiser tools |
| `admin-billing.php` `admin-health.php` `admin-audit.php` | Billing, health and audit |
| `serve-ad.php` `click-ad.php` | Impression / click + redirect |
| `uploads/` | Images and videos (`.htaccess` blocks PHP) |

## Backup and restore

Use **Admin > Backup** in the CMS to download one ZIP with `data/cms.sqlite`, `uploads/`, `ad-uploads/` and `ad-database.sql`.

Restore steps:

1. Back up the current site folder and databases before you restore.
2. Put a copy of the backup ZIP in a safe place outside the web root.
3. Stop site changes (or use a maintenance window).
4. Restore `data/cms.sqlite` to the site `data/` folder and keep it writable by PHP.
5. Extract `uploads/` and `ad-uploads/` back to the site folders.
6. Import `ad-database.sql` into the ad server database (for example with phpMyAdmin or `mysql -u root fmcms_ads < ad-database.sql`). Use an empty database or overwrite the existing tables during a full restore.
7. Keep SMTP passwords and Stripe keys in `ads-config.local.php` and `includes/mail-config.local.php`. They are not in the backup ZIP and must stay on the server.
8. Open the site, sign in to admin, and check **Admin > Settings**, **Admin > Audit log** and `/ad-system/admin-health.php`.
9. Test a restore on a local copy first before you rely on it for a live site.
