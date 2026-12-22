<?php
/**
 * Family Market CMS - Client Ad Server
 * Advertiser privacy policy page.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

$pageTitle  = 'Privacy Policy';
$activePage = '';
$pageUser   = null;
require __DIR__ . '/header.php';
?>
<h1>Privacy Policy</h1>
<p class="note">Last updated: December 2026. Review this text and replace it with your own policy before you take live payments.</p>

<h2>What we collect</h2>
<ul>
    <li>Account details: display name, email address, password hash, website URL, and sign-up IP address.</li>
    <li>Ad details: ad name, text, image or video files, destination URL, budgets, and end date.</li>
    <li>Wallet and payment records: top-up amounts, Stripe references, automatic top-up attempts, and ad spending.</li>
    <li>Ad statistics: impression and click counts, daily totals, and alert history.</li>
</ul>

<h2>Payment card data</h2>
<p>Card payments use Stripe Checkout. Card details go to Stripe, not to this site. This site stores only a Stripe customer ID, a saved payment method ID, and the card brand and last four digits.</p>

<h2>How we use the data</h2>
<p>We use the data to run your account, review and show your ads, charge your wallet, send alert emails, and keep records. We do not sell your data.</p>

<h2>Cookies and sessions</h2>
<p>This site uses session cookies to keep you signed in and to count views and clicks per visitor. It does not use advertising tracking cookies.</p>

<h2>Who we share it with</h2>
<p>Stripe (payments) and the site's mail service (alert and contact emails) receive only what they need to do their part.</p>

<h2>State targeting and visitor IP addresses</h2>
<p>Ads can target US states and Canadian provinces. State targeting is off by default. When it is on, the ad server may send a visitor's IP address to ipwho.is, a free geo lookup service, to find the visitor's state or province. To turn this off, set ADS_GEO_LOOKUP to none in ad-system/ads-config.php, or set FM_ADS_GEO_LOOKUP=none in the environment. With it off, no IP address is sent to ipwho.is and targeted ads do not show.</p>

<h2>Your choices</h2>
<p>You can update your details in My account, turn off automatic top-up, delete your ads, and ask the site owner to close your account and remove your data.</p>

<h2>Contact</h2>
<p>Send privacy questions to the site owner through the site contact page.</p>
<?php require __DIR__ . '/footer.php'; ?>
