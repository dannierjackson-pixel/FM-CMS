<?php
/**
 * Family Market CMS - PWA Builder helpers
 * Developer Dannie R Jackson Copyright 2026
 * All Rights Reserved.
 */
declare(strict_types=1);

function cms_pwa_root(): string
{
    return dirname(__DIR__);
}

function cms_pwa_icon_dir(): string
{
    return cms_pwa_root() . '/pwa-icons';
}

function cms_pwa_manifest_path(): string
{
    return cms_pwa_root() . '/manifest.webmanifest';
}

function cms_pwa_service_worker_path(): string
{
    return cms_pwa_root() . '/sw.js';
}

function cms_pwa_offline_path(): string
{
    return cms_pwa_root() . '/offline.html';
}

function cms_pwa_base_path(): string
{
    $path = (string) parse_url(SITE_URL ?? '', PHP_URL_PATH);
    $path = rtrim(str_replace('\\', '/', $path), '/');
    return $path === '' ? '' : $path;
}

function cms_pwa_default_start_url(): string
{
    $base = cms_pwa_base_path();
    return $base === '' ? '/' : $base . '/';
}

/** @return list<int> */
function cms_pwa_icon_sizes(): array
{
    return [16, 32, 48, 57, 60, 72, 76, 96, 114, 120, 144, 152, 167, 180, 192, 256, 384, 512];
}

/** @return list<int> */
function cms_pwa_apple_icon_sizes(): array
{
    return [57, 60, 72, 76, 114, 120, 152, 167, 180];
}

/** @return list<int> */
function cms_pwa_maskable_sizes(): array
{
    return [192, 512];
}

/** @return array<string, mixed>|null */
function cms_pwa_read_manifest(): ?array
{
    $file = cms_pwa_manifest_path();
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string) @file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

function cms_pwa_is_valid_local_path(string $path): bool
{
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
        return false;
    }
    if (preg_match('~[\x00-\x1f\\\\]~', $path)) {
        return false;
    }
    return !preg_match('~(^|/)\.\.?(/|$)~', $path);
}

/** @return array{ok: bool, error: string, width: int, height: int, mime: string} */
function cms_pwa_icon_info(string $path): array
{
    if (!is_file($path)) {
        return ['ok' => false, 'error' => 'Icon file not found.', 'width' => 0, 'height' => 0, 'mime' => ''];
    }
    $info = @getimagesize($path);
    if (!$info || empty($info[0]) || empty($info[1])) {
        return ['ok' => false, 'error' => 'The icon is not a valid image.', 'width' => 0, 'height' => 0, 'mime' => ''];
    }
    $width = (int) $info[0];
    $height = (int) $info[1];
    $mime = (string) ($info['mime'] ?? '');
    if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
        return ['ok' => false, 'error' => 'The icon must be a PNG, JPG, or WebP image.', 'width' => $width, 'height' => $height, 'mime' => $mime];
    }
    if ($width < 512 || $height < 512) {
        return ['ok' => false, 'error' => 'The icon must be at least 512x512 pixels.', 'width' => $width, 'height' => $height, 'mime' => $mime];
    }
    if ($width !== $height) {
        return ['ok' => false, 'error' => 'The icon must be square (equal width and height).', 'width' => $width, 'height' => $height, 'mime' => $mime];
    }
    return ['ok' => true, 'error' => '', 'width' => $width, 'height' => $height, 'mime' => $mime];
}

/** @return array{0: int, 1: int, 2: int} */
function cms_pwa_hex_to_rgb(string $hex): array
{
    $hex = ltrim(trim($hex), '#');
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
        return [0, 0, 0];
    }
    return [
        (int) hexdec(substr($hex, 0, 2)),
        (int) hexdec(substr($hex, 2, 2)),
        (int) hexdec(substr($hex, 4, 2)),
    ];
}

/** @return resource|\GdImage|false */
function cms_pwa_load_icon(string $path, string $mime)
{
    $image = match ($mime) {
        'image/png' => @imagecreatefrompng($path),
        'image/jpeg' => @imagecreatefromjpeg($path),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
        default => false,
    };
    if ($image && function_exists('imageistruecolor') && !imageistruecolor($image) && function_exists('imagepalettetotruecolor')) {
        imagepalettetotruecolor($image);
    }
    return $image;
}

/**
 * Write one square PNG icon at the requested size.
 * With a background color, pad to 80% so Android maskable icons keep their safe zone.
 *
 * @param resource|\GdImage $source
 */
