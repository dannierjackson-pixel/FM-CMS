Family Market CMS
=================

A simple, installable PHP + SQLite content management system.
Designed as a clean, responsive business / blog website builder.
Includes a client ad server in the ad-system/ folder.

DATABASE NOTE
-------------
The CMS uses SQLite (data/cms.sqlite). The ad server in ad-system/ uses a
separate MySQL/MariaDB database (fmcms_ads). See ad-system/SETUP.md for the
ad server setup steps.

REQUIREMENTS
------------
- PHP 8.0 or higher with PDO SQLite extension
- Apache with mod_rewrite (or compatible server)
- PHP Zip extension for the Backup page
- Write permissions on the data/ and uploads/ folders

INSTALLATION
------------
1. Upload the entire folder to your web hosting.
2. Make sure the data/ and uploads/ directories are writable
   (chmod 755 or 775 is usually enough).
3. Visit https://yourdomain.com/install.php in your browser.
4. Enter a site name, admin username and password.
5. After installation, delete or rename install.php for security.
6. Log in at /admin/ and start editing.

If you update an older install, open the Media page once. It adds the new
alt_text column to the media table automatically.

FEATURES
--------
- Sticky header and footer
- Responsive design (sidebar hides on mobile, hamburger menu)
- Pages and Blog posts with a Quill rich-text editor
- Image dialog in the editor: upload a file to the Media Library, pick an
  existing image, or enter a URL, and add alt text for SEO
- Media Library with alt text for each image and a 5 MB upload limit
  (jpg, png, gif, webp)
- Editable header menu with links that work at a domain root or in a subfolder
- Logo upload and color customization (header, links, footer)
- Per-page SEO fields (title, description, keywords, OG image), canonical
  links, and a sitemap at /sitemap.xml
- Custom HTML sidebar
- Simple site search with an on-page form and mobile header menu link
- Optional affiliate / ad iframe slots (top of page + sidebar)
- Client ad server with image and video ads, budgets, stats, alerts, wallet
  top-up, and automatic top-up
- Admin login with CSRF protection, secure session cookies, and a lockout
  after 5 failed attempts in 15 minutes
- Backup page in the admin that downloads the SQLite database, ad database,
  and uploads as one ZIP file
- One-time installer with SQLite (no separate database needed)

SHORTCODES
----------
Use these inside page or post content:

- [video-ad]       Shows a 16:9 video ad slot from the ad server.
- [recent-posts]   Lists the 10 newest published posts.
- [categories]     Lists categories that hold published content.

The editor toolbar also has Video Ad, Article Ad, and image buttons.

A video ad also starts automatically over the first embedded video
(YouTube, Vimeo, or a <video> element) in a page or post. Only one
automatic video ad runs per page.

Each page and post has centered share buttons at the bottom, loaded from
assets/scripts/widget.js. Recent Posts and Categories listing pages do not
show the share buttons.

LOCAL AD SERVER CRON (WINDOWS)
------------------------------
The ad server alerts, automatic top-ups, and weekly summaries run from
ad-system/cron.php every 5 minutes.

For a simple test setup on XAMPP, you can download the free XAMPP Cron Runner
app from GitHub and use it instead of Windows Task Scheduler:
https://github.com/dannierjackson-pixel/xampp-cron-runner
Point its jobs.json at C:\xampp\php\php.exe and
C:\xampp\htdocs\FM-CMS\ad-system\cron.php, run it every 5 minutes, and keep its
console window open while you test.

With Windows Task Scheduler, the task "FM-CMS Ad Server Cron" starts the hidden
wrapper, so no black window opens:

wscript.exe //B //Nologo "C:\xampp\htdocs\FM-CMS\ad-system\cron-hidden.vbs"

The wrapper runs this command:
C:\xampp\php\php.exe C:\xampp\htdocs\FM-CMS\ad-system\cron.php

Run it now:            schtasks /Run /TN "FM-CMS Ad Server Cron"
Check the task:        schtasks /Query /TN "FM-CMS Ad Server Cron" /V /FO LIST
Disable the task:      schtasks /Change /TN "FM-CMS Ad Server Cron" /DISABLE
Run by hand (output):  C:\xampp\php\php.exe C:\xampp\htdocs\FM-CMS\ad-system\cron.php

To turn the task back on:  schtasks /Change /TN "FM-CMS Ad Server Cron" /ENABLE

On live hosting, use the host cron panel or a real cron entry:
*/5 * * * * /usr/bin/php /path/to/site/ad-system/cron.php

Without command line access, set ADS_CRON_KEY (or FM_ADS_CRON_KEY), then
open /ad-system/cron.php?key=YOUR_KEY in a browser every 5 minutes.

See ad-system/SETUP.md for email and Stripe setup.

