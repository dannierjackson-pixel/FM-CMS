#!/usr/bin/env node
/**
 * Family Market CMS - real-browser checks for the editor iframe round trip.
 *
 * Checks HTML Source <-> Visual Editor for Article Ad, sidebar ad, video allow
 * settings, plain iframe, an iframe without src, and the [video-ad] shortcode.
 *
 * Requirements: local XAMPP Apache, an installed site, PHP CLI, Microsoft Edge.
 * Run from the project root: node tests/browser/editor-iframe-tests.mjs
 *
 * The test writes one temporary router in admin/ to open the real edit page
 * as a test admin. It does not submit or save content. It removes the router
 * and the temporary Edge profile when done.
 */
import { spawn, spawnSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import http from 'node:http';
import net from 'node:net';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const projectRoot = path.resolve(path.dirname(__filename), '..', '..');
const phpBinary = process.env.PHP_BINARY
    || (fs.existsSync('C:/xampp/php/php.exe') ? 'C:/xampp/php/php.exe' : 'php');
const edgePath = process.env.EDGE_PATH
    || ['C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Microsoft/Edge/Application/msedge.exe']
        .find((p) => fs.existsSync(p))
    || '';

function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

function httpGet(url, timeout = 10000) {
    return new Promise((resolve, reject) => {
        const req = http.get(url, { timeout }, (res) => {
            let body = '';
            res.on('data', (chunk) => { body += chunk; });
            res.on('end', () => resolve({ status: res.statusCode, headers: res.headers, body }));
        });
        req.on('timeout', () => req.destroy(new Error('Request timed out: ' + url)));
        req.on('error', reject);
    });
}

function httpJson(url, timeout = 3000) {
    return httpGet(url, timeout).then((res) => {
        try {
            return JSON.parse(res.body);
        } catch (e) {
            throw new Error('Invalid JSON from ' + url);
        }
    });
}

function findFreePort() {
    return new Promise((resolve, reject) => {
        const srv = net.createServer();
        srv.once('error', reject);
        srv.listen(0, '127.0.0.1', () => {
            const addr = srv.address();
            const port = typeof addr === 'object' && addr ? addr.port : 0;
            srv.close(() => resolve(port));
        });
    });
}

class CdpClient {
    constructor(wsUrl) {
        this.wsUrl = wsUrl;
        this.nextId = 1;
        this.pending = new Map();
        this.listeners = [];
        this.buffer = Buffer.alloc(0);
        this.fragments = [];
        this.fragmentOpcode = 0;
        this.handshook = false;
        this.closed = false;
        this.socket = null;
    }

    connect() {
        const url = new URL(this.wsUrl);
        return new Promise((resolve, reject) => {
            this.readyResolve = resolve;
            this.readyReject = reject;
            this.socket = net.connect(Number(url.port), url.hostname, () => {
                const key = crypto.randomBytes(16).toString('base64');
                const request =
                    'GET ' + url.pathname + url.search + ' HTTP/1.1\r\n' +
                    'Host: ' + url.host + '\r\n' +
                    'Upgrade: websocket\r\n' +
                    'Connection: Upgrade\r\n' +
                    'Sec-WebSocket-Key: ' + key + '\r\n' +
                    'Sec-WebSocket-Version: 13\r\n\r\n';
                this.socket.write(request);
            });
            this.socket.on('data', (chunk) => this.onData(chunk));
            this.socket.on('error', (err) => {
                if (!this.handshook) this.readyReject(err);
                this.rejectPending(err);
            });
            this.socket.on('close', () => {
                this.closed = true;
                this.rejectPending(new Error('CDP socket closed'));
            });
        });
    }

    rejectPending(err) {
        for (const item of this.pending.values()) item.reject(err);
        this.pending.clear();
    }

    onData(chunk) {
        this.buffer = Buffer.concat([this.buffer, chunk]);
        if (!this.handshook) {
            const idx = this.buffer.indexOf('\r\n\r\n');
            if (idx === -1) return;
            const header = this.buffer.subarray(0, idx).toString('utf8');
            this.buffer = this.buffer.subarray(idx + 4);
            if (!/^HTTP\/1\.1 101/.test(header)) {
                this.readyReject(new Error('WebSocket handshake failed: ' + header.split('\r\n')[0]));
                return;
            }
            this.handshook = true;
            this.readyResolve();
        }
        this.parseFrames();
    }

    parseFrames() {
        while (this.buffer.length >= 2) {
            const b0 = this.buffer[0];
            const b1 = this.buffer[1];
            const fin = (b0 & 0x80) !== 0;
            const opcode = b0 & 0x0f;
            const masked = (b1 & 0x80) !== 0;
            let length = b1 & 0x7f;
            let offset = 2;
            if (length === 126) {
                if (this.buffer.length < 4) return;
                length = this.buffer.readUInt16BE(2);
                offset = 4;
            } else if (length === 127) {
                if (this.buffer.length < 10) return;
                length = Number(this.buffer.readBigUInt64BE(2));
                offset = 10;
            }
            let maskKey = null;
            if (masked) {
                if (this.buffer.length < offset + 4) return;
                maskKey = this.buffer.subarray(offset, offset + 4);
                offset += 4;
            }
            if (this.buffer.length < offset + length) return;
            let payload = Buffer.from(this.buffer.subarray(offset, offset + length));
            this.buffer = this.buffer.subarray(offset + length);
            if (maskKey) {
                for (let i = 0; i < payload.length; i++) payload[i] ^= maskKey[i % 4];
            }

            if (opcode === 0x9) {
                this.sendFrame(0xa, payload);
                continue;
            }
            if (opcode === 0xa) continue;
            if (opcode === 0x8) {
                this.socket.end();
                continue;
            }
            if (opcode === 0x1 || opcode === 0x2) {
                this.fragmentOpcode = opcode;
                this.fragments = [payload];
            } else if (opcode === 0x0) {
                this.fragments.push(payload);
            } else {
                continue;
            }
            if (!fin) continue;
            const full = Buffer.concat(this.fragments);
            const msgOpcode = this.fragmentOpcode;
            this.fragments = [];
            if (msgOpcode !== 0x1) continue;
            let msg;
            try {
                msg = JSON.parse(full.toString('utf8'));
            } catch (e) {
                continue;
            }
            if (msg.id && this.pending.has(msg.id)) {
                const item = this.pending.get(msg.id);
                this.pending.delete(msg.id);
                if (msg.error) item.reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                else item.resolve(msg.result || {});
            } else if (msg.method) {
                for (const fn of this.listeners) {
                    try {
                        fn(msg);
                    } catch (e) {
                        // Listener errors do not break the connection.
                    }
                }
            }
        }
    }

    sendFrame(opcode, payload) {
        if (!this.socket || this.socket.destroyed) return;
        const mask = crypto.randomBytes(4);
        let lengthBytes;
        if (payload.length < 126) {
            lengthBytes = Buffer.from([payload.length]);
        } else if (payload.length < 65536) {
            lengthBytes = Buffer.alloc(3);
            lengthBytes[0] = 126;
            lengthBytes.writeUInt16BE(payload.length, 1);
        } else {
            lengthBytes = Buffer.alloc(9);
            lengthBytes[0] = 127;
            lengthBytes.writeBigUInt64BE(BigInt(payload.length), 1);
        }
        const header = Buffer.concat([
            Buffer.from([0x80 | opcode, 0x80 | (lengthBytes[0] & 0x7f)]),
            lengthBytes.subarray(1),
        ]);
        const masked = Buffer.from(payload);
        for (let i = 0; i < masked.length; i++) masked[i] ^= mask[i % 4];
        this.socket.write(Buffer.concat([header, mask, masked]));
    }

    send(method, params = {}, sessionId = '') {
        const id = this.nextId++;
        const payload = { id, method, params };
        if (sessionId) payload.sessionId = sessionId;
        const promise = new Promise((resolve, reject) => {
            this.pending.set(id, { resolve, reject });
        });
        this.sendFrame(0x1, Buffer.from(JSON.stringify(payload), 'utf8'));
        return promise;
    }

    close() {
        if (this.socket && !this.socket.destroyed) this.socket.destroy();
    }
}

async function startEdge() {
    if (!edgePath) throw new Error('Microsoft Edge was not found. Set EDGE_PATH to msedge.exe.');
    const port = await findFreePort();
    if (!port) throw new Error('Could not find a free debugging port.');
    const profileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'fmcms-editor-profile-'));
    const args = [
        '--headless=new',
        '--disable-gpu',
        '--no-sandbox',
        '--no-first-run',
        '--no-default-browser-check',
        '--remote-allow-origins=*',
        '--remote-debugging-port=' + port,
        '--disable-features=LazyImageLoading',
        '--user-data-dir=' + profileDir,
        'about:blank',
    ];
    const child = spawn(edgePath, args, { stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true });
    let edgeErrorText = '';
    child.stderr.on('data', (chunk) => {
        edgeErrorText = (edgeErrorText + chunk.toString('utf8')).slice(-3000);
    });
    let version = null;
    const end = Date.now() + 20000;
    while (Date.now() < end) {
        try {
            version = await httpJson('http://127.0.0.1:' + port + '/json/version', 1500);
            if (version && version.webSocketDebuggerUrl) break;
        } catch (e) {
            // Keep waiting for Edge to start.
        }
        await sleep(250);
    }
    if (!version || !version.webSocketDebuggerUrl) {
        try { child.kill(); } catch (e) {}
        try { fs.rmSync(profileDir, { recursive: true, force: true }); } catch (e) {}
        throw new Error('Edge debugging port did not open.' + (edgeErrorText ? ' ' + edgeErrorText : ''));
    }
    const cdp = new CdpClient(version.webSocketDebuggerUrl);
    await cdp.connect();
    return { child, cdp, profileDir, port };
}