function cms_pwa_write_icon($source, int $sourceWidth, int $sourceHeight, int $size, string $destPath, ?string $backgroundHex = null): bool
{
    $canvas = imagecreatetruecolor($size, $size);
    if (!$canvas) {
        return false;
    }
    if ($backgroundHex === null) {
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $size - 1, $size - 1, $transparent);
        $target = $size;
    } else {
        [$r, $g, $b] = cms_pwa_hex_to_rgb($backgroundHex);
        $background = imagecolorallocate($canvas, $r, $g, $b);
        imagefilledrectangle($canvas, 0, 0, $size - 1, $size - 1, $background);
        imagealphablending($canvas, true);
        $target = max(1, (int) round($size * 0.8));
    }
    $offset = (int) floor(($size - $target) / 2);
    imagecopyresampled($canvas, $source, $offset, $offset, 0, 0, $target, $target, $sourceWidth, $sourceHeight);
    if ($backgroundHex === null) {
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
    }
    $ok = imagepng($canvas, $destPath, 9);
    imagedestroy($canvas);
    return $ok;
}

/**
 * Build the manifest, service worker, offline page, and all app icons.
 *
 * @param array<string, mixed> $settings
 * @return array{manifest: array<string, mixed>, icons: list<string>, files: array<string, string>}
 */
function cms_pwa_build_assets(array $settings, string $sourceIconPath): array
{
    $settings = array_merge([
        'app_name' => 'My App',
        'short_name' => 'My App',
        'description' => '',
        'theme_color' => '#8B0000',
        'background_color' => '#ffffff',
        'start_url' => cms_pwa_default_start_url(),
        'scope' => cms_pwa_default_start_url(),
        'display' => 'standalone',
        'orientation' => 'any',
    ], $settings);

    if (!function_exists('imagecreatetruecolor')) {
        throw new RuntimeException('PHP GD image support is required to resize the PWA icon.');
    }

    $info = cms_pwa_icon_info($sourceIconPath);
    if (!$info['ok']) {
        throw new RuntimeException($info['error']);
    }

    $root = cms_pwa_root();
    $iconDir = cms_pwa_icon_dir();
    if (!is_dir($iconDir) && !@mkdir($iconDir, 0755, true) && !is_dir($iconDir)) {
        throw new RuntimeException('Could not create the pwa-icons folder.');
    }
    if (!is_writable($root) || !is_writable($iconDir)) {
        throw new RuntimeException('The site root and pwa-icons folder must be writable.');
    }

    $source = cms_pwa_load_icon($sourceIconPath, $info['mime']);
    if (!$source) {
        throw new RuntimeException('Could not read the uploaded icon image.');
    }
    $sourceWidth = imagesx($source);
    $sourceHeight = imagesy($source);

    try {
        $sourceDest = $iconDir . '/source.png';
        imagealphablending($source, false);
        imagesavealpha($source, true);
        if (!imagepng($source, $sourceDest, 9)) {
            throw new RuntimeException('Could not save the source PWA icon.');
        }

        $generatedIcons = [];
        foreach (cms_pwa_icon_sizes() as $size) {
            $name = 'icon-' . $size . '.png';
            if (!cms_pwa_write_icon($source, $sourceWidth, $sourceHeight, $size, $iconDir . '/' . $name)) {
                throw new RuntimeException('Could not create the ' . $size . ' pixel app icon.');
            }
            $generatedIcons[] = 'pwa-icons/' . $name;
        }
        foreach (cms_pwa_maskable_sizes() as $size) {
            $name = 'maskable-' . $size . '.png';
            if (!cms_pwa_write_icon($source, $sourceWidth, $sourceHeight, $size, $iconDir . '/' . $name, (string) $settings['background_color'])) {
                throw new RuntimeException('Could not create the ' . $size . ' pixel maskable app icon.');
            }
            $generatedIcons[] = 'pwa-icons/' . $name;
        }
    } finally {
        imagedestroy($source);
    }

    $manifestIcons = [];
    foreach (cms_pwa_icon_sizes() as $size) {
        $manifestIcons[] = [
            'src' => 'pwa-icons/icon-' . $size . '.png',
            'sizes' => $size . 'x' . $size,
            'type' => 'image/png',
            'purpose' => 'any',
        ];
    }
    foreach (cms_pwa_maskable_sizes() as $size) {
        $manifestIcons[] = [
            'src' => 'pwa-icons/maskable-' . $size . '.png',
            'sizes' => $size . 'x' . $size,
            'type' => 'image/png',
            'purpose' => 'maskable',
        ];
    }

    $manifest = [
        'name' => (string) $settings['app_name'],
        'short_name' => (string) $settings['short_name'],
        'description' => (string) $settings['description'],
        'id' => (string) $settings['start_url'],
        'start_url' => (string) $settings['start_url'],
        'scope' => (string) $settings['scope'],
        'display' => (string) $settings['display'],
        'orientation' => (string) $settings['orientation'],
        'theme_color' => (string) $settings['theme_color'],
        'background_color' => (string) $settings['background_color'],
        'icons' => $manifestIcons,
    ];

    $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($manifestJson === false || file_put_contents(cms_pwa_manifest_path(), $manifestJson . "\n") === false) {
        throw new RuntimeException('Could not write manifest.webmanifest.');
    }

    $cacheName = 'fmcms-pwa-' . substr(sha1($manifestJson . microtime(true)), 0, 12);
    if (file_put_contents(cms_pwa_service_worker_path(), cms_pwa_service_worker_source($cacheName)) === false) {
        throw new RuntimeException('Could not write sw.js.');
    }
    if (file_put_contents(cms_pwa_offline_path(), cms_pwa_offline_html($settings)) === false) {
        throw new RuntimeException('Could not write offline.html.');
    }

    return [
        'manifest' => $manifest,
        'icons' => $generatedIcons,
        'files' => [
            'manifest.webmanifest' => cms_pwa_manifest_path(),
            'sw.js' => cms_pwa_service_worker_path(),
            'offline.html' => cms_pwa_offline_path(),
        ],
    ];
}