POSTS BY MONTH
--------------
The Recent Posts page has a "Browse posts by month" link to /archive.
/archive lists only the months that hold published posts, grouped by year.
Click a month (/archive/YYYY-MM) to see the posts from that month.

CONTACT FORM
------------
The contact form is at /contact. Add a menu link to /contact in Admin > Menu.
Set the recipient email under Admin > Settings > Contact Form & Email.
The form has a hidden honeypot field and a time trap. Bots that fill the field
or send too fast get a normal thank-you message, but no email is sent.
Each visitor IP can send 5 messages in 15 minutes. The limit uses the visitor
IP (CF-Connecting-IP when "Site runs behind Cloudflare" is on). A visitor who
reaches the limit sees a message to wait before sending another message.
Messages blocked by the honeypot or time trap do not count toward the limit.

EMAIL SENDING (SMTP)
--------------------
Add SMTP details in Admin > Settings > Contact Form & Email to send contact
messages through a real mail server. Without an SMTP host, the CMS uses PHP
mail(). Ad server alert emails use ADS_SMTP_HOST, ADS_SMTP_PORT,
ADS_SMTP_SECURE, ADS_SMTP_USER and ADS_SMTP_PASS in ads-config.local.php.

POSTS BY MONTH, FEED, AND RELATED POSTS
---------------------------------------
- /archive lists only months that hold published posts, grouped by year.
- /archive/YYYY-MM lists that month's posts, 20 per page, with page links.
- /feed (or /feed.xml) is the RSS feed for the newest published posts.
- Each post shows a Related Posts list (same category first).
- Content images get loading="lazy" when they do not set it.
- Uploaded images are shrunk to 1600 px on the long side and re-compressed
  (JPEG and WebP quality 82, PNG level 7). GIF files stay as uploaded.
- sitemap.xml includes published content, categories, month archive pages,
  /contact, and /feed.

CONTACT FORM LOG AND COPY
-------------------------
Each contact message is saved in the site database first, then sent to the
contact email. The visitor gets a short copy of the message. Admin > Messages
shows the saved messages, including ones where email sending failed.

LOCAL MAIL SECRET
-----------------
The SMTP password is not stored in the database or in backups. Keep it in
includes/mail-config.local.php (ignored by git). Copy
includes/mail-config.sample.php and set the real password there.
AD TARGETING (US AND CANADA)
----------------------------
Ads can target whole countries (US, CA), US states, or Canadian provinces.
Leave the target list empty to show the ad everywhere.

Geo targeting is OFF by default (ADS_GEO_LOOKUP=none). When it is off, no
headers or lookups are used and targeted ads do not show to anyone.

Enable it in ads-config.php or with the FM_ADS_GEO_LOOKUP environment variable:
- cloudflare: use the free Cloudflare headers CF-IPCountry and CF-Region-Code.
  No visitor IP goes to a third party, but the site must run behind Cloudflare.
  Also turn on ADS_BEHIND_CLOUDFLARE (FM_ADS_BEHIND_CLOUDFLARE=1).
- ipwhois: use the free ipwho.is API (no key, 1000 lookups a day per server
  IP, one-day cache). Privacy trade-off: the visitor IP is sent to ipwho.is.
- auto: Cloudflare headers when ADS_BEHIND_CLOUDFLARE is on, else ipwho.is.

The Cloudflare headers are ignored unless ADS_BEHIND_CLOUDFLARE is on (it is
off by default). Otherwise a visitor could fake the CF-IPCountry or
CF-Region-Code header and see ads for another state.

Run ad-system/update-adserver.sql once to add the target_states column.

CLOUDFLARE PROXY AND VISITOR IP
-------------------------------
Cloudflare needs a free account. To put the site behind Cloudflare:
1. Create a free account at cloudflare.com and add your domain.
2. Change your domain's name servers to the two Cloudflare gives you.
3. Wait until Cloudflare is active. On the free plan, Cloudflare adds the
   CF-Connecting-IP, CF-IPCountry, and CF-Region-Code headers by itself.
   No extra sign-up is needed for these headers.
4. Turn on "Site runs behind Cloudflare" in Admin > Settings (setting key
   behind_cloudflare). For the ad server, set ADS_BEHIND_CLOUDFLARE true
   in ads-config.local.php or set FM_ADS_BEHIND_CLOUDFLARE=1.

Then the CMS and ad server use Cloudflare's CF-Connecting-IP header instead
of the proxy IP for the contact form IP, the admin login rate limit, ad
registration IP, and ad geo lookup. If the site does not use Cloudflare,
keep these settings off. The site then uses REMOTE_ADDR, and the ad server
can use ipwho.is (no account or key). Keep these settings off on local
XAMPP (localhost) or when visitors can reach the server without Cloudflare.
CREDITS
-------
Created for Family Market by Dannie Jackson (Kentucky).
Layout inspired by the original Family Market landing page design.
Version 1.0.0