async function stopEdge(edge) {
    if (!edge) return;
    try {
        await Promise.race([edge.cdp.send('Browser.close'), sleep(1500)]);
    } catch (e) {}
    try { edge.cdp.close(); } catch (e) {}
    const portEnd = Date.now() + 6000;
    while (Date.now() < portEnd) {
        try {
            await httpJson('http://127.0.0.1:' + edge.port + '/json/version', 600);
        } catch (e) {
            break;
        }
        await sleep(150);
    }
    if (edge.child.exitCode === null) {
        const childEnd = Date.now() + 4000;
        while (Date.now() < childEnd && edge.child.exitCode === null) await sleep(100);
        if (edge.child.exitCode === null) {
            try { edge.child.kill(); } catch (e) {}
            await sleep(300);
        }
        if (edge.child.exitCode === null) {
            try { edge.child.kill('SIGKILL'); } catch (e) {}
        }
    }
    for (let i = 0; i < 40; i++) {
        try { fs.rmSync(edge.profileDir, { recursive: true, force: true }); } catch (e) {}
        if (!fs.existsSync(edge.profileDir)) break;
        await sleep(200);
    }
}

function readSiteUrl() {
    if (process.env.FM_TEST_SITE_URL) {
        return process.env.FM_TEST_SITE_URL.trim().replace(/\/+$/, '');
    }
    const result = spawnSync(phpBinary, [
        '-r',
        'require "includes/config.php"; echo rtrim(SITE_URL, "/");',
    ], { cwd: projectRoot, encoding: 'utf8' });
    const siteUrl = String(result.stdout || '').trim().replace(/\/+$/, '');
    if (result.status !== 0 || siteUrl === '') {
        throw new Error('Could not read SITE_URL from includes/config.php. Install the CMS or set FM_TEST_SITE_URL.');
    }
    return siteUrl;
}

