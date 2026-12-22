/*!
 * Family Market CMS - Automatic video ad overlay
 * Covers the first embedded video in a page or post with one video ad slot.
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
(function () {
    'use strict';

    if (window.fmadsVideoOverlayInit) {
        return;
    }
    window.fmadsVideoOverlayInit = true;

    function start() {
        var content = document.querySelector('.entry-content');
        if (!content) {
            return;
        }

        // A manual [video-ad] shortcode or an earlier slot already owns the video ad.
        if (window.fmadsVideoAdShown || document.querySelector('.fmads-video-ad-slot')) {
            return;
        }

        var adSrc = content.getAttribute('data-video-ad-src') || '';
        if (!adSrc) {
            return;
        }

        var candidates = content.querySelectorAll(
            'video, iframe.ql-video, ' +
            'iframe[src*="youtube.com"], iframe[src*="youtube-nocookie.com"], ' +
            'iframe[src*="youtu.be"], iframe[src*="vimeo.com"], ' +
            'iframe[src*="dailymotion.com"], iframe[src*="facebook.com/plugins/video"], ' +
            '.video-container iframe, .video-container video'
        );
        var video = null;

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
            video = node;
            break;
        }

        if (!video) {
            return;
        }

        window.fmadsVideoAdShown = true;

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
