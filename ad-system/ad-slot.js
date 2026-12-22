/*!
 * FM Client Ad Server - responsive zone switch
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 *
 * Purpose: one ad iframe, two zones. The script keeps the frame on its
 * desktop zone for wide screens and switches to the mobile zone for narrow
 * screens. Main and Articles iframes switch automatically. Sidebar and video
 * iframes are left unchanged.
 *
 * How to use it on a page that holds the ad frame:
 *
 *   <iframe data-ad-src="/FM-CMS/ad-system/serve-ad.php?zone=main"
 *           data-desktop-zone="main" data-mobile-zone="mobile"
 *           title="Advertisement" loading="lazy"
 *           style="border:0;width:100%;height:250px;"></iframe>
 *   <script src="/FM-CMS/ad-system/ad-slot.js" defer></script>
 *
 * The responsive frame has no src at first. The script sets src to the
 * correct zone before the frame loads, so a narrow screen never requests a
 * desktop ad first. Do not put a src on a responsive frame.
 *
 * Optional frame settings (add to the iframe tag):
 *   data-ad-src="/FM-CMS/ad-system/serve-ad.php?zone=main"
 *                                 desktop-zone address (required when src is empty)
 *   data-desktop-zone="main"      zone for wide screens
 *   data-mobile-zone="mobile"     zone for narrow screens (default: mobile)
 *   data-ad-breakpoint="768"      px width where it swaps (default: 768)
 *
 * Existing iframes with a src and zone=main or zone=articles also switch
 * without the data attributes. The frame address keeps any other query values,
 * so only "zone" changes. The frame reloads only when the screen crosses the
 * breakpoint.
 */
(function () {
    'use strict';

    if (window.fmadsAdSlotInit) {
        return;
    }
    window.fmadsAdSlotInit = true;

    var FRAME_SELECTOR = 'iframe[src*="serve-ad.php"], iframe[data-ad-src*="serve-ad.php"]';
    var DEFAULT_BREAKPOINT = 768;
    var RESPONSIVE_ZONES = { main: true, articles: true };

    function breakpointFor(frame) {
        var raw = parseInt(frame.getAttribute('data-ad-breakpoint'), 10);
        return (isFinite(raw) && raw > 200) ? raw : DEFAULT_BREAKPOINT;
    }

    function modeFor(frame) {
        var limit = breakpointFor(frame) - 1;
        return window.matchMedia('(max-width: ' + limit + 'px)').matches ? 'mobile' : 'desktop';
    }

    function desktopZoneFor(frame, url) {
        var zone = frame.getAttribute('data-desktop-zone');
        if (zone) {
            return zone;
        }

        zone = url.searchParams.get('zone') || '';
        if (RESPONSIVE_ZONES[zone]) {
            frame.setAttribute('data-desktop-zone', zone);
            return zone;
        }

        return '';
    }

    function replaceZone(src, zone) {
        var encoded = encodeURIComponent(zone);
        if (/([?&]zone=)[^&]*/.test(src)) {
            return src.replace(/([?&]zone=)[^&]*/, '$1' + encoded);
        }
        return src + (src.indexOf('?') === -1 ? '?' : '&') + 'zone=' + encoded;
    }

    function applyFrame(frame) {
        var src = frame.getAttribute('data-ad-src') || frame.getAttribute('src') || '';
        var url;

        try {
            url = new URL(src, window.location.href);
        } catch (error) {
            return;
        }

        var desktopZone = desktopZoneFor(frame, url);
        var mobileZone = frame.getAttribute('data-mobile-zone') || '';

        if (!desktopZone || (!mobileZone && !RESPONSIVE_ZONES[desktopZone])) {
            return;
        }

        mobileZone = mobileZone || 'mobile';
        var zone = modeFor(frame) === 'mobile' ? mobileZone : desktopZone;
        var target = replaceZone(src, zone);

        if ((frame.getAttribute('src') || '') === target) {
            return;
        }

        frame.src = target;
        if (frame.getAttribute('data-mobile-height') && zone === mobileZone) {
            var mh = parseInt(frame.getAttribute('data-mobile-height'), 10);
            if (isFinite(mh) && mh > 0) {
                frame.style.height = mh + 'px';
            }
        } else if (frame.getAttribute('data-desktop-height') && zone === desktopZone) {
            var dh = parseInt(frame.getAttribute('data-desktop-height'), 10);
            if (isFinite(dh) && dh > 0) {
                frame.style.height = dh + 'px';
            }
        }
    }

    function watchFrame(frame) {
        if (frame.getAttribute('data-fmads-watch') === '1' || typeof window.matchMedia !== 'function') {
            return;
        }
        frame.setAttribute('data-fmads-watch', '1');

        var query = window.matchMedia('(max-width: ' + (breakpointFor(frame) - 1) + 'px)');
        if (typeof query.addEventListener === 'function') {
            query.addEventListener('change', onResize);
        } else if (typeof query.addListener === 'function') {
            query.addListener(onResize);
        }
    }

    function update() {
        var frames = document.querySelectorAll(FRAME_SELECTOR);
        var i;

        for (i = 0; i < frames.length; i++) {
            watchFrame(frames[i]);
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
        window.addEventListener('pageshow', update);
        window.setInterval(update, 500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
