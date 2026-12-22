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
ad-system/cron.php. The Windows task "FM-CMS Ad Server Cron" runs it every
5 minutes with:

C:\xampp\php\php.exe C:\xampp\htdocs\FM-CMS\ad-system\cron.php

See ad-system/SETUP.md for email and Stripe setup.

CREDITS
-------
Created for Family Market by Dannie Jackson (Kentucky).
Layout inspired by the original Family Market landing page design.
Version 1.0.0
