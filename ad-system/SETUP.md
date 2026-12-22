# FM Client Ad Server – Setup & Status

Single-site ad server for Family Market CMS. Advertisers register, submit ads for review, top up a wallet via Stripe, and the site owner serves approved ads in zone iframes.

## Why it was unreliable before

- `db.php`, `ads-config.php`, and `lib.php` were **empty**
- Account pages expected a global `$pdo` and failed without it
- Legacy zone folders used JSON while the new system uses MySQL

Those core files are implemented, plus `schema.sql`, `install.php`, and a Stripe top-up flow.

## Quick start

1. **Edit `ads-config.php`**
   - Set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - Set `ADS_BASE_PATH` (e.g. `/ad-system`)
   - Set `ADS_SITE_ORIGIN` (e.g. `https://yoursite.com`) — required for Stripe redirects

2. **Create an empty MySQL database** matching `DB_NAME`.

3. **Run `install.php` once** in the browser → tables + first admin.  
   Then **delete or rename `install.php`**.

4. Sign in at `login.php`. Advertisers use `register.php`.

5. **Serve ads** with an iframe:

   ```html
   <iframe src="/ad-system/serve-ad.php?zone=sidebar"
           title="Advertisement"
           loading="lazy"
           style="border:0;width:300px;height:250px;"></iframe>
   ```

   Zones: `main`, `mobile`, `articles`, `sidebar`, `video` (change in `ADS_ZONES`).

   **Video ads in CMS pages or posts:** type `[video-ad]` in the page or post
   content, or click **Video Ad** in the admin editor toolbar. The CMS expands
   it to a 16:9 slot that loads `serve-ad.php?zone=video&overlay=1`. The slot
   removes itself when no video ad is ready, when the video ends, or when the
   viewer clicks Skip.

## Payments (Stripe Checkout)

No card data is stored on your server. Advertisers choose a preset amount on `top-up.php` and pay on Stripe’s hosted page. The webhook credits `wallet_transactions`.

1. Create a Stripe account and get **test** keys from the Dashboard → Developers → API keys.
2. In `ads-config.php` set:
   - `STRIPE_SECRET_KEY` (`sk_test_…`)
   - `STRIPE_PUBLISHABLE_KEY` (`pk_test_…`) — reserved for future client-side use
   - `STRIPE_WEBHOOK_SECRET` (from the webhook endpoint below)
3. In Stripe Dashboard → Developers → Webhooks → Add endpoint:
   - URL: `https://yoursite.com/ad-system/stripe-webhook.php`
   - Event: `checkout.session.completed`
   - Copy the signing secret into `STRIPE_WEBHOOK_SECRET`
4. Confirm `ADS_SITE_ORIGIN` matches your real HTTPS origin.
5. Advertiser flow: Dashboard → **Add funds** → choose amount → Stripe → return to `top-up-success.php`.

Preset amounts are in `ADS_TOPUP_PRESETS_CENTS` (default $10, $25, $50, $100).

Until Stripe keys are set, `top-up.php` shows a clear “not configured” message and does not break the rest of the app.

## Core files

| File | Role |
|------|------|
| `ads-config.php` | DB, zones, paths, Stripe keys |
| `db.php` | `$pdo` connection |
| `lib.php` | Helpers (HTML, wallet balance, Stripe HTTP + webhook verify) |
| `auth.php` | Sessions, CSRF, login/admin gates |
| `install.php` / `schema.sql` | One-time setup |
| `register.php` `login.php` `logout.php` | Accounts |
| `dashboard.php` | Ads list + wallet balance |
| `create-ad.php` | Submit creative for review |
| `admin-ads.php` `admin-overview.php` | Owner tools |
| `serve-ad.php` `click-ad.php` | Impression / click + redirect |
| `top-up.php` `top-up-success.php` `stripe-webhook.php` | Wallet funding |
| `uploads/` | Images (`.htaccess` blocks PHP) |

## Security

- Put real secrets only in `ads-config.php` or environment variables
- Delete `install.php` after first run
- Keep `uploads/.htaccess`
- Prefer HTTPS (session cookie `secure` flag follows HTTPS)
- Do not ship legacy zone `ads-config.php` files that still contain old passwords

## Legacy folders

Older JSON-based zone managers (`header/`, `sidebar/`, `mobile/`, `articles/`) are **not** included in the clean package. Point CMS iframes at `serve-ad.php` instead.

## Next (optional)

- Deduct wallet on impressions/clicks (pay-per-view or pay-per-click rules)
- Pause ads when balance is zero
- Free US/CA geo targeting at serve time
- Bot filtering on `serve-ad.php`

## Updates from the Dolphin 8 ad server

These features were added to the FM CMS ad server. Brand Pro account
features do not apply to FM CMS and were not added.

- **Video ads**: MP4 or WebM, maximum 25 MB and 60 seconds. Video ads use the
  `video` zone and have their own CPM and CPC prices.
- **Daily stats and CSV export**: daily impressions, clicks and spend per ad,
  with charts on the ad page and `export-ad-stats.php` for CSV download.
