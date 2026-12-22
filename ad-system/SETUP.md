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

   Zones: `main`, `mobile`, `articles`, `sidebar` (change in `ADS_ZONES`).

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
