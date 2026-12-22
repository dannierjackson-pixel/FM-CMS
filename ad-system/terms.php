<?php
/**
 * Family Market CMS - Client Ad Server
 * Advertiser terms of service page.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

$pageTitle  = 'Terms of Service';
$activePage = '';
$pageUser   = null;
require __DIR__ . '/header.php';
?>
<h1>Terms of Service</h1>
<p class="note">Last updated: December 2026. Review this text and replace it with your own terms before you take live payments.</p>

<h2>1. Accounts</h2>
<p>You need an advertiser account to submit ads and add funds. Keep your password private. You are responsible for what is posted under your account. Tell the site owner at once if you think someone else used your account.</p>

<h2>2. Ad review</h2>
<p>The site owner reviews every ad before it runs. An ad can be rejected, paused, or removed if it breaks these terms, the law, or the site's rules. Ads must not be false or misleading, and must not link to malware, hate, adult content, or illegal products.</p>

<h2>3. Budgets, end dates, and spending</h2>
<p>Each ad can have a daily budget, a total budget, and an end date. An ad pauses when a budget is reached, the end date passes, or the wallet balance is empty. Impressions and clicks are counted with simple bot filtering and per-visitor limits.</p>

<h2>4. Payment and wallet</h2>
<p>You add funds to your wallet through Stripe Checkout. Card details are entered on Stripe's secure page and are not stored on this site. Amounts in the wallet are used to pay for ad impressions and clicks at the rates shown in the ad server.</p>

<h2>5. Automatic top-up</h2>
<p>If you save a card and turn on automatic top-up, the saved card is charged the amount you chose when the wallet balance is at or below the low balance level. You can turn automatic top-up off or replace the saved card in your account at any time, and you can revoke the card with Stripe.</p>

<h2>6. Removal and suspension</h2>
<p>The site owner can pause or remove an ad, or suspend an account, for abuse, fraud, or unpaid charges. You can delete your ads or ask for your account to be closed at any time.</p>

<h2>7. Limits of liability</h2>
<p>The ad server is provided as it is. The site owner is not liable for lost sales, lost profit, or missed ads caused by downtime, budget limits, or ad review actions.</p>

<h2>8. Contact</h2>
<p>Questions about these terms go to the site owner.</p>
<?php require __DIR__ . '/footer.php'; ?>
