/*!
 * Family Market CMS - Automatic video ad overlay
 * Covers the first embedded video in a container with data-video-ad-src.
 * Works on FM CMS pages and on other sites that include this script.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
(function () {
    'use strict';

    if (window.fmadsVideoOverlayInit) {
        return;
    }
    window.fmadsVideoOverlayInit = true;

    var activeAdOrigin = '';

    function originFor(src) {
        try {
            return new URL(src, window.location.href).origin;
        } catch (error) {
            return '';
        }
    }

    function removeActiveSlot() {
        var slot = document.querySelector('.fmads-video-ad-slot');
        if (slot && slot.parentNode) {
            slot.parentNode.removeChild(slot);
        }
    }

    // The ad iframe sends this message when an ad ends, is skipped, or is not available.
    window.addEventListener('message', function (event) {
        if (!activeAdOrigin || event.origin !== activeAdOrigin) {
            return;
        }
        var data = event.data;
        if (!data || typeof data !== 'object' || data.type !== 'fmads-video-ad-close') {
            return;
        }
        removeActiveSlot();
    });

    function findFirstVideo(content) {
        var candidates = content.querySelectorAll(
            'video, iframe.ql-video, ' +
            'iframe[src*="youtube.com"], iframe[src*="youtube-nocookie.com"], ' +
            'iframe[src*="youtu.be"], iframe[src*="vimeo.com"], ' +
            'iframe[src*="dailymotion.com"], iframe[src*="facebook.com/plugins/video"], ' +
            '.video-container iframe, .video-container video'
        );

        for (var i = 0; i < candidates.length; i++) {
            var node = candidates[i];
            if (node.closest && node.closest('.fmads-video-ad-slot')) {
                continue;
            }
            if (node.tagName === 'IFRAME') {
                var src = node.getAttribute('src') || '';
                if (!src || src.indexOf('serve-ad.php') !== -1) {
                    continue;
                }
            }
            return node;
        }
        return null;
    }

    function start() {
        // A manual [video-ad] shortcode or an earlier slot already owns the video ad.
        if (window.fmadsVideoAdShown || document.querySelector('.fmads-video-ad-slot')) {
            return;
        }

        // Work with the CMS .entry-content block and any other chosen container.
        var containers = document.querySelectorAll('[data-video-ad-src]');
        var content = null;
        var adSrc = '';
        var video = null;

        for (var c = 0; c < containers.length; c++) {
            content = containers[c];
            adSrc = (content.getAttribute('data-video-ad-src') || '').trim();
            if (!adSrc) {
                continue;
            }
            video = findFirstVideo(content);
            if (video) {
                break;
            }
        }

        if (!video || !content || !adSrc) {
            return;
        }

        window.fmadsVideoAdShown = true;
        activeAdOrigin = originFor(adSrc);

        var wrap = document.createElement('div');
        wrap.className = 'fmads-video-ad-wrap';
        wrap.style.cssText = 'position:relative;width:100%;max-width:854px;aspect-ratio:16/9;margin:20px auto;background:#000;overflow:hidden;';
        video.parentNode.insertBefore(wrap, video);
        wrap.appendChild(video);

        video.style.cssText += ';display:block;width:100%;height:100%;border:0;';
        if (video.tagName === 'VIDEO') {
            video.style.objectFit = 'contain';
            video.style.background = '#000';
            video.controls = true;
        }

        var slot = document.createElement('div');
        slot.className = 'fmads-video-ad-slot';
        slot.setAttribute('style', 'position:absolute;top:0;left:0;width:100%;height:100%;z-index:2;background:#000;overflow:hidden;');

        var frame = document.createElement('iframe');
        frame.src = adSrc;
        frame.title = 'Video advertisement';
        frame.setAttribute('allow', 'autoplay; fullscreen');
        frame.setAttribute('allowfullscreen', '');
        frame.setAttribute('scrolling', 'no');
        frame.style.cssText = 'display:block;width:100%;height:100%;border:0;';
        slot.appendChild(frame);
        wrap.appendChild(slot);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