- **Budgets and end date**: daily budget, total budget and optional end date
  on each ad. Ads pause when a limit is reached and resume when allowed.
- **Alerts**: low budget, low daily budget, ending soon, wallet low, paused,
  resumed and weekly summary emails. Ads pause automatically when a budget is
  reached, the end date passes, or the wallet is empty.
- **Automatic top-up**: save a card in Stripe from My account. The cron job
  charges it when the wallet is at or below the low wallet warning level.
- **Mobile zone switch**: `ad-slot.js` sets the desktop or mobile zone before
  the frame loads, so narrow screens do not record a main-zone impression.

### Database update

Run `ad-system/update-adserver.sql` once in phpMyAdmin (database `fmcms_ads`).

### Cron job

Run `ad-system/cron.php` every 5 minutes. It sends ad alerts, charges saved
cards for automatic top-ups, and sends weekly summaries on Mondays.

- **Windows (local XAMPP):** the task `FM-CMS Ad Server Cron` runs
  `ad-system/cron-hidden.vbs` through `wscript.exe`. The wrapper starts
  `C:\xampp\php\php.exe C:\xampp\htdocs\FM-CMS\ad-system\cron.php` with
  no visible window. Do not point the task straight at `php.exe`, or a black
  console window opens every 5 minutes.
- **Linux / live hosting:** add a cron entry:
  `*/5 * * * * /usr/bin/php /path/to/site/ad-system/cron.php`
- **Browser fallback:** set `ADS_CRON_KEY` in `ads-config.php` or the
  `FM_ADS_CRON_KEY` environment variable, then open
  `/ad-system/cron.php?key=YOUR_KEY` every 5 minutes from an external cron
  service.

Check, run or disable the local task:

```bat
schtasks /Query /TN "FM-CMS Ad Server Cron" /V /FO LIST
schtasks /Run /TN "FM-CMS Ad Server Cron"
schtasks /Change /TN "FM-CMS Ad Server Cron" /DISABLE
schtasks /Change /TN "FM-CMS Ad Server Cron" /ENABLE
```

### Stripe webhook events

Send both events to `/ad-system/stripe-webhook.php`:
`checkout.session.completed` and `payment_intent.succeeded`.

### Email

Alert emails use PHP `mail()`. On local XAMPP, email may not send until a
mail server or SMTP setup is added. The ad pause and resume actions still run.
Set `ADS_MAIL_FROM` or `FM_ADS_MAIL_FROM` to choose the From address.
### CMS integration notes

- **Shortcodes in pages and posts:** `[video-ad]` (16:9 video ad slot),
  `[recent-posts]` (10 newest published posts), and `[categories]` (categories
  with published content). The editor toolbar also has **Article Ad** for an
  iframe to `serve-ad.php?zone=articles` and **Video Ad** for `[video-ad]`.
- **Menu links:** the CMS `menu_url()` helper adds or removes the site base
  path, so saved links work in `/FM-CMS/` and at a domain root.
- **Local Windows cron:** the task `FM-CMS Ad Server Cron` runs every
  5 minutes through `ad-system/cron-hidden.vbs` (no console window). Check
  it in Task Scheduler or run
  `schtasks /Query /TN "FM-CMS Ad Server Cron" /V /FO LIST`. To run by hand
  and see the output: `C:\xampp\php\php.exe C:\xampp\htdocs\FM-CMS\ad-system\cron.php`.
- **Email:** alert emails use PHP `mail()`. To test on XAMPP, set up a local
  SMTP relay or change `adsSendAlertEmail()` to use SMTP. Without mail, the
  pause/resume and other cron actions still run.
- **Stripe:** set the test keys and webhook secret in `ads-config.php`, send
  both `checkout.session.completed` and `payment_intent.succeeded` to
  `/ad-system/stripe-webhook.php`, then test a small top-up and a saved card.
  Automatic top-up cannot be checked until real Stripe keys are present.

- **Automatic video ads:** public pages wrap the first embedded video in a
  page or post with the video ad overlay. Only one automatic slot runs per
  page. `[video-ad]` still works for a manual slot.
- **Share buttons:** centered buttons from `assets/scripts/widget.js` show at
  the bottom of pages and posts. Recent Posts and Categories listing pages
  do not show them.

### Posts by month, contact form and SMTP

- `/archive` lists only months that hold published posts, grouped by year.
  `/archive/YYYY-MM` lists the posts from that month. The Recent Posts block
  links to `/archive`.
- `/contact` shows a contact form with a hidden honeypot field and a time
  trap. Spam bots get a normal thank-you page, but no email is sent. Set the
  recipient in Admin > Settings > Contact Form & Email.
- Real email: set the SMTP host, port, encryption, user name and password in
  Admin > Settings for the contact form. For ad server alert emails, set
  `ADS_SMTP_HOST`, `ADS_SMTP_PORT`, `ADS_SMTP_SECURE`, `ADS_SMTP_USER` and
  `ADS_SMTP_PASS` in the ignored `ads-config.local.php` file. Leave the host
  blank to use PHP `mail()`.
