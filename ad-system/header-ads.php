<!--
 * Family Market CMS
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
-->
<meta name="viewport" content="width=device-width, initial-scale=1">
<iframe
    id="adFrame"
    class="ad-frame"
    scrolling="no"
    loading="lazy">
    width="100%"
</iframe>

<script>
const frame = document.getElementById('adFrame');

if (window.innerWidth < 768) {
    frame.src = '/FM-CMS/ad-system/serve-ad.php?zone=mobile';
    frame.style.height = '165px';
} else {
    frame.src = '/FM-CMS/ad-system/serve-ad.php?zone=main';
    frame.style.height = '170px';
    frame.style.width = "100%"
}
</script>