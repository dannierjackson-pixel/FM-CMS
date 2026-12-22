<?php
/**
 * Family Market CMS - Client Ad Server
 * Configuration – keep secrets out of version control and outside the web root when possible.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

// Optional local secrets file (not tracked by git). Keep keys there on local XAMPP.
if (is_file(__DIR__ . '/ads-config.local.php')) {
    require __DIR__ . '/ads-config.local.php';
}

// ---------------------------------------------------------------------------
// Database (MySQL / MariaDB via phpMyAdmin or similar)
// Replace these with your real values. Prefer loading from environment
// variables when your host supports them.
// ---------------------------------------------------------------------------
define('DB_HOST', getenv('FM_ADS_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('FM_ADS_DB_NAME') ?: 'fmcms_ads');
define('DB_USER', getenv('FM_ADS_DB_USER') ?: 'root');
define('DB_PASS', getenv('FM_ADS_DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// ---------------------------------------------------------------------------
// Application
// ---------------------------------------------------------------------------

/** Zones that can be targeted when creating and serving ads. */
define('ADS_ZONES', ['main', 'mobile', 'articles', 'sidebar', 'video']);

/** Maximum image upload size in bytes (2 MB). */
define('ADS_MAX_UPLOAD_BYTES', 2 * 1024 * 1024);

/** Maximum video upload size in bytes (25 MB). */
define('ADS_MAX_VIDEO_UPLOAD_BYTES', 25 * 1024 * 1024);

/** Maximum video length in seconds. */
define('ADS_MAX_VIDEO_DURATION', 60);

/** One click per visitor and ad in this window (24 hours). */
define('ADS_CLICK_DEDUPE_SECONDS', 86400);

/** Allowed video MIME types => file extension. */
define('ADS_ALLOWED_VIDEO_TYPES', [
    'video/mp4'  => 'mp4',
    'video/webm' => 'webm',
]);

/** Allowed image MIME types => file extension. */
define('ADS_ALLOWED_IMAGE_TYPES', [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
]);

/**
 * Base URL path of this ad-system folder relative to the site root.
 * Examples:
 *   '/ad-system'          if installed at https://example.com/ad-system/
 *   '' or '/'             if the ad-system files live at the site root
 * Used to build correct image and click URLs inside iframes.
 */
define('ADS_BASE_PATH', getenv('FM_ADS_BASE_PATH') ?: '/FM-CMS/ad-system');

/**
 * Public site origin used for Stripe success/cancel URLs and webhook setup.
 * Example: 'https://example.com'  (no trailing slash)
 */
define('ADS_SITE_ORIGIN', getenv('FM_ADS_SITE_ORIGIN') ?: 'http://localhost');

/** Currency used for wallet display (amounts stored as integer cents). */
define('ADS_CURRENCY', 'USD');

/**
 * Preset top-up amounts in cents that advertisers can buy.
 * Example: 1000 = $10.00
 */
define('ADS_TOPUP_PRESETS_CENTS', [1000, 2500, 5000, 10000]);

// ---------------------------------------------------------------------------
// Stripe (optional – leave blank until you are ready to accept payments)
// Get keys from https://dashboard.stripe.com/apikeys
// Webhook signing secret from https://dashboard.stripe.com/webhooks
// Never commit live secret keys to a public repository.
// ---------------------------------------------------------------------------
define('STRIPE_SECRET_KEY', getenv('FM_ADS_STRIPE_SECRET') ?: '');
define('STRIPE_PUBLISHABLE_KEY', getenv('FM_ADS_STRIPE_PUBLISHABLE') ?: '');
define('STRIPE_WEBHOOK_SECRET', getenv('FM_ADS_STRIPE_WEBHOOK_SECRET') ?: '');

/**
 * From address for ad alert emails (low budget, paused, weekly summary).
 * Leave blank to use no-reply@<site host> from ADS_SITE_ORIGIN.
 */
define('ADS_MAIL_FROM', getenv('FM_ADS_MAIL_FROM') ?: 'mynetsocial@protonmail.com');

