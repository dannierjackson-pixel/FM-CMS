/*!
 * FM Client Ad Server - responsive zone switch
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 *
 * Purpose: one ad iframe, two zones. The script keeps the frame on the
 * "main" zone for wide screens and on the "mobile" zone for narrow screens.
 *
 * How to use it on a CMS page that holds the ad frame:
 *
 *   <iframe src="/ad-system/serve-ad.php?zone=main"
 *           title="Advertisement" loading="lazy"
 *           style="border:0;width:100%;height:250px;"></iframe>
 *   <script src="/ad-system/ad-slot.js" defer></script>
 *
 * Optional frame settings (add to the iframe tag):
 *   data-desktop-zone="main"      zone for wide screens   (default: main)
 *   data-mobile-zone="mobile"     zone for narrow screens (default: mobile)
 *   data-ad-breakpoint="768"      px width where it swaps (default: 768)
 *
 * The frame address keeps any other query values, so only "zone" changes.
 * The frame reloads only when the screen crosses the breakpoint.
 */
(function () {
    'use strict';

    var FRAME_SELECTOR = 'iframe[src*="serve-ad.php"]';
    var DEFAULT_BREAKPOINT = 768;

    function breakpointFor(frame) {
        var raw = parseInt(frame.getAttribute('data-ad-breakpoint'), 10);
        return (isFinite(raw) && raw > 200) ? raw : DEFAULT_BREAKPOINT;
    }

    function modeFor(frame) {
        var limit = breakpointFor(frame) - 1;
        return window.matchMedia('(max-width: ' + limit + 'px)').matches ? 'mobile' : 'desktop';
    }

    function zoneFor(frame, mode) {
        if (mode === 'mobile') {
            return frame.getAttribute('data-mobile-zone') || 'mobile';
        }
        return frame.getAttribute('data-desktop-zone') || 'main';
    }

    function applyFrame(frame) {
        var zone = zoneFor(frame, modeFor(frame));
        var url;

        try {
            url = new URL(frame.getAttribute('src'), window.location.href);
        } catch (error) {
            return;
        }

        if (url.searchParams.get('zone') === zone) {
            return;
        }

        url.searchParams.set('zone', zone);
        frame.src = url.toString();
    }

    function update() {
        var frames = document.querySelectorAll(FRAME_SELECTOR);
        var i;

        for (i = 0; i < frames.length; i++) {
            applyFrame(frames[i]);
        }
    }

    var timer = null;

    function onResize() {
        if (timer) {
            window.clearTimeout(timer);
        }
        timer = window.setTimeout(update, 150);
    }

    function start() {
        update();
        window.addEventListener('resize', onResize, { passive: true });
        window.addEventListener('orientationchange', onResize);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
