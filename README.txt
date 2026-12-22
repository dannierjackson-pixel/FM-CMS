Family Market CMS
=================

A simple, installable PHP + SQLite content management system.
Designed as a clean, responsive business / blog website builder.
Includes a client ad server in the ad-system/ folder.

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
ad-system/cron.php every 5 minutes. The Windows task "FM-CMS Ad Server
Cron" starts it through a hidden wrapper, so no black window opens:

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

EMAIL SENDING (SMTP)
--------------------
Add SMTP details in Admin > Settings > Contact Form & Email to send contact
messages through a real mail server. Without an SMTP host, the CMS uses PHP
mail(). Ad server alert emails use ADS_SMTP_HOST, ADS_SMTP_PORT,
ADS_SMTP_SECURE, ADS_SMTP_USER and ADS_SMTP_PASS in ads-config.local.php.

CREDITS
-------
Created for Family Market by Dannie Jackson (Kentucky).
Layout inspired by the original Family Market landing page design.
Version 1.0.0