/**
 * Optional SMTP server for alert emails. Leave ADS_SMTP_HOST blank to use PHP mail().
 * Example: smtp.example.com, port 587, secure 'tls', with a user name and password.
 */
define('ADS_SMTP_HOST', getenv('FM_ADS_SMTP_HOST') ?: '');
define('ADS_SMTP_PORT', (int) (getenv('FM_ADS_SMTP_PORT') ?: 587));
define('ADS_SMTP_SECURE', getenv('FM_ADS_SMTP_SECURE') ?: 'tls');
define('ADS_SMTP_USER', getenv('FM_ADS_SMTP_USER') ?: '');
define('ADS_SMTP_PASS', getenv('FM_ADS_SMTP_PASS') ?: '');

/**
 * Optional key for running cron.php from a browser:
 *   /ad-system/cron.php?key=YOUR_KEY
 * Command-line runs need no key. Leave blank to block browser runs.
 */
define('ADS_CRON_KEY', getenv('FM_ADS_CRON_KEY') ?: '');

/**
 * Bots and crawlers that must not count as ad impressions or clicks.
 */
define('ADS_BOT_UA_PATTERN', '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|ia_archiver|archive\.org|curl|wget|python|php|go-http-client|httpclient|headless|lighthouse|pagespeed|monitor|uptime|validator/i');

/**
 * Maximum tracked impressions per visitor per ad per day.
 * Extra views still show the ad, but are not counted or billed.
 */
define('ADS_VISITOR_DAILY_IMPRESSION_LIMIT', max(1, (int) (getenv('FM_ADS_VISITOR_DAILY_IMPRESSION_LIMIT') ?: 10)));

/**
 * Maximum tracked clicks per visitor per day across all ads.
 * Extra clicks still redirect to the destination.
 */
define('ADS_VISITOR_DAILY_CLICK_LIMIT', max(1, (int) (getenv('FM_ADS_VISITOR_DAILY_CLICK_LIMIT') ?: 10)));

/**
 * Admin email for new account and new ad notices.
 * Leave blank to email every active admin account in the database.
 */
define('ADS_ADMIN_EMAIL', getenv('FM_ADS_ADMIN_EMAIL') ?: '');

/**
 * Set to true only when this site runs behind Cloudflare.
 * When false, the CF-IPCountry and CF-Region-Code headers are ignored, so a
 * visitor cannot fake their state. In 'auto' mode the lookup then uses ipwho.is.
 * Set FM_ADS_BEHIND_CLOUDFLARE=1 in ads-config.local.php or the environment.
 */
define('ADS_BEHIND_CLOUDFLARE', filter_var((string) (getenv('FM_ADS_BEHIND_CLOUDFLARE') ?: '0'), FILTER_VALIDATE_BOOLEAN));

/**
 * Geo IP source for US/Canada state and province targeting.
 * Default is 'none' (geo targeting off). Targeted ads do not show when off.
 *   'none'       Off. No headers and no third-party lookup. Targeted ads never show.
 *   'cloudflare' Cloudflare headers only (free plan: CF-IPCountry, CF-Region-Code).
 *                No visitor IP goes to a third party. Requires the site to run
 *                behind Cloudflare and ADS_BEHIND_CLOUDFLARE to be true.
 *   'ipwhois'    Free ipwho.is API (no key, up to 1000 lookups a day per server
 *                IP). The visitor IP is sent to ipwho.is. Each IP is cached one day.
 *   'auto'       Cloudflare headers only when ADS_BEHIND_CLOUDFLARE is true,
 *                otherwise ipwho.is.
 * Privacy trade-off: ipwhois and auto (without Cloudflare) send the visitor IP
 * to a third party. Use 'none' or 'cloudflare' if you do not want that.
 */
define('ADS_GEO_LOOKUP', strtolower(trim((string) (getenv('FM_ADS_GEO_LOOKUP') ?: 'none'))));
define('ADS_GEO_CACHE_DIR', sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fmcms-geo-cache');
define('ADS_GEO_CACHE_SECONDS', 86400);
