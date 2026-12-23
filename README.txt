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
5. After installation, delete or rename install.php for security. The CMS installer also locks itself after install.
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

USING AD ZONES AND VIDEO ADS ON OTHER SITES
-------------------------------------------
FM CMS can show ads in iframes on other sites you own or manage. It can also
show a video ad over a video on another page. The other site can be on a
different domain, on a subdomain, or in a folder install (for example,
inside a WordPress site).

WHAT YOU NEED BEFORE YOU START
------------------------------
1. A working FM CMS ad server. See AD SERVER INSTALL AND UPGRADE below and
   ad-system/SETUP.md.
2. The public HTTPS address of your FM CMS install. All examples below use
   https://example.com/fm-cms as that address. Replace it with your real
   address, and keep the full path to ad-system.
3. The correct ad server path and origin:
   - Folder install (https://example.com/fm-cms/):
     FM_ADS_BASE_PATH=/fm-cms/ad-system
     FM_ADS_SITE_ORIGIN=https://example.com
   - Subdomain install (https://ads.example.com/):
     FM_ADS_BASE_PATH=/ad-system
     FM_ADS_SITE_ORIGIN=https://ads.example.com
   Put these values in ad-system/ads-config.local.php or in the server
   environment. FM_ADS_BASE_PATH starts with / and has no trailing slash.
   FM_ADS_SITE_ORIGIN has no trailing slash. Use the same database details
   as the main ad server. In the CMS, set Admin > Settings > Site URL to
   the same public address.
4. At least one active and approved ad for the zone you want to use:
   - Main, mobile, articles and sidebar use image ads.
   - Video uses video ads. Upload an MP4 or WebM file (maximum 25 MB and
     60 seconds).
   - Check the ad dates, budgets, target states and wallet balance. If no ad
     can be shown, an image zone returns an empty response (HTTP 204). A
     video overlay sends a close message so the page video shows.
5. Only put ad code on pages you own or manage. The ad server does not keep
   a list of allowed sites.

AD ZONES AND IFRAME CODE
------------------------
Zones are set in ADS_ZONES in ad-system/ads-config.php. The default zones
are:

- main     Desktop header or top-of-page image zone.
- mobile   Phone image zone. Usually used with main through ad-slot.js.
- articles Image zone for inside an article.
- sidebar  Sidebar image zone.
- video    Video zone. Use it with the video overlay script and overlay=1.

The snippets below use the full public URL of your FM CMS install. Keep the
width and height that fit your page. The ad iframe has no page theme. It
holds only the ad.

Sidebar zone (300 x 250 example):

<iframe src="https://example.com/fm-cms/ad-system/serve-ad.php?zone=sidebar"
        title="Advertisement" loading="lazy" scrolling="no"
        style="border:0;width:300px;height:250px;max-width:100%;"></iframe>

Header or top zone (full width, 170 px high example):

<iframe src="https://example.com/fm-cms/ad-system/serve-ad.php?zone=main"
        title="Advertisement" loading="lazy" scrolling="no"
        style="border:0;width:100%;height:170px;"></iframe>

Article zone:

<iframe src="https://example.com/fm-cms/ad-system/serve-ad.php?zone=articles"
        title="Advertisement" loading="lazy" scrolling="no"
        style="border:0;width:100%;height:250px;"></iframe>

Mobile zone (standalone example):

<iframe src="https://example.com/fm-cms/ad-system/serve-ad.php?zone=mobile"
        title="Advertisement" loading="lazy" scrolling="no"
        style="border:0;width:100%;height:165px;"></iframe>

If an image zone has no active ad, the iframe gets an empty response. The
iframe still keeps the size you set in style. Hide the empty frame with
your own page CSS or script if you do not want the empty space.

RESPONSIVE MAIN AND MOBILE ZONE WITH ad-slot.js
-----------------------------------------------
Use the optional ad-system/ad-slot.js script to switch one iframe between
the main zone on wide screens and the mobile zone on narrow screens. This
keeps the ad frame from loading the desktop ad on a phone first.

<iframe data-ad-src="https://example.com/fm-cms/ad-system/serve-ad.php?zone=main"
        data-desktop-zone="main"
        data-mobile-zone="mobile"
        data-desktop-height="170"
        data-mobile-height="165"
        data-ad-breakpoint="768"
        title="Advertisement" loading="lazy" scrolling="no"
        style="border:0;width:100%;height:170px;"></iframe>
<script src="https://example.com/fm-cms/ad-system/ad-slot.js" defer></script>

Rules for ad-slot.js:
- A responsive iframe has no src. The script sets src to the correct zone
  before the frame loads. Do not add a src to this iframe.
- data-ad-src is required. It holds the main zone address.
- data-desktop-zone defaults to the zone in data-ad-src when that zone is
  main or articles. data-mobile-zone defaults to mobile.
- data-ad-breakpoint is optional. It defaults to 768 px. Screens narrower
  than the breakpoint use the mobile zone.
- data-desktop-height and data-mobile-height are optional. They change the
  frame height when the zone switches.
- An existing iframe that has a src and zone=main or zone=articles also
  switches when ad-slot.js is on the page. The script keeps other query
  values and changes only zone. Sidebar and video iframes do not change.
- Include ad-slot.js once per page. Basic fixed-zone iframes work without it.

VIDEO AD OVER A VIDEO ON ANOTHER SITE
-------------------------------------
Add the video overlay script to a page that you control. Put the
attribute data-video-ad-src on a wrapper element around the video. Any
element can be the wrapper, not only the CMS .entry-content block.

The script:
- Finds the first video inside the wrapper. It looks for HTML5 <video>,
  YouTube, Vimeo, Dailymotion, Facebook video embeds, Quill video embeds
  and common .video-container embeds.
- Wraps the video in a 16:9 box with a maximum width of 854 px.
- Places one ad iframe over the video. The ad video starts muted and
  autoplays. It has a Skip button and an Ad label. Clicking the ad opens
  the ad destination in a new tab.
- Removes the ad when the ad video ends, when the viewer clicks Skip, when
  the ad fails to load, or when no video ad is ready. The page video then
  shows again. HTML5 page videos get controls after the wrap.
- Runs once when the page loads. Put the wrapper and video in the page
  HTML. It does not start for a video that another script inserts later.

Only one automatic video overlay runs on a page. The script stops if the
page already has a .fmads-video-ad-slot (for example from a manual
[video-ad] shortcode). Only the first wrapper with a video is used.
The script is loaded once per page.

HTML5 video example:

<div data-video-ad-src="https://example.com/fm-cms/ad-system/serve-ad.php?zone=video&amp;overlay=1">
  <video src="videos/my-video.mp4" controls muted playsinline width="640" height="360"></video>
</div>
<script src="https://example.com/fm-cms/assets/js/video-overlay.js" defer></script>

YouTube or Vimeo example:

<div data-video-ad-src="https://example.com/fm-cms/ad-system/serve-ad.php?zone=video&amp;overlay=1">
  <iframe src="https://www.youtube.com/embed/VIDEO_ID" title="My video"
          width="640" height="360" style="border:0;" allowfullscreen></iframe>
</div>
<script src="https://example.com/fm-cms/assets/js/video-overlay.js" defer></script>

In HTML code, write &amp; between query values. The browser turns it into
&. Use the full public URL of your FM CMS install for data-video-ad-src
and for video-overlay.js. Do not use a relative address on another site.

WordPress notes:
- Put the wrapper and video in a Custom HTML block, or use the page HTML
  editor. Add the script tag once on that page or in the site footer.
- Do not add the script twice. Check that caching or minify plugins keep
  the data-video-ad-src attribute and the script tag in the final HTML.
- Some security plugins block unknown external scripts or frames. Allow
  your FM CMS address in the WordPress security policy.
- Clear the page cache after you change the snippet or the FM CMS address.
- Use one overlay wrapper per page. A second wrapper does not start a
  second automatic video ad.

CROSS-DOMAIN CLOSE MESSAGE AND SECURITY
---------------------------------------
The ad iframe is served from your FM CMS address. The page can be on a
different domain. A browser does not let one domain edit the page of
another domain, so the ad iframe uses postMessage for the close action.

When a video ad ends, is skipped, fails, or no video ad is ready, the ad
iframe sends this message to its parent page:

{ type: 'fmads-video-ad-close' }

assets/js/video-overlay.js listens for that message. It reads the expected
origin from data-video-ad-src. It ignores messages from any other origin
and ignores messages with another type. When the origin matches, it
removes the .fmads-video-ad-slot element. The page video then shows again.
Use the overlay script for this. Do not replace it with your own close
handler unless you keep the same origin check.

This close message only closes the overlay. It does not change the page
video. The viewer can then play the page video.

HOSTING, HTTPS AND CONTENT SECURITY POLICY
------------------------------------------
- Use HTTPS for the FM CMS address. If the other site uses HTTPS and loads
  an HTTP ad frame, the browser blocks the frame as mixed content.
- FM CMS does not send X-Frame-Options, so cross-site ad iframes work by
  default. If your host, CDN or security plugin adds X-Frame-Options or a
  frame-ancestors rule on the FM CMS host, it can block your ad iframes on
  other sites. Permit the other site's origin in frame-ancestors, or do
  not apply that header to /ad-system/serve-ad.php.
- If the other site has a Content Security Policy, allow your FM CMS origin
  in frame-src for the ad iframes and in script-src for video-overlay.js
  and ad-slot.js. Example:

  Content-Security-Policy: frame-src 'self' https://example.com; script-src 'self' https://example.com

  Replace https://example.com with your FM CMS origin (scheme, host and
  port). Use the full origin, not only the domain name.
- Ad blockers and privacy extensions can block frames or scripts whose URL
  contains ad-related names. If a test frame or script does not load,
  disable those extensions for the test page.
- Cross-site iframes may lose session cookies because of browser privacy
  rules. The daily impression cap and click dedupe may not hold on other
  sites. All sites share the same zone ads. Reports do not split results
  by site.
- The ad server does not keep a list of allowed sites. Any page that knows
  your ad URL can request an ad. Only share the URL with sites you control,
  and check your ad reports and events for unexpected traffic.

TESTING YOUR EMBED
------------------
1. Open the page with the ad code in a normal browser over HTTPS.
2. Open the browser console and check for errors. Look for blocked frames,
   mixed content and Content Security Policy errors.
3. With no active video ad, load the page with the video wrapper. The ad
   slot should close and the page video should show.
4. With an active video ad in the video zone, load the page again.
   - Click Skip inside the ad. The ad slot should close and the page video
     should show.
   - Load the page again and let the ad play to the end. The ad slot should
     close and the page video should show.
5. For image zones, check that each iframe shows the expected zone ad at
   desktop width and phone width. With ad-slot.js, resize the browser past
   the breakpoint and check that the zone switches between main and mobile.
6. In WordPress, check the result after caching. View the page source and
   confirm that data-video-ad-src and the script URL are still present.

AUTOMATED TESTS
---------------
Run the main test suite from the project root:
C:\xampp\php\php.exe tests\run-tests.php

The suite checks money logic, URL safety, ad markup, and the click tracker.
When MySQL is available, it also runs real HTTP endpoint checks with a
temporary database and a temporary ad server copy. These checks cover:
- Public click redirects, click tracking, daily stats, and CPC charges.
- Duplicate session clicks, bot user agents, and the daily visitor cap.
- Daily and total budget limits that stop extra charges.
- Paused, expired, and missing ads that return 404.
- Private destination URLs that return 400.
If MySQL is not available, the suite prints SKIP for the endpoint checks.

The tests/support/ad-test-kit.php helper and ad-test-kit-cli.php bridge
create the temporary database, web folder, patched test config, and test
ads. They copy no production config or uploads, and they remove everything
when done.

Optional real-browser checks (local XAMPP with Apache on port 80, MySQL,
PHP CLI, and Microsoft Edge):
node tests/browser/run-browser-tests.mjs

The browser suite creates its own temporary database, web folder, and Edge
profile, then removes them. It runs the page on http://localhost and the ad
server on http://127.0.0.1. It covers:
- All four image zones (main, mobile, articles, sidebar) loaded cross-site.
  Each ad shows the expected image, links to the click tracker, opens a new
  tab, redirects to the destination page, and records one click.
- ad-slot.js switching a responsive iframe from main to mobile and back at
  1000 px and 500 px, with the right image and height. It also checks an
  existing iframe with a src attribute keeps its other query values.
- Video overlay cases: no active video ad, a wrong-origin close message
  that is ignored, a real Skip click, and playback to the end. The page
  video shows again in each closing case.

Set PHP_BINARY, EDGE_PATH, FM_TEST_WEB_ROOT, FM_TEST_DB_HOST, FM_TEST_DB_USER,
or FM_TEST_DB_PASS to override local defaults. The browser suite is optional
because it needs a real browser and local web server.

Optional editor iframe checks (local XAMPP Apache, installed site, PHP CLI,
and Microsoft Edge):
node tests/browser/editor-iframe-tests.mjs

The editor test uses a temporary router file to open the real edit page as a
test admin. It does not save content. It removes the router and Edge profile
when done. It covers:
- Article Ad toolbar insert and its round trip through HTML Source.
- Pasted iframes keep every attribute and size through HTML Source and the
  Visual Editor, including a sidebar ad iframe that must not become an
  articles ad.
- Video iframes keep class ql-video and allow settings.
- Iframes without src are kept.
- The [video-ad] shortcode survives the round trip.
- Visual form submit keeps the iframe markup.

Set FM_TEST_SITE_URL, PHP_BINARY, or EDGE_PATH to override local defaults.

TROUBLESHOOTING
---------------
- 400 Invalid zone: check the zone name in the URL. Use main, mobile,
  articles, sidebar or video.
- 404 or page not found: the ad-system path is wrong. Open the ad URL
  directly in a browser. Check FM_ADS_BASE_PATH and the folder location.
- Image iframe is blank: no eligible ad is available. Check that the ad is
  active and approved, has the correct type and zone, is inside its dates,
  has budget and wallet money, and matches the visitor state if targeted.
- Video ad does not appear: check that the wrapper has data-video-ad-src,
  that it holds a supported video, that the page had the wrapper when it
  loaded, and that video-overlay.js loaded once without a CSP or ad blocker
  error. Confirm the page source has the full HTTPS URL.
- Video ad does not close after Skip or end: check that video-overlay.js is
  on the page and loads from your FM CMS origin. Check the console for
  errors. Do not proxy or redirect the ad iframe through another origin,
  because the close message origin check will reject it. Use the full URL
  of your FM CMS install in data-video-ad-src.
- Video wrapper is in the wrong place or size: the script creates a 16:9
  box with a maximum width of 854 px and centers it. Adjust the wrapper or
  its parent with your page CSS. The script sets the page video to 100%
  width and height inside that box.
- Main/mobile iframe does not switch: load ad-slot.js once, remove src from
  the responsive iframe, keep data-ad-src on that iframe, and check
  data-ad-breakpoint and the two zone names.
- WordPress page lost the overlay code: caching or minify plugins may strip
  data attributes or move scripts. Clear the cache and check the final HTML.
- Frame is blocked on HTTPS: use an HTTPS FM CMS address and check CSP and
  frame-ancestors rules on both sites.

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

STRIPE WEBHOOKS
---------------
The Stripe webhook at /ad-system/stripe-webhook.php must receive both
checkout.session.completed and payment_intent.succeeded events. Duplicate
deliveries do not add a second wallet credit. See ad-system/SETUP.md.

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

FIREWALL (FM CMS FIREWALL)
--------------------------
FM CMS includes FM CMS Firewall, a GPL derivative of NinjaFirewall
(NinjaFirewall (c) NinTechNet, https://nintechnet.com/). The firewall folder
keeps the original GNU GPL v3 license at firewall/license.txt. Changes made
for FM CMS are listed in firewall/NOTICE.txt. All firewall features are
unlocked and no license key or remote update service is required.

SETUP IN THE DASHBOARD
1. Sign in to Admin and open the Firewall page.
2. Click Initialize Firewall. This creates the local firewall configuration,
   connects the firewall console login to the CMS admin account and adds
   your current IP to the administrator whitelist.
3. Choose a loader for your host:
   - .htaccess: use on Apache with PHP as a module (XAMPP and many shared
     hosts).
   - .user.ini: use on PHP-FPM, CGI or FastCGI hosts (cPanel, LiteSpeed and
     most live hosts). Do not use .htaccess php_value on PHP-FPM.
4. Click Install .htaccess Loader or Install .user.ini Loader, then click
   Test Firewall. The test passes when the firewall is active.
5. Open Firewall Console and sign in with the same username and password as
   the CMS admin account. Change the CMS password on Admin > Password to
   keep the console login in sync.

The Dashboard installer keeps your existing .htaccess rules and only adds or
replaces the block between the FM CMS Firewall markers. Removing a loader
stops the firewall from starting; the firewall files stay in firewall/.

The .htaccess and .user.ini loader blocks contain only relative names.
The Dashboard writes the host-specific engine path to a runtime guard file
named .fm-cms-firewall-loader.php in the host document root (public_html or
htdocs). That runtime file is generated per host and is not committed or
shipped. The .htaccess block checks that the guard file exists before it sets
auto_prepend_file. The .user.ini block points to the shipped fm-cms-loader.php
file, which loads the runtime guard only when both the guard and
firewall/firewall.php exist. A second copy of fm-cms-loader.php in firewall/
acts as an include_path fallback if one copy is missing. If the guard file,
the runtime guard target, or firewall/firewall.php is missing, the site still
loads without the firewall and does not stop with a PHP fatal error. Reinstall
the loader from Admin > Firewall after moving the site. Add
.fm-cms-firewall-loader.php to your backup and migration checks when you
move to a new host, or simply run Install again on the new host.

ADMINISTRATOR ACCESS AND LOCKOUT RECOVERY
- The administrator IP whitelist is stored in firewall/conf/admin-whitelist.php
  (one IP or CIDR range per line). Whitelisted IPs bypass every firewall rule.
- Admin > Firewall lets you add or remove IPs and has a button to whitelist
  your current IP. Keep at least one admin IP or IP range in the list.
- The CMS login page /admin/login.php is always allowed through the firewall.
  A successful CMS admin login also sets a signed bypass cookie for /admin/
  and /firewall/, so an admin can reach the Dashboard even if their IP changes.
  The cookie is cleared on logout and refreshed when the password changes.
- If the Dashboard is blocked, sign in again at /admin/login.php. From the
  Dashboard, whitelist your current IP. If you cannot reach the Dashboard at
  all, edit firewall/conf/admin-whitelist.php and add your IP, or remove the
  # BEGIN FM CMS Firewall ... # END FM CMS Firewall block from .htaccess or
  .user.ini to stop the loader, then fix the whitelist and reinstall the
  loader. On Apache with mod_php, a missing guard file also makes the
  .htaccess block skip auto_prepend safely.

Firewall pages in the console include Access Control, File Guard, Web Filter,
Live Log, Centralized Logging, Firewall Log, Rules Editor and the firewall
options and policies. The firewall configuration, logs and bypass key are
runtime files and are not part of the source package.

MODSECURITY ON THE HOST (OPTIONAL, FOR TECHNICAL USERS)
-------------------------------------------------------
FM CMS Firewall runs inside PHP. ModSecurity runs at the web server before
PHP and is a useful extra layer on a good host. Ask the host for Apache
ModSecurity with the OWASP Core Rule Set (CRS).

- Start with SecRuleEngine DetectionOnly for 7 to 14 days. Review the audit
  log, add narrow exclusions, then switch to SecRuleEngine On.
- Use CRS paranoia level 1 and the default anomaly score threshold first.
- Inspect request bodies with limits that fit uploads:
  SecRequestBodyAccess On, SecRequestBodyNoFilesLimit 131072,
  SecRequestBodyLimit 33554432, SecRequestBodyInMemoryLimit 262144.
- Keep response body inspection off and allow GET POST HEAD OPTIONS.
- Do not turn ModSecurity off for the whole site or a whole endpoint. Exclude
  only the rule ID and field shown in the logs.
- Tune likely false-block areas: /admin/ rich text editor, media and video
  uploads, /contact.php, /ad-system/serve-ad.php and click-ad.php,
  /firewall/, backup download and honeypot.php.
- Do not log full POST bodies for login, contact or ad forms. Ask for audit
  log access, short log retention and a fast rule-disable process.
- Test admin login, page edit, uploads, contact form, ad serve/click, firewall
  console and backup download in detection mode before blocking.

See firewall/MODSECURITY.txt for a short checklist to give the host.
A ready-to-adapt sample rule pack is in
firewall/modsecurity/fm-cms-modsecurity.conf.sample. It starts in
DetectionOnly mode, sets upload-friendly body limits, blocks direct access to
firewall private folders, and removes only the CMS editor "content" field from
CRS XSS rules on edit-page.php. Change the /FM-CMS path prefix, audit log path
and CRS rule IDs to match the host. Add more exclusions only after the audit
log shows a real false block. For the live loader/receiver checks, run
php tests/firewall-http-tests.php against a local or test site.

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
