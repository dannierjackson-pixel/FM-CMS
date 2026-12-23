#!/usr/bin/env node
/**
 * Family Market CMS - optional real-browser checks for the ad server.
 *
 * Requirements: local XAMPP Apache and MySQL, Microsoft Edge, PHP CLI.
 * Run from the project root: node tests/browser/run-browser-tests.mjs
 *
 * This test is opt-in because it uses a real browser and local web server.
 * It creates a temporary database and web folder, and removes them at the end.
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
const kitCli = path.join(projectRoot, 'tests', 'support', 'ad-test-kit-cli.php');
const phpBinary = process.env.PHP_BINARY
    || (fs.existsSync('C:/xampp/php/php.exe') ? 'C:/xampp/php/php.exe' : 'php');
const edgePath = process.env.EDGE_PATH
    || ['C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Microsoft/Edge/Application/msedge.exe']
        .find((p) => fs.existsSync(p))
    || '';
const webRoot = process.env.FM_TEST_WEB_ROOT || 'C:/xampp/htdocs';
const normalUa = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 Edg/159.0.0.0';

let passed = 0;
let failed = 0;

function check(name, ok, detail = '') {
    if (ok) {
        passed++;
        console.log('PASS: ' + name);
    } else {
        failed++;
        console.log('FAIL: ' + name + (detail ? ' (' + detail + ')' : ''));
    }
}

function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

function kit(command, payload = {}) {
    const res = spawnSync(phpBinary, [kitCli, command, JSON.stringify(payload)], {
        cwd: projectRoot,
        encoding: 'utf8',
        maxBuffer: 16 * 1024 * 1024,
    });
    if (res.error) throw res.error;
    if (res.status !== 0) {
        throw new Error('Test kit ' + command + ' failed: ' + String(res.stderr || res.stdout || '').trim());
    }
    const lines = String(res.stdout || '').trim().split(/\r?\n/);
    return JSON.parse(lines[lines.length - 1]);
}

function kitAddAd(env, fields) {
    return kit('add-ad', { dbName: env.dbName, fields }).id;
}

function kitState(env, adId) {
    return kit('ad-state', { dbName: env.dbName, adId });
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
                    `GET ${url.pathname}${url.search} HTTP/1.1\r\n` +
                    `Host: ${url.host}\r\n` +
                    'Upgrade: websocket\r\n' +
                    'Connection: Upgrade\r\n' +
                    `Sec-WebSocket-Key: ${key}\r\n` +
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

    onEvent(fn) {
        this.listeners.push(fn);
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

class BrowserTest {
    constructor(env, cdp, mainTarget, edgeChild, profileDir, port) {
        this.env = env;
        this.cdp = cdp;
        this.mainTarget = mainTarget;
        this.mainSession = mainTarget.sessionId;
        this.edgeChild = edgeChild;
        this.profileDir = profileDir;
        this.port = port;
        this.attached = new Map();
        this.iframeSessions = new Map();
        this.autoAttachOn = false;
        this.edgeExited = false;
        edgeChild.on('exit', () => { this.edgeExited = true; });
        cdp.onEvent((msg) => this.onEvent(msg));
    }

    onEvent(msg) {
        if (msg.method === 'Target.attachedToTarget') {
            const p = msg.params || {};
            const info = p.targetInfo || {};
            if (p.sessionId && info.targetId) {
                this.attached.set(p.sessionId, { sessionId: p.sessionId, info });
            }
        } else if (msg.method === 'Target.detachedFromTarget') {
            const p = msg.params || {};
            if (p.sessionId) this.attached.delete(p.sessionId);
        }
    }

    clearAttached() {
        this.attached.clear();
        this.iframeSessions.clear();
    }

    async eval(sessionId, expression, awaitPromise = false) {
        const r = await this.cdp.send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise,
        }, sessionId);
        if (r.exceptionDetails) {
            const desc = r.exceptionDetails.exception?.description || r.exceptionDetails.text || 'JavaScript error';
            throw new Error(desc);
        }
        return r.result ? r.result.value : undefined;
    }

    async navigate(url, timeout = 25000) {
        this.clearAttached();
        await this.cdp.send('Page.navigate', { url }, this.mainSession);
        const end = Date.now() + timeout;
        let last = '';
        while (Date.now() < end) {
            try {
                const ready = await this.eval(
                    this.mainSession,
                    `({ href: location.href, ready: document.readyState, hasBody: !!document.body })`
                );
                last = JSON.stringify(ready);
                if (ready && ready.href !== 'about:blank' && ready.ready !== 'loading' && ready.hasBody) {
                    return;
                }
            } catch (e) {
                last = String(e.message || e);
            }
            await sleep(100);
        }
        throw new Error('Page did not become ready: ' + url + ' (' + last + ')');
    }

    async waitFor(predicate, timeout, interval = 100) {
        const end = Date.now() + timeout;
        let last = '';
        while (Date.now() < end) {
            try {
                const value = await predicate();
                if (value) return value;
            } catch (e) {
                last = String(e.message || e);
            }
            await sleep(interval);
        }
        throw new Error('Timed out waiting' + (last ? ': ' + last : ''));
    }

    async setViewport(width, height) {
        await this.cdp.send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile: false,
        }, this.mainSession);
    }

    async ensureAutoAttach() {
        if (this.autoAttachOn) return;
        await this.cdp.send('Target.setAutoAttach', {
            autoAttach: true,
            waitForDebuggerOnStart: false,
            flatten: true,
        }, this.mainSession);
        this.autoAttachOn = true;
    }

    async iframeSessionsFor(zone, keep, overlay = null) {
        const infos = (await this.cdp.send('Target.getTargets')).targetInfos;
        const frames = [];
        for (const info of infos) {
            if (info.type !== 'iframe' || !info.url) continue;
            let url;
            try {
                url = new URL(info.url);
            } catch (e) {
                continue;
            }
            if (!url.pathname.endsWith('/serve-ad.php')) continue;
            if (url.searchParams.get('zone') !== zone) continue;
            if (overlay !== null && url.searchParams.get('overlay') !== overlay) continue;
            const hasKeep = url.searchParams.has('keep');
            if (keep === true && !hasKeep) continue;
            if (keep === false && hasKeep) continue;
            let sessionId = this.iframeSessions.get(info.targetId);
            if (!sessionId) {
                try {
                    sessionId = (await this.cdp.send('Target.attachToTarget', {
                        targetId: info.targetId,
                        flatten: true,
                    })).sessionId;
                    this.iframeSessions.set(info.targetId, sessionId);
                } catch (e) {
                    continue;
                }
            }
            frames.push({ targetId: info.targetId, sessionId, info });
        }
        return frames;
    }

    async waitForFrameImage(zone, keep, expectedAlt, timeout = 25000) {
        const end = Date.now() + timeout;
        let last = 'no iframe target';
        while (Date.now() < end) {
            let frames = [];
            try {
                frames = await this.iframeSessionsFor(zone, keep);
            } catch (e) {
                last = String(e.message || e);
            }
            for (const frame of frames) {
                try {
                    const info = await this.eval(frame.sessionId, `(() => {
                        const img = document.querySelector('img');
                        const a = document.querySelector('a');
                        if (img) {
                            if (img.loading === 'lazy') img.loading = 'eager';
                            if (!img.complete && typeof img.scrollIntoView === 'function') {
                                try { img.scrollIntoView(); } catch (e) {}
                            }
                        }
                        return {
                            alt: img ? img.alt : '',
                            w: img ? img.naturalWidth : 0,
                            h: img ? img.naturalHeight : 0,
                            complete: !!(img && img.complete),
                            href: a ? (a.getAttribute('href') || '') : ''
                        };
                    })()`);
                    last = JSON.stringify(info);
                    if (info && info.alt === expectedAlt && info.w > 0 && info.complete) {
                        return { frame, info };
                    }
                } catch (e) {
                    last = String(e.message || e);
                }
            }
            await sleep(150);
        }
        let targetsDebug = '';
        try {
            const list = (await this.cdp.send('Target.getTargets')).targetInfos;
            targetsDebug = list.map((t) => t.type + ':' + t.url).join(' | ');
        } catch (e) {}
        throw new Error('Iframe image did not load for zone=' + zone + ' alt=' + expectedAlt + ' (' + last + ') attached=' + this.attached.size + ' targets=' + targetsDebug);
    }

    async waitForAttachedIframe(zone, timeout = 20000) {
        const end = Date.now() + timeout;
        while (Date.now() < end) {
            const frames = await this.iframeSessionsFor(zone, undefined, '1');
            if (frames.length) return frames[0];
            await sleep(100);
        }
        throw new Error('Iframe target did not appear for zone=' + zone);
    }

    async clickSelector(sessionId, selector) {
        const rect = await this.eval(sessionId, `(() => {
            const el = document.querySelector(${JSON.stringify(selector)});
            if (!el) return null;
            const r = el.getBoundingClientRect();
            return { x: r.left + r.width / 2, y: r.top + r.height / 2, w: r.width, h: r.height };
        })()`);
        if (!rect || rect.w <= 0 || rect.h <= 0) {
            throw new Error('Element not clickable: ' + selector + ' ' + JSON.stringify(rect));
        }
        await this.cdp.send('Input.dispatchMouseEvent', {
            type: 'mouseMoved', x: rect.x, y: rect.y,
        }, sessionId);
        await this.cdp.send('Input.dispatchMouseEvent', {
            type: 'mousePressed', x: rect.x, y: rect.y, button: 'left', clickCount: 1,
        }, sessionId);
        await this.cdp.send('Input.dispatchMouseEvent', {
            type: 'mouseReleased', x: rect.x, y: rect.y, button: 'left', clickCount: 1,
        }, sessionId);
        return rect;
    }

    async closePopup(targetId) {
        try {
            await this.cdp.send('Target.closeTarget', { targetId });
        } catch (e) {
            // The tab may already be closed.
        }
        await sleep(150);
    }
}

async function generatePng(cdp, width = 320, height = 160) {
    const created = await cdp.send('Target.createTarget', { url: 'about:blank' });
    const targetId = created.targetId;
    const sessionId = (await cdp.send('Target.attachToTarget', { targetId, flatten: true })).sessionId;
    try {
        const dataUrl = await cdp.send('Runtime.evaluate', {
            expression: `(() => {
                const c = document.createElement('canvas');
                c.width = ${width}; c.height = ${height};
                const x = c.getContext('2d');
                const g = x.createLinearGradient(0, 0, ${width}, ${height});
                g.addColorStop(0, '#2563eb');
                g.addColorStop(1, '#f59e0b');
                x.fillStyle = g; x.fillRect(0, 0, ${width}, ${height});
                x.fillStyle = '#ffffff';
                x.font = 'bold 24px Arial';
                x.fillText('FM-CMS test ad', 20, 90);
                return c.toDataURL('image/png');
            })()`,
            returnByValue: true,
        }, sessionId).then((r) => r.result.value);
        if (!String(dataUrl).startsWith('data:image/png;base64,')) throw new Error('PNG canvas returned no image.');
        return Buffer.from(String(dataUrl).split(',')[1], 'base64');
    } finally {
        try {
            await cdp.send('Target.closeTarget', { targetId });
        } catch (e) {}
    }
}

async function generateWebm(cdp) {
    const created = await cdp.send('Target.createTarget', { url: 'about:blank' });
    const targetId = created.targetId;
    const sessionId = (await cdp.send('Target.attachToTarget', { targetId, flatten: true })).sessionId;
    try {
        const result = await cdp.send('Runtime.evaluate', {
            expression: `(async () => {
                const canvas = document.createElement('canvas');
                canvas.width = 320; canvas.height = 180;
                const ctx = canvas.getContext('2d');
                const stream = canvas.captureStream(12);
                const types = ['video/webm;codecs=vp8', 'video/webm'];
                let mime = '';
                for (const type of types) {
                    if (window.MediaRecorder && MediaRecorder.isTypeSupported(type)) { mime = type; break; }
                }
                if (!mime) throw new Error('MediaRecorder WebM is not supported in this browser.');
                const rec = new MediaRecorder(stream, { mimeType: mime });
                const chunks = [];
                rec.ondataavailable = (event) => { if (event.data && event.data.size) chunks.push(event.data); };
                const stopped = new Promise((resolve) => { rec.onstop = resolve; });
                rec.start();
                const start = performance.now();
                await new Promise((resolve) => {
                    let i = 0;
                    const timer = window.setInterval(() => {
                        i++;
                        ctx.fillStyle = i % 2 ? '#123456' : '#654321';
                        ctx.fillRect(0, 0, 320, 180);
                        ctx.fillStyle = '#ffffff';
                        ctx.font = 'bold 28px Arial';
                        ctx.fillText('Test video', 24, 100);
                        if (performance.now() - start >= 3000) {
                            window.clearInterval(timer);
                            resolve();
                        }
                    }, 50);
                });
                rec.stop();
                await stopped;
                const blob = new Blob(chunks, { type: mime });
                const bytes = new Uint8Array(await blob.arrayBuffer());
                let binary = '';
                for (let i = 0; i < bytes.length; i++) binary += String.fromCharCode(bytes[i]);
                if (!bytes.length) throw new Error('MediaRecorder produced an empty WebM file.');
                return btoa(binary);
            })()`,
            returnByValue: true,
            awaitPromise: true,
        }, sessionId);
        if (result.exceptionDetails) {
            throw new Error(result.exceptionDetails.exception?.description || 'WebM generation failed.');
        }
        const b64 = result.result && result.result.value;
        if (!b64) throw new Error('WebM generation returned no data.');
        return Buffer.from(String(b64), 'base64');
    } finally {
        try {
            await cdp.send('Target.closeTarget', { targetId });
        } catch (e) {}
    }
}

async function startEdge() {
    if (!edgePath) throw new Error('Microsoft Edge was not found. Set EDGE_PATH to msedge.exe.');
    const port = await findFreePort();
    if (!port) throw new Error('Could not find a free debugging port.');
    const profileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'fmcms-browser-profile-'));
    const args = [
        '--headless=new',
        '--disable-gpu',
        '--no-sandbox',
        '--no-first-run',
        '--no-default-browser-check',
        '--remote-allow-origins=*',
        '--remote-debugging-port=' + port,
        '--user-agent=' + normalUa,
        '--host-resolver-rules=MAP example.test 127.0.0.1',
        '--disable-features=LazyImageLoading',
        '--autoplay-policy=no-user-gesture-required',
        '--disable-backgrounding-occluded-windows',
        '--disable-renderer-backgrounding',
        '--user-data-dir=' + profileDir,
        'about:blank',
    ];
    const child = spawn(edgePath, args, { stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true });
    let edgeErrorText = '';
    child.stderr.on('data', (chunk) => {
        edgeErrorText = (edgeErrorText + chunk.toString('utf8')).slice(-3000);
    });
    let spawnError = null;
    child.on('error', (err) => { spawnError = err; });
    let version = null;
    const end = Date.now() + 20000;
    while (Date.now() < end) {
        if (spawnError) {
            fs.rmSync(profileDir, { recursive: true, force: true });
            throw new Error('Could not start Edge: ' + spawnError.message);
        }
        try {
            version = await httpJson('http://127.0.0.1:' + port + '/json/version', 1500);
            if (version && version.webSocketDebuggerUrl) break;
        } catch (e) {
            // Keep waiting for Edge to start. The launcher process can exit early on Windows.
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

async function portIsOpen(port) {
    try {
        await httpJson('http://127.0.0.1:' + port + '/json/version', 800);
        return true;
    } catch (e) {
        return false;
    }
}

async function stopEdge(edge) {
    if (!edge) return;
    try {
        await Promise.race([
            edge.cdp.send('Browser.close'),
            sleep(1500),
        ]);
    } catch (e) {
        // Browser may close before replying.
    }
    try { edge.cdp.close(); } catch (e) {}

    // Wait for the debugging port to close, then for the child process if we own it.
    const portEnd = Date.now() + 8000;
    while (Date.now() < portEnd && await portIsOpen(edge.port)) await sleep(150);
    if (edge.child.exitCode === null) {
        const childEnd = Date.now() + 5000;
        while (Date.now() < childEnd && edge.child.exitCode === null) await sleep(100);
        if (edge.child.exitCode === null) {
            try { edge.child.kill(); } catch (e) {}
            await sleep(300);
        }
        if (edge.child.exitCode === null) {
            try { edge.child.kill('SIGKILL'); } catch (e) {}
        }
    }

    // Edge can release profile files a moment after Browser.close.
    for (let i = 0; i < 40; i++) {
        try { fs.rmSync(edge.profileDir, { recursive: true, force: true }); } catch (e) {}
        if (!fs.existsSync(edge.profileDir)) break;
        await sleep(200);
    }
    if (fs.existsSync(edge.profileDir)) {
        console.error('Cleanup warning: could not remove Edge profile ' + edge.profileDir);
    }
}

function writeFileEnsure(dir, name, content) {
    fs.writeFileSync(path.join(dir, name), content, 'utf8');
}

async function main() {
    if (!fs.existsSync(kitCli)) throw new Error('Test kit CLI not found: ' + kitCli);
    if (!fs.existsSync(webRoot)) throw new Error('Test web root not found: ' + webRoot);
    try {
        await httpGet('http://localhost/', 4000);
    } catch (e) {
        throw new Error('Apache is not reachable at http://localhost. Start XAMPP Apache and run again. (' + (e.message || e) + ')');
    }

    let env = null;
    let edge = null;
    let browser = null;
    const tempRoots = [];

    try {
        env = kit('create', { webRoot });
        tempRoots.push(env.folderPath);
        const folder = env.folderName;
        const adOrigin = 'http://127.0.0.1/' + folder + '/ad-system';
        const localOrigin = 'http://localhost/' + folder;
        const parentBase = env.parentBasePath;

        // Confirm Apache can serve the temporary copy before starting Edge.
        const probe = await httpGet('http://127.0.0.1' + env.adBasePath + '/ad-slot.js', 5000);
        if (probe.status !== 200 || !probe.body.includes('fmadsAdSlotInit')) {
            throw new Error('Apache is not serving the temporary ad test folder: ' + env.adBasePath);
        }

        edge = await startEdge();
        const cdp = edge.cdp;
        const createdMain = await cdp.send('Target.createTarget', { url: 'about:blank' });
        const mainSession = (await cdp.send('Target.attachToTarget', {
            targetId: createdMain.targetId,
            flatten: true,
        })).sessionId;
        const mainTarget = { targetId: createdMain.targetId, sessionId: mainSession };
        browser = new BrowserTest(env, cdp, mainTarget, edge.child, edge.profileDir, edge.port);

        const png = await generatePng(cdp, 320, 160);
        const webm = await generateWebm(cdp);
        if (png.length < 100) throw new Error('Generated PNG is too small.');
        if (webm.length < 100) throw new Error('Generated WebM is too small.');
        fs.writeFileSync(path.join(env.uploadsPath, 'test.png'), png);
        fs.writeFileSync(path.join(env.uploadsPath, 'test-video.webm'), webm);
        fs.writeFileSync(path.join(env.parentPath, 'page-video.webm'), webm);
        writeFileEnsure(env.parentPath, 'destination.html',
            '<!doctype html><html><head><meta charset="utf-8"><title>Destination OK</title></head>' +
            '<body><h1>Destination OK</h1></body></html>');

        // -----------------------------------------------------------------
        // A. Cross-site image zone click, redirect and click tracking
        // -----------------------------------------------------------------
        console.log('--- Image zone click and redirect');
        kit('reset', { dbName: env.dbName });
        const zones = ['main', 'mobile', 'articles', 'sidebar'];
        const altByZone = {
            main: 'Main zone image',
            mobile: 'Mobile zone image',
            articles: 'Articles zone image',
            sidebar: 'Sidebar zone image',
        };
        const adIds = {};
        for (const zone of zones) {
            adIds[zone] = kitAddAd(env, {
                zone,
                ad_type: 'image',
                image_path: 'uploads/test.png',
                alt_text: altByZone[zone],
                destination_url: 'http://example.test/' + folder + '/parent/destination.html?zone=' + zone,
                status: 'active',
            });
        }
        const iframesHtml = zones.map((zone) =>
            `        <iframe id="frame-${zone}" src="${adOrigin}/serve-ad.php?zone=${zone}" ` +
            'title="Advertisement" scrolling="no" style="border:0;width:100%;height:150px;"></iframe>'
        ).join('\n');
        writeFileEnsure(env.parentPath, 'zones.html',
            '<!doctype html><html><head><meta charset="utf-8"><title>Zones test</title>' +
            '<style>body{margin:0;display:grid;grid-template-columns:1fr 1fr;gap:8px;}</style></head><body>\n' +
            iframesHtml + '\n</body></html>');

        await browser.setViewport(1100, 900);
        await browser.navigate('http://localhost' + parentBase + 'zones.html');
        const loadedFrames = {};
        for (const zone of zones) {
            const loaded = await browser.waitForFrameImage(zone, null, altByZone[zone]);
            loadedFrames[zone] = loaded;
            check('setup: ' + zone + ' iframe image loaded from ad origin',
                loaded.info.alt === altByZone[zone] && loaded.info.w > 0 && loaded.info.h > 0,
                JSON.stringify(loaded.info));
            check('setup: ' + zone + ' ad link points to click tracker',
                loaded.info.href.includes('click-ad.php?id=' + adIds[zone]),
                loaded.info.href);
        }

        let totalClicks = 0;
        for (const zone of zones) {
            const destination = 'http://example.test/' + folder + '/parent/destination.html?zone=' + zone;
            const beforeTargets = new Set((await cdp.send('Target.getTargets')).targetInfos
                .filter((t) => t.type === 'page')
                .map((t) => t.targetId));
            await browser.clickSelector(loadedFrames[zone].frame.sessionId, 'a');

            let popup = null;
            const popupEnd = Date.now() + 10000;
            while (Date.now() < popupEnd && !popup) {
                const list = (await cdp.send('Target.getTargets')).targetInfos;
                const found = list.find((t) => t.type === 'page' && !beforeTargets.has(t.targetId) && t.targetId !== mainTarget.targetId);
                if (found) {
                    const sessionId = (await cdp.send('Target.attachToTarget', {
                        targetId: found.targetId,
                        flatten: true,
                    })).sessionId;
                    popup = { targetId: found.targetId, sessionId };
                    break;
                }
                await sleep(100);
            }
            check('click ' + zone + ': browser opened a new tab', !!popup);
            if (!popup) continue;

            let finalHref = '';
            let finalTitle = '';
            const navEnd = Date.now() + 25000;
            while (Date.now() < navEnd) {
                try {
                    const info = await browser.eval(popup.sessionId,
                        '({ href: location.href, title: document.title })');
                    finalHref = info.href || '';
                    finalTitle = info.title || '';
                } catch (e) {
                    // New tab may still be navigating.
                }
                if (finalHref === destination && finalTitle === 'Destination OK') break;
                await sleep(150);
            }
            check('click ' + zone + ': click-ad redirected new tab to destination URL',
                finalHref === destination, 'href=' + finalHref);
            check('click ' + zone + ': destination page loaded in new tab',
                finalTitle === 'Destination OK', 'title=' + finalTitle);
            await browser.closePopup(popup.targetId);

            const state = kitState(env, adIds[zone]);
            check('click ' + zone + ': click event and daily click recorded',
                state && state.clicks === 1 && state.dailyClicks === 1,
                JSON.stringify(state));
            totalClicks += state ? state.clicks : 0;
        }
        check('click summary: all four ad clicks recorded once each',
            totalClicks === 4, 'totalClicks=' + totalClicks);

        // -----------------------------------------------------------------
        // B. ad-slot.js responsive switching in a real browser
        // -----------------------------------------------------------------
        console.log('--- ad-slot.js responsive switching');
        kit('reset', { dbName: env.dbName });
        kitAddAd(env, {
            zone: 'main', ad_type: 'image', image_path: 'uploads/test.png',
            alt_text: 'Main zone ad', destination_url: 'https://example.com/main-destination',
        });
        kitAddAd(env, {
            zone: 'mobile', ad_type: 'image', image_path: 'uploads/test.png',
            alt_text: 'Mobile zone ad', destination_url: 'https://example.com/mobile-destination',
        });
        writeFileEnsure(env.parentPath, 'responsive.html',
            '<!doctype html><html><head><meta charset="utf-8"><title>Responsive test</title>' +
            '<style>body{margin:0;}</style></head><body>\n' +
            `  <iframe id="responsive-frame" data-ad-src="${adOrigin}/serve-ad.php?zone=main"\n` +
            '          data-desktop-zone="main"\n' +
            '          data-mobile-zone="mobile"\n' +
            '          data-desktop-height="170"\n' +
            '          data-mobile-height="165"\n' +
            '          data-ad-breakpoint="768"\n' +
            '          title="Advertisement" scrolling="no"\n' +
            '          style="border:0;width:100%;height:170px;"></iframe>\n' +
            `  <iframe id="fixed-frame" src="${adOrigin}/serve-ad.php?zone=main&amp;keep=yes"\n` +
            '          title="Advertisement" scrolling="no"\n' +
            '          style="border:0;width:100%;height:180px;"></iframe>\n' +
            `  <script src="${adOrigin}/ad-slot.js" defer></script>\n` +
            '</body></html>');

        const parentFrameState = async () => browser.eval(mainSession, `(() => {
            const r = document.getElementById('responsive-frame');
            const f = document.getElementById('fixed-frame');
            return {
                rsrc: r ? (r.getAttribute('src') || '') : '',
                rheight: r ? getComputedStyle(r).height : '',
                fsrc: f ? (f.getAttribute('src') || '') : ''
            };
        })()`);
        const zoneOf = (src) => {
            try { return new URL(src, 'http://localhost').searchParams.get('zone') || ''; }
            catch (e) { return ''; }
        };
        const keepOf = (src) => {
            try { return new URL(src, 'http://localhost').searchParams.get('keep') || ''; }
            catch (e) { return ''; }
        };
        const waitResponsive = async (zone, height, timeout = 12000) => {
            let last = '';
            const end = Date.now() + timeout;
            while (Date.now() < end) {
                const s = await parentFrameState();
                last = JSON.stringify(s);
                if (zoneOf(s.rsrc) === zone && s.rheight === height + 'px'
                    && zoneOf(s.fsrc) === zone && keepOf(s.fsrc) === 'yes') {
                    return s;
                }
                await sleep(150);
            }
            throw new Error('Responsive switch did not reach ' + zone + ' at ' + height + 'px (' + last + ')');
        };

        await browser.setViewport(1000, 900);
        await browser.navigate('http://localhost' + parentBase + 'responsive.html');
        let frameState = await waitResponsive('main', 170);
        check('responsive: initial viewport uses main zone and 170px height',
            zoneOf(frameState.rsrc) === 'main' && frameState.rheight === '170px',
            frameState.rsrc + ' height=' + frameState.rheight);
        check('responsive: fixed iframe keeps keep=yes on initial main zone',
            zoneOf(frameState.fsrc) === 'main' && keepOf(frameState.fsrc) === 'yes',
            frameState.fsrc);
        let respMain = await browser.waitForFrameImage('main', false, 'Main zone ad');
        let fixedMain = await browser.waitForFrameImage('main', true, 'Main zone ad');
        check('responsive: both iframes show the desktop main ad',
            respMain.info.alt === 'Main zone ad' && fixedMain.info.alt === 'Main zone ad');

        await browser.setViewport(500, 900);
        frameState = await waitResponsive('mobile', 165);
        check('responsive: narrow viewport switches to mobile zone and 165px height',
            zoneOf(frameState.rsrc) === 'mobile' && frameState.rheight === '165px',
            frameState.rsrc + ' height=' + frameState.rheight);
        check('responsive: fixed iframe switches to mobile and keeps keep=yes',
            zoneOf(frameState.fsrc) === 'mobile' && keepOf(frameState.fsrc) === 'yes',
            frameState.fsrc);
        let respMobile = await browser.waitForFrameImage('mobile', false, 'Mobile zone ad');
        let fixedMobile = await browser.waitForFrameImage('mobile', true, 'Mobile zone ad');
        check('responsive: both iframes show the mobile ad after resize',
            respMobile.info.alt === 'Mobile zone ad' && fixedMobile.info.alt === 'Mobile zone ad');

        await browser.setViewport(1000, 900);
        frameState = await waitResponsive('main', 170);
        check('responsive: wide viewport switches back to main zone and 170px height',
            zoneOf(frameState.rsrc) === 'main' && frameState.rheight === '170px',
            frameState.rsrc + ' height=' + frameState.rheight);
        check('responsive: fixed iframe switches back to main and keeps keep=yes',
            zoneOf(frameState.fsrc) === 'main' && keepOf(frameState.fsrc) === 'yes',
            frameState.fsrc);
        respMain = await browser.waitForFrameImage('main', false, 'Main zone ad');
        fixedMain = await browser.waitForFrameImage('main', true, 'Main zone ad');
        check('responsive: both iframes show the desktop ad after switching back',
            respMain.info.alt === 'Main zone ad' && fixedMain.info.alt === 'Main zone ad');

        // -----------------------------------------------------------------
        // C. Cross-site video overlay cases
        // -----------------------------------------------------------------
        console.log('--- Video overlay cases');
        const pageVideoUrl = 'http://localhost' + parentBase + 'page-video.webm';
        writeFileEnsure(env.parentPath, 'video.html',
            '<!doctype html><html><head><meta charset="utf-8"><title>Video overlay test</title></head><body>\n' +
            `  <div id="video-wrap" data-video-ad-src="${adOrigin}/serve-ad.php?zone=video&amp;overlay=1">\n` +
            `    <video id="page-video" src="${pageVideoUrl}" muted playsinline controls></video>\n` +
            '  </div>\n' +
            `  <script src="http://127.0.0.1/${folder}/assets/js/video-overlay.js" defer></script>\n` +
            '</body></html>');

        const pageVideoState = async () => browser.eval(mainSession, `(() => {
            const slot = document.querySelectorAll('.fmads-video-ad-slot').length;
            const v = document.getElementById('page-video');
            const visible = !!(v && v.isConnected && getComputedStyle(v).display !== 'none'
                && v.getBoundingClientRect().width > 0);
            return { slot, shown: window.fmadsVideoAdShown === true, hasPageVideo: !!(v && v.isConnected), visible };
        })()`);

        const waitSlotPresent = async (timeout = 25000) => {
            const end = Date.now() + timeout;
            let last = '';
            while (Date.now() < end) {
                try {
                    const s = await pageVideoState();
                    last = JSON.stringify(s);
                    if (s.shown && s.slot === 1) return s;
                } catch (e) {
                    last = String(e.message || e);
                }
                await sleep(100);
            }
            throw new Error('Ad slot did not appear (' + last + ')');
        };

        const waitSlotGone = async (timeout = 25000) => {
            const end = Date.now() + timeout;
            let last = '';
            while (Date.now() < end) {
                try {
                    const s = await pageVideoState();
                    last = JSON.stringify(s);
                    if (s.shown && s.slot === 0) return s;
                } catch (e) {
                    last = String(e.message || e);
                }
                await sleep(100);
            }
            throw new Error('Ad slot did not close (' + last + ')');
        };

        // Case 1: no active video ad.
        kit('reset', { dbName: env.dbName });
        await browser.navigate('http://localhost' + parentBase + 'video.html?case=noad');
        let state = await waitSlotGone();
        check('video no-ad: ad slot closes when no video ad is ready',
            state.shown && state.slot === 0, JSON.stringify(state));
        check('video no-ad: page video is still present and visible',
            state.hasPageVideo && state.visible, JSON.stringify(state));

        // Case 2: wrong-origin close message ignored, then real Skip click closes.
        kit('reset', { dbName: env.dbName });
        kitAddAd(env, {
            zone: 'video',
            ad_type: 'video',
            image_path: '',
            video_path: 'uploads/test-video.webm',
            duration_seconds: 3,
            alt_text: 'Video zone ad',
            destination_url: 'https://example.com/video-destination',
        });
        await browser.navigate('http://localhost' + parentBase + 'video.html?case=skip');
        state = await waitSlotPresent();
        check('video skip: active video ad opens the overlay slot',
            state.shown && state.slot === 1, JSON.stringify(state));
        const videoFrame = await browser.waitForAttachedIframe('video');
        const videoReady = await browser.waitFor(async () => {
            try {
                const info = await browser.eval(videoFrame.sessionId, `(() => {
                    const v = document.getElementById('fmads-video');
                    const skip = document.getElementById('fmads-skip');
                    if (!v || !skip) return null;
                    try {
                        // Hold the 3-second test video so it cannot end before the Skip click.
                        if (!v.dataset.fmSkipHold) {
                            v.dataset.fmSkipHold = '1';
                            try {
                                Object.defineProperty(v, 'play', {
                                    value: () => Promise.resolve(),
                                    configurable: true
                                });
                            } catch (e) {}
                        }
                        if (typeof v.pause === 'function') v.pause();
                    } catch (e) {}
                    return {
                        skip: true,
                        error: v.error ? v.error.code : null,
                        readyState: v.readyState,
                        paused: v.paused,
                        ended: v.ended,
                        hasSource: !!v.querySelector('source')
                    };
                })()`);
                if (info && info.skip && info.hasSource && info.readyState >= 2 && info.paused && !info.ended) {
                    return info;
                }
            } catch (e) {}
            return null;
        }, 20000, 100);
        check('video skip: cross-site ad iframe loaded video and Skip button',
            videoReady.skip && videoReady.hasSource && videoReady.paused && !videoReady.ended,
            JSON.stringify(videoReady));

        await browser.eval(mainSession,
            `window.postMessage({ type: 'fmads-video-ad-close' }, '*'); true`);
        await sleep(700);
        const afterWrongOrigin = await pageVideoState();
        check('video skip: close message from wrong origin is ignored',
            afterWrongOrigin.slot === 1, JSON.stringify(afterWrongOrigin));

        await browser.clickSelector(videoFrame.sessionId, '#fmads-skip');
        state = await waitSlotGone(10000);
        check('video skip: real Skip click closes the slot and shows page video',
            state.slot === 0 && state.hasPageVideo && state.visible, JSON.stringify(state));

        // Case 3: active video ad plays to the end and closes the slot.
        await browser.navigate('http://localhost' + parentBase + 'video.html?case=end');
        await waitSlotPresent();
        const endFrame = await browser.waitForAttachedIframe('video');
        let sawLoaded = false;
        let sawEnded = false;
        let sawError = null;
        let maxTime = 0;
        let lastVideo = null;
        let closedState = null;
        const playEnd = Date.now() + 25000;
        while (Date.now() < playEnd) {
            const parentState = await pageVideoState();
            if (parentState.shown && parentState.slot === 0) {
                closedState = parentState;
                break;
            }
            try {
                const vs = await browser.eval(endFrame.sessionId, `(() => {
                    const v = document.getElementById('fmads-video');
                    if (!v) return null;
                    return {
                        readyState: v.readyState,
                        ended: v.ended,
                        error: v.error ? v.error.code : null,
                        currentTime: v.currentTime,
                        duration: v.duration
                    };
                })()`);
                if (vs) {
                    lastVideo = vs;
                    if (vs.error !== null) sawError = vs.error;
                    if (vs.error === null && vs.readyState >= 2) sawLoaded = true;
                    if (vs.ended) sawEnded = true;
                    if (Number.isFinite(vs.currentTime)) maxTime = Math.max(maxTime, vs.currentTime);
                }
            } catch (e) {
                // Iframe target may detach when the slot closes.
            }
            await sleep(100);
        }
        if (!closedState) closedState = await pageVideoState();
        check('video ended: ad video loaded and played without media error',
            sawLoaded && sawError === null && maxTime >= 1,
            'loaded=' + sawLoaded + ' error=' + sawError + ' maxTime=' + maxTime + ' last=' + JSON.stringify(lastVideo));
        check('video ended: slot closes after playback ends',
            closedState.shown && closedState.slot === 0,
            JSON.stringify(closedState));
        check('video ended: page video remains visible after ad closes',
            closedState.hasPageVideo && closedState.visible, JSON.stringify(closedState));

        console.log('\nPassed: ' + passed + ', Failed: ' + failed);
    } finally {
        await stopEdge(edge);
        if (env) {
            try { kit('destroy', env); } catch (e) { console.error('Cleanup warning: ' + e.message); }
        }
        for (const dir of tempRoots) {
            try { fs.rmSync(dir, { recursive: true, force: true }); } catch (e) {}
        }
    }

    process.exitCode = failed > 0 ? 1 : 0;
}

main().catch((error) => {
    console.error('ERROR: ' + (error && error.message ? error.message : error));
    process.exitCode = 1;
});