function editorRouterContent() {
    return String.raw`<?php
// Temporary test router. Deleted by tests/browser/editor-iframe-tests.mjs.
session_name('fmcms_admin');
session_start();
$_SESSION['admin_id'] = 1;
$_SESSION['admin_username'] = 'admin';
$_GET['type'] = 'page';
require __DIR__ . '/edit-page.php';
?>
<pre id="test-results">PENDING</pre>
<script>
(function () {
    var results = [];
    function add(name, ok, detail) {
        results.push((ok ? 'PASS: ' : 'FAIL: ') + name + (ok ? '' : ' :: ' + String(detail || '')));
    }
    function attrsOf(el) {
        var attrs = {};
        if (!el) return attrs;
        Array.prototype.forEach.call(el.attributes, function (a) { attrs[a.name] = a.value; });
        return attrs;
    }
    try {
        var editor = document.getElementById('editor');
        var htmlSource = document.getElementById('html-source');
        var btnHtml = document.getElementById('btn-html');
        var btnWysiwyg = document.getElementById('btn-wysiwyg');
        var form = document.getElementById('content-form');
        var contentInput = document.getElementById('content-input');

        add('Quill editor is ready', typeof quill !== 'undefined' && !!editor && !!btnHtml && !!btnWysiwyg);

        // Toolbar Article Ad insert still uses the article zone defaults.
        quill.setSelection(0, 0, 'silent');
        var adBtn = document.querySelector('.ql-toolbar .ql-ad');
        add('toolbar has Article Ad button', !!adBtn);
        if (adBtn) adBtn.click();
        btnHtml.click();
        var adSource = htmlSource.value;
        add('toolbar Article Ad inserts an articles zone iframe',
            adSource.indexOf('serve-ad.php?zone=articles') !== -1 && /zone="articles"/.test(adSource)
                && /title="Advertisement"/.test(adSource) && /loading="lazy"/.test(adSource),
            adSource);
        btnWysiwyg.click();
        add('toolbar Article Ad survives HTML Source to Visual',
            editor.querySelectorAll('iframe').length === 1 && editor.innerHTML.indexOf('serve-ad.php?zone=articles') !== -1,
            editor.innerHTML);
        btnHtml.click();
        add('toolbar Article Ad survives Visual to HTML Source',
            htmlSource.value.indexOf('serve-ad.php?zone=articles') !== -1 && /zone="articles"/.test(htmlSource.value),
            htmlSource.value);

        // Paste a long HTML Source block, then check Visual and HTML Source output.
        var pasted = '<p>Before</p>'
            + '<iframe class="ql-video" width="560" height="315" frameborder="0" allowfullscreen="true" allow="autoplay; encrypted-media; fullscreen" src="https://www.youtube.com/embed/abc123"></iframe>'
            + '<iframe width="300" height="250" title="Sidebar ad" scrolling="no" referrerpolicy="strict-origin-when-cross-origin" style="border:0;width:300px;height:250px;" src="/fm-cms/ad-system/serve-ad.php?zone=sidebar"></iframe>'
            + '<iframe width="640" height="360" style="border:0;" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen src="https://player.vimeo.com/video/123"></iframe>'
            + '<p>After</p>';
        btnHtml.click();
        htmlSource.value = pasted;
        btnWysiwyg.click();

        var frames = Array.prototype.slice.call(editor.querySelectorAll('iframe'));
        add('all pasted iframes survive HTML Source to Visual', frames.length === 3, editor.innerHTML);
        var yt = attrsOf(frames[0]);
        var side = attrsOf(frames[1]);
        var vim = attrsOf(frames[2]);

        add('YouTube video keeps ql-video class', yt['class'] === 'ql-video', JSON.stringify(yt));
        add('YouTube video keeps allow settings', yt['allow'] === 'autoplay; encrypted-media; fullscreen', JSON.stringify(yt));
        add('YouTube video keeps allowfullscreen', yt['allowfullscreen'] === 'true', JSON.stringify(yt));
        add('YouTube video keeps width, height and frameborder',
            yt['width'] === '560' && yt['height'] === '315' && yt['frameborder'] === '0',
            JSON.stringify(yt));

        add('sidebar ad keeps src zone=sidebar', (side['src'] || '').indexOf('serve-ad.php?zone=sidebar') !== -1, JSON.stringify(side));
        add('sidebar ad is not rewritten as an articles ad',
            side['zone'] !== 'articles' && side['title'] !== 'Advertisement',
            JSON.stringify(side));
        add('sidebar ad keeps title, width and height',
            side['title'] === 'Sidebar ad' && side['width'] === '300' && side['height'] === '250',
            JSON.stringify(side));
        add('sidebar ad keeps style, scrolling and referrerpolicy',
            side['style'] === 'border:0;width:300px;height:250px;' && side['scrolling'] === 'no'
                && side['referrerpolicy'] === 'strict-origin-when-cross-origin',
            JSON.stringify(side));
        add('sidebar ad does not get ad sandbox, loading or full-width style',
            !('sandbox' in side) && !('loading' in side) && String(side['style'] || '').indexOf('width: 100%') === -1,
            JSON.stringify(side));

        add('plain Vimeo iframe keeps allow and allowfullscreen',
            vim['allow'] === 'autoplay; fullscreen; picture-in-picture' && vim['allowfullscreen'] === '',
            JSON.stringify(vim));
        add('plain Vimeo iframe keeps size and style',
            vim['width'] === '640' && vim['height'] === '360' && vim['style'] === 'border:0;',
            JSON.stringify(vim));
        add('plain Vimeo iframe is not marked as an advertisement',
            vim['title'] !== 'Advertisement' && vim['zone'] !== 'articles',
            JSON.stringify(vim));

        // Back to HTML Source: attributes must still be there.
        btnHtml.click();
        var back = htmlSource.value;
        add('YouTube allow survives back to HTML Source', /allow="autoplay; encrypted-media; fullscreen"/.test(back), back);
        add('YouTube size survives back to HTML Source', /width="560"/.test(back) && /height="315"/.test(back), back);
        add('sidebar ad keeps zone=sidebar in HTML Source',
            /serve-ad\.php\?zone=sidebar/.test(back) && !/zone="articles"/.test(back),
            back);
        add('sidebar size and style survive back to HTML Source',
            /width="300"/.test(back) && /height="250"/.test(back) && /style="border:0;width:300px;height:250px;"/.test(back),
            back);
        add('Vimeo allow survives back to HTML Source', /allow="autoplay; fullscreen; picture-in-picture"/.test(back), back);

        // An iframe with no src is kept.
        btnHtml.click();
        htmlSource.value = '<iframe width="300" height="250" title="No src"></iframe>';
        btnWysiwyg.click();
        add('iframe without src survives HTML Source to Visual', editor.querySelectorAll('iframe').length === 1, editor.innerHTML);
        add('iframe without src keeps title and size',
            /title="No src"/.test(editor.innerHTML) && /width="300"/.test(editor.innerHTML) && /height="250"/.test(editor.innerHTML),
            editor.innerHTML);

        // [video-ad] shortcode round trip.
        btnHtml.click();
        htmlSource.value = '<p>[video-ad]</p>';
        btnWysiwyg.click();
        add('[video-ad] shortcode survives HTML Source to Visual', editor.innerHTML.indexOf('[video-ad]') !== -1, editor.innerHTML);
        btnHtml.click();
        add('[video-ad] shortcode survives Visual to HTML Source', htmlSource.value.indexOf('[video-ad]') !== -1, htmlSource.value);

        // Form submit in Visual mode must send the preserved iframe markup.
        btnHtml.click();
        htmlSource.value = '<p>Save check</p>'
            + '<iframe width="300" height="250" title="Sidebar ad" style="border:0;width:300px;height:250px;" src="/fm-cms/ad-system/serve-ad.php?zone=sidebar"></iframe>'
            + '<iframe class="ql-video" width="560" height="315" allow="autoplay; encrypted-media; fullscreen" allowfullscreen src="https://www.youtube.com/embed/abc123"></iframe>';
        btnWysiwyg.click();
        form.dispatchEvent(new Event('submit'));
        var submitted = contentInput.value;
        add('Visual form submit keeps sidebar size and zone',
            /width="300"/.test(submitted) && /height="250"/.test(submitted)
                && /serve-ad\.php\?zone=sidebar/.test(submitted) && !/zone="articles"/.test(submitted),
            submitted);
        add('Visual form submit keeps video allow settings',
            /allow="autoplay; encrypted-media; fullscreen"/.test(submitted),
            submitted);
    } catch (error) {
        add('editor test script completed', false, error && error.stack ? error.stack : error);
    }
    document.getElementById('test-results').textContent = results.join(String.fromCharCode(10));
})();
</script>
</body>
</html>
`;
}