function cms_pwa_service_worker_source(string $cacheName): string
{
    $template = <<<'JS'
const CACHE_NAME = __CACHE_NAME__;
const PRECACHE = [
    './',
    './offline.html',
    './pwa-icons/icon-180.png',
    './pwa-icons/icon-192.png',
    './pwa-icons/icon-512.png'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }
    // Keep admin and ad server pages out of the app cache.
    if (/\/(admin|ad-system)\//.test(url.pathname)) {
        return;
    }
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    const copy = response.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
                    return response;
                })
                .catch(async () => (await caches.match(request)) || (await caches.match('./offline.html')))
        );
        return;
    }
    if (['style', 'script', 'image', 'font'].includes(request.destination)) {
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
                }
                return response;
            }))
        );
    }
});
JS;
    return str_replace('__CACHE_NAME__', var_export($cacheName, true), $template) . "\n";
}

/** @param array<string, mixed> $settings */
function cms_pwa_offline_html(array $settings): string
{
    $name = htmlspecialchars((string) ($settings['app_name'] ?? 'Site'), ENT_QUOTES, 'UTF-8');
    $theme = htmlspecialchars((string) ($settings['theme_color'] ?? '#8B0000'), ENT_QUOTES, 'UTF-8');
    $start = htmlspecialchars((string) ($settings['start_url'] ?? '/'), ENT_QUOTES, 'UTF-8');
    return '<!DOCTYPE html>' . "\n"
        . '<html lang="en">' . "\n"
        . '<head>' . "\n"
        . '    <meta charset="UTF-8">' . "\n"
        . '    <meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n"
        . '    <meta name="theme-color" content="' . $theme . '">' . "\n"
        . '    <title>' . $name . ' – Offline</title>' . "\n"
        . '    <style>' . "\n"
        . '        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f5f5f5; color: #333; display: grid; place-items: center; min-height: 100vh; }' . "\n"
        . '        .box { background: #fff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); padding: 32px; max-width: 420px; text-align: center; }' . "\n"
        . '        h1 { margin: 0 0 10px; color: ' . $theme . '; }' . "\n"
        . '        p { line-height: 1.6; margin: 0 0 18px; }' . "\n"
        . '        a { display: inline-block; background: ' . $theme . '; color: #fff; padding: 10px 18px; border-radius: 6px; text-decoration: none; }' . "\n"
        . '    </style>' . "\n"
        . '</head>' . "\n"
        . '<body>' . "\n"
        . '    <div class="box">' . "\n"
        . '        <h1>' . $name . '</h1>' . "\n"
        . '        <p>You are offline. Check your connection and try again.</p>' . "\n"
        . '        <a href="' . $start . '">Try again</a>' . "\n"
        . '    </div>' . "\n"
        . '</body>' . "\n"
        . '</html>' . "\n";
}