AD SERVER INSTALL AND UPGRADE
-----------------------------
See ad-system/SETUP.md for full setup steps.
1. Create an empty MySQL/MariaDB database and set the database details in
   ad-system/ads-config.php or ad-system/ads-config.local.php.
2. Open /ad-system/install.php in the browser.
   - On a fresh install, it creates the tables and the first admin account.
   - After the first admin exists, the page requires an admin sign-in and
     works as a database updater. Existing ads, users and wallet data stay.
3. Sign in at /ad-system/login.php. Open Admin > Health and check each row.

AD SERVER ACCOUNT SECURITY
--------------------------
- Login limit: 10 tries per IP and 5 tries per account email in 15 minutes.
- Sign-up limit: 5 new accounts per IP per hour.
- Forgot password: use the link on the ad server sign-in page. The one-time
  reset link expires in 1 hour. The reply is always the same, so the page does
  not reveal if an email has an account.

AD SERVER HEALTH AND CRON ALERTS
--------------------------------
The cron job writes its last run time, status and error to a small status file.
Admin > Health shows database checks, cron status, folder write access and a
test email button. If the cron fails or is more than 15 minutes late, the server
emails the admin address (at most once every 6 hours). See SETUP.md for the
cron command and health check details.

AD SERVER BILLING AND RECEIPTS
------------------------------
Admin > Billing lets an admin add or remove wallet funds with a note, record a
refund, list failed automatic top-ups and set a retry for the next cron run.
Every top-up, refund and adjustment has a printable receipt. Advertisers see
their own receipts on My account and can turn the weekly summary email on or
off under Update details.

AD DESTINATION URL SAFETY
-------------------------
Ad destination links must be public http or https addresses. Local and private
network hosts, URLs with a user name or password, and invalid links are blocked.
Plain http, shortener links and direct IP addresses show warnings. The pending
ad review page and ad page show a review checklist.

ADMIN AUDIT LOGS
----------------
- Ad server: Admin > Audit log shows ad review, advertiser status changes,
  pricing changes, wallet adjustments, refunds, automatic top-up retries,
  test email and database upgrades.
- CMS: Admin > Audit log shows admin sign-in, sign-out, password changes,
  settings saves and contact message deletes. Admin > Password changes the CMS
  admin password.

SECURITY HEADERS AND UPLOADS
----------------------------
The root .htaccess adds X-Content-Type-Options, Referrer-Policy,
Permissions-Policy and HSTS for HTTPS. It does not add X-Frame-Options, so
cross-site ad iframes keep working. CMS uploads and the logo setting allow only
JPG, PNG, GIF and WebP. SVG uploads are disabled.

ADVERTISER REPORTS
------------------
The Reports page shows 7, 30 or 90 day ranges, totals, a per-zone breakdown,
spend per ad, budget left and budget pacing. The weekly summary email is sent
on Mondays to active advertisers with ads unless they turn it off.

AUTOMATED CHECKS
----------------
Run php tests/run-tests.php to check money math, budgets, end dates, state
targeting, destination URL safety, rate limits, the review checklist and SQL
file execution. GitHub Actions runs PHP syntax checks and these tests on every
push and pull request.

BACKUP AND RESTORE
------------------
Admin > Backup downloads one ZIP with data/cms.sqlite, uploads/, ad-uploads/ and
ad-database.sql. To restore:
1. Save a copy of the backup ZIP away from the web root.
2. Stop site changes or use a maintenance window.
3. Put data/cms.sqlite back in the data/ folder (keep it writable by PHP).
4. Extract uploads/ and ad-uploads/ back to their folders.
5. Import ad-database.sql into the ad server database (for example with
   phpMyAdmin, or: mysql -u root fmcms_ads < ad-database.sql).
6. Keep SMTP passwords and Stripe keys in the local config files; they are not
   in the backup ZIP.
7. Sign in to admin and check Admin > Settings, Admin > Audit log and
   /ad-system/admin-health.php. Test a restore on a local copy first.

PATH HONEYPOT TRAP
------------------
Common probe paths (/.env, /.git/config, /wp-login.php, /phpmyadmin and
others) go to honeypot.php and get a fake decoy response. Each hit is saved
inside the CMS at logs/path-honeypot.log; fake .env canary values are saved
at logs/path-honeypot-canaries.jsonl. The logs folder is blocked from web
access by .htaccess. View hits, login attempts, canary values and headers at
Admin > Honeypot or through the Path honeypot card on the Admin Dashboard.
The log files are capped at about 2 MB each. Do not share the logs folder;
it holds attacker input and fake canary values in plain text.