async function main() {
    if (!fs.existsSync(path.join(projectRoot, 'admin', 'edit-page.php'))) {
        throw new Error('admin/edit-page.php was not found.');
    }
    const siteUrl = readSiteUrl();
    const token = crypto.randomBytes(6).toString('hex');
    const routerName = '_editor_iframe_test_' + token + '.php';
    const routerPath = path.join(projectRoot, 'admin', routerName);
    const routerUrl = siteUrl + '/admin/' + routerName + '?type=page';

    fs.writeFileSync(routerPath, editorRouterContent(), 'utf8');

    let edge = null;
    let passed = 0;
    let failed = 0;
    try {
        const probe = await httpGet(routerUrl, 10000);
        if (probe.status !== 200 || !probe.body.includes('id="test-results"')) {
            throw new Error('Apache could not open the test edit page (HTTP ' + probe.status + ') at ' + routerUrl);
        }

        edge = await startEdge();
        const cdp = edge.cdp;
        const created = await cdp.send('Target.createTarget', { url: 'about:blank' });
        const sid = (await cdp.send('Target.attachToTarget', { targetId: created.targetId, flatten: true })).sessionId;
        await cdp.send('Page.enable', {}, sid);
        await cdp.send('Runtime.enable', {}, sid);
        await cdp.send('Page.navigate', { url: routerUrl }, sid);

        let value = '';
        let lastBody = '';
        const waitEnd = Date.now() + 30000;
        while (Date.now() < waitEnd) {
            try {
                const r = await cdp.send('Runtime.evaluate', {
                    expression: '(() => { const el = document.getElementById("test-results"); return el ? el.textContent : ""; })()',
                    returnByValue: true,
                }, sid);
                value = (r.result && r.result.value) || '';
                if (value && value !== 'PENDING') break;
                const bodyResult = await cdp.send('Runtime.evaluate', {
                    expression: 'document.body ? document.body.innerText.slice(0, 500) : ""',
                    returnByValue: true,
                }, sid);
                lastBody = (bodyResult.result && bodyResult.result.value) || '';
            } catch (e) {}
            await sleep(200);
        }

        if (!value || value === 'PENDING') {
            throw new Error('The editor test did not finish. Page text: ' + lastBody.replace(/\s+/g, ' ').trim());
        }

        const lines = value.split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
        for (const line of lines) {
            if (line.startsWith('PASS: ')) {
                passed++;
                console.log(line);
            } else if (line.startsWith('FAIL: ')) {
                failed++;
                console.log(line);
            }
        }
        if (passed + failed === 0) {
            throw new Error('The editor test returned no check results: ' + value.slice(0, 500));
        }
        console.log('\nPassed: ' + passed + ', Failed: ' + failed);
    } finally {
        await stopEdge(edge);
        try { fs.rmSync(routerPath, { force: true }); } catch (e) {}
    }

    process.exitCode = failed > 0 ? 1 : 0;
}

main().catch((error) => {
    console.error('ERROR: ' + (error && error.message ? error.message : error));
    process.exitCode = 1;
});
