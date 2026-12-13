import assert from 'node:assert/strict';
import { execFile, spawn, spawnSync } from 'node:child_process';
import fs from 'node:fs/promises';
import http from 'node:http';
import net from 'node:net';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);
const require = createRequire(import.meta.url);
const npmGlobalRoot = spawnSync('npm.cmd', ['root', '-g'], { encoding: 'utf8', shell: true }).stdout.trim();
const { chromium } = require(path.join(npmGlobalRoot, 'playwright', 'index.js'));
const AXE_PATH = path.join(npmGlobalRoot, '@axe-core', 'cli', 'node_modules', 'axe-core', 'axe.min.js');

const DEMO_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const SITE_ROOT = DEMO_ROOT;
const WP_SITE = path.join(SITE_ROOT, 'wp-site');
const WP_CLI = process.env.WP_PLAYGROUND_CLI || path.join(DEMO_ROOT, 'tools', 'wp-playground', 'wp-playground-localhost.mjs');
const WP_CACHE = process.env.WP_CACHE_DIR || path.join(DEMO_ROOT, 'tools', 'wp-cache');
const RANKX_DIR = process.env.RANKX_DIR || '';
const EVIDENCE_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'evidence');
const LIGHTHOUSE_CLI = process.env.LIGHTHOUSE_CLI || '';
const CHROME_PATH = process.env.CHROME_PATH || undefined;
const PORT = 9411;
const ORIGIN = `http://127.0.0.1:${PORT}`;

function parseMode() {
  const arg = process.argv.find((a) => a.startsWith('--mode='));
  const mode = arg ? arg.split('=')[1] : 'baseline';
  if (mode !== 'baseline' && mode !== 'post-fix') {
    throw new Error(`Invalid --mode="${mode}". Expected baseline or post-fix.`);
  }
  return mode;
}

function runPs(script) {
  const encoded = Buffer.from(script, 'utf16le').toString('base64');
  return execFileAsync(
    'powershell.exe',
    ['-NoProfile', '-NonInteractive', '-EncodedCommand', encoded],
    { windowsHide: true, maxBuffer: 8 * 1024 * 1024 }
  );
}

function tcpConnectCheck(host, port, timeoutMs = 2000) {
  return new Promise((resolve) => {
    const socket = net.createConnection({ host, port, timeout: timeoutMs });
    let done = false;
    const finish = (reachable, code) => {
      if (done) return;
      done = true;
      socket.destroy();
      resolve({ host, port, reachable, code });
    };
    socket.on('connect', () => finish(true, 'CONNECTED'));
    socket.on('timeout', () => finish(false, 'ETIMEDOUT'));
    socket.on('error', (err) => finish(false, err.code || 'ERROR'));
  });
}

function directHttpGet(targetUrl, { maxRedirects = 0, timeoutMs = 45000 } = {}) {
  return new Promise((resolve, reject) => {
    const t0 = performance.now();
    const u = new URL(targetUrl);
    const req = http.request(
      {
        hostname: u.hostname.replace(/^\[|\]$/g, ''),
        port: Number(u.port || 80),
        path: `${u.pathname}${u.search}`,
        method: 'GET',
        timeout: timeoutMs,
        headers: { Connection: 'close', 'User-Agent': 'Quadvexa-Demo-Auditor/1.0' },
      },
      (res) => {
        const chunks = [];
        res.on('data', (c) => chunks.push(c));
        res.on('end', async () => {
          const body = Buffer.concat(chunks).toString('utf8');
          const elapsedMs = Math.round(performance.now() - t0);
          const status = res.statusCode ?? 0;
          const loc = res.headers.location ?? null;
          if (maxRedirects > 0 && status >= 300 && status < 400 && loc) {
            try {
              const next = new URL(loc, targetUrl).href;
              const hop = await directHttpGet(next, { maxRedirects: maxRedirects - 1, timeoutMs });
              resolve({
                initialStatus: status,
                redirectLocation: loc,
                finalStatus: hop.finalStatus ?? hop.status,
                finalUrl: hop.finalUrl ?? next,
                hops: 1 + (hop.hops ?? 0),
                headers: hop.headers,
                body: hop.body,
                elapsedMs: elapsedMs + hop.elapsedMs,
              });
              return;
            } catch (err) {
              reject(err);
              return;
            }
          }
          resolve({
            status,
            finalStatus: status,
            finalUrl: targetUrl,
            hops: 0,
            redirectLocation: loc,
            headers: res.headers,
            body,
            elapsedMs,
          });
        });
      }
    );
    req.on('timeout', () => req.destroy(new Error(`HTTP timeout for ${targetUrl}`)));
    req.on('error', reject);
    req.end();
  });
}

async function stopTree(pid) {
  if (!pid) return;
  try {
    await execFileAsync('taskkill', ['/PID', String(pid), '/T', '/F'], { windowsHide: true });
  } catch {}
  await new Promise((r) => setTimeout(r, 1200));
}

async function startPlayground(logPath) {
  const { stdout: preCount } = await runPs(
    `@(Get-NetTCPConnection -LocalPort ${PORT} -State Listen -ErrorAction SilentlyContinue).Count`
  );
  if (Number(preCount.trim()) !== 0) {
    throw new Error(`Port ${PORT} already in use before audit start`);
  }
  const t0 = performance.now();
  const child = spawn(
    process.execPath,
    [
      WP_CLI,
      'server',
      `--port=${PORT}`,
      '--wp=7.2',
      '--php=8.3',
      '--mount-dir-before-install',
      WP_SITE,
      '/wordpress',
      '--wordpress-install-mode=do-not-attempt-installing',
      '--define-bool',
      'WP_HTTP_BLOCK_EXTERNAL',
      'true',
      '--define-bool',
      'WP_CACHE',
      'true',
    ],
    {
      cwd: SITE_ROOT,
      env: { ...process.env, USERPROFILE: WP_CACHE },
      stdio: ['ignore', 'pipe', 'pipe'],
    }
  );
  let logs = '';
  const state = { exited: false, code: null };
  child.stdout.on('data', (d) => (logs += d.toString('utf8')));
  child.stderr.on('data', (d) => (logs += d.toString('utf8')));
  child.on('exit', (code) => {
    state.exited = true;
    state.code = code;
  });

  const deadline = Date.now() + 240000;
  let ready = false;
  while (Date.now() < deadline) {
    if (state.exited) throw new Error(`Playground exited early (${state.code}):\n${logs}`);
    const tcp = await tcpConnectCheck('127.0.0.1', PORT, 800);
    if (tcp.reachable && /WordPress is running on/i.test(logs)) {
      ready = true;
      break;
    }
    await new Promise((r) => setTimeout(r, 900));
  }
  if (!ready) {
    await stopTree(child.pid);
    throw new Error(`Timed out waiting for Playground:\n${logs}`);
  }

  const { stdout: listenJson } = await runPs(
    `@(Get-NetTCPConnection -LocalPort ${PORT} -State Listen | Select-Object LocalAddress, LocalPort, OwningProcess) | ConvertTo-Json -Compress`
  );
  const parsedListeners = JSON.parse(listenJson.trim() || '[]');
  const listeners = Array.isArray(parsedListeners) ? parsedListeners : [parsedListeners];
  assert.ok(listeners.every((l) => l.LocalAddress === '127.0.0.1'), `Non-loopback listener: ${JSON.stringify(listeners)}`);

  const warm = await directHttpGet(`${ORIGIN}/`, { maxRedirects: 2, timeoutMs: 60000 });
  if (logPath) await fs.writeFile(logPath, logs, 'utf8');
  return { child, startupElapsedMs: Math.round(performance.now() - t0), listeners, warmStatus: warm.finalStatus };
}

function runRankX(scriptName, args, outPath) {
  const res = spawnSync(process.execPath, [path.join(RANKX_DIR, scriptName), ...args, '--json'], {
    cwd: SITE_ROOT,
    encoding: 'utf8',
    timeout: 300000,
    maxBuffer: 12 * 1024 * 1024,
  });
  let parsed = null;
  try {
    parsed = JSON.parse(res.stdout);
  } catch {
    parsed = { parseError: true, rawStdout: (res.stdout || '').slice(0, 2000) };
  }
  return fs
    .writeFile(outPath, JSON.stringify({ exitCode: res.status, result: parsed, stderr: (res.stderr || '').trim() }, null, 2), 'utf8')
    .then(() => ({ scriptName, args, exitCode: res.status, parsed }));
}

function summarizeRankXPage(p) {
  const facts = p.parsed?.facts || {};
  const findings = p.parsed?.findings || [];
  const counts = { error: 0, warn: 0, info: 0 };
  for (const f of findings) {
    if (f.level && counts[f.level] !== undefined) counts[f.level] += 1;
  }
  return {
    exitCode: p.exitCode,
    url: p.args[0],
    title: facts.title ?? null,
    description: facts.description ?? null,
    canonical: facts.canonical ?? null,
    robots: facts.robotsMeta?.map((m) => m.content).join(', ') || null,
    words: facts.words ?? null,
    chars: facts.textChars ?? null,
    h1Count: facts.h1Count ?? null,
    jsonLdErrors: findings.filter((f) => f.rule === 'json-ld-parse').length,
    jsonLdCount: facts.jsonLdBlocks ?? 0,
    jsonLdTypes: facts.types ?? [],
    counts,
    findingRules: findings.map((f) => `${f.level}:${f.rule}`),
  };
}

function extractMetaCanonicalAndSchema(html) {
  const canMatch = html.match(/<link[^>]+rel=["']canonical["'][^>]*href=["']([^"']+)["']/i) || html.match(/<link[^>]+href=["']([^"']+)["'][^>]*rel=["']canonical["']/i);
  const robotsMatch = html.match(/<meta[^>]+name=["']robots["'][^>]*content=["']([^"']+)["']/i) || html.match(/<meta[^>]+content=["']([^"']+)["'][^>]*name=["']robots["']/i);
  const titleMatch = html.match(/<title[^>]*>([\s\S]*?)<\/title>/i);
  const schemas = [];
  for (const m of html.matchAll(/<script[^>]+type=["']application\/ld\+json["'][^>]*>([\s\S]*?)<\/script>/gi)) {
    try {
      schemas.push(JSON.parse(m[1]));
    } catch {
      schemas.push({ parseError: true, raw: m[1].slice(0, 120) });
    }
  }
  return {
    title: titleMatch ? titleMatch[1].trim() : null,
    canonical: canMatch ? canMatch[1] : null,
    robotsMeta: robotsMatch ? robotsMatch[1] : null,
    schemas,
  };
}

function validateShoppingXml(xmlText) {
  if (!xmlText.includes('<rss') || !xmlText.includes('<channel>')) {
    return { validXml: false, itemCount: 0, errors: ['Missing RSS 2.0 <rss>/<channel> wrapper'] };
  }
  const items = [...xmlText.matchAll(/<item>([\s\S]*?)<\/item>/g)].map((m) => m[1]);
  const errors = [];
  const sampleItems = [];
  const ids = new Set();
  for (const raw of items) {
    const tag = (name) => {
      const m = raw.match(new RegExp(`<${name}>(?:<!\\[CDATA\\[)?([\\s\\S]*?)(?:\\]\\]>)?<\\/${name}>`));
      return m ? m[1].trim() : null;
    };
    const id = tag('g:id');
    const title = tag('g:title');
    const link = tag('g:link');
    const img = tag('g:image_link');
    const avail = tag('g:availability');
    const price = tag('g:price');
    const brand = tag('g:brand');
    const cond = tag('g:condition');
    if (!id) errors.push('Missing g:id');
    else if (ids.has(id)) errors.push(`Duplicate g:id ${id}`);
    else ids.add(id);
    if (!title) errors.push(`Missing g:title for ${id}`);
    if (!link || !/^http:\/\/127\.0\.0\.1:9411\//.test(link)) errors.push(`Invalid g:link for ${id}`);
    if (!img || !/^http:\/\/127\.0\.0\.1:9411\//.test(img)) errors.push(`Invalid g:image_link for ${id}`);
    if (!['in_stock', 'out_of_stock', 'preorder', 'backorder'].includes(avail)) errors.push(`Invalid g:availability (${avail}) for ${id}`);
    if (!price || !/^\d+\.\d{2} USD$/.test(price)) errors.push(`Invalid g:price (${price}) for ${id}`);
    if (!brand) errors.push(`Missing g:brand for ${id}`);
    if (cond !== 'new') errors.push(`Invalid g:condition (${cond}) for ${id}`);
    if (sampleItems.length < 6 || ['woo-fashion-jacket', 'woo-fashion-socks', 'woo-vneck-tee'].includes(id)) {
      sampleItems.push({ id, title, avail, price, salePrice: tag('g:sale_price') });
    }
  }
  return { validXml: errors.length === 0 && items.length >= 20, itemCount: items.length, errors, sampleItems };
}

function median(nums) {
  const valid = nums.filter((n) => typeof n === 'number' && !Number.isNaN(n)).sort((a, b) => a - b);
  if (valid.length === 0) return null;
  const mid = Math.floor(valid.length / 2);
  return valid.length % 2 === 1 ? valid[mid] : Number(((valid[mid - 1] + valid[mid]) / 2).toFixed(4));
}

async function runLighthouseSingle(url, outputPath, extraFlags = []) {
  const cleanEnv = { ...process.env, CHROME_PATH };
  delete cleanEnv.http_proxy;
  delete cleanEnv.https_proxy;
  delete cleanEnv.HTTP_PROXY;
  delete cleanEnv.HTTPS_PROXY;

  const args = [
    LIGHTHOUSE_CLI,
    url,
    '--output=json',
    `--output-path=${outputPath}`,
    '--quiet',
    '--chrome-flags=--headless=new',
    '--chrome-flags=--no-proxy-server',
    "--chrome-flags=--host-resolver-rules='MAP * ~NOTFOUND, EXCLUDE 127.0.0.1'",
    ...extraFlags,
  ];
  const t0 = performance.now();
  let exitCode = 0;
  let stderr = '';
  try {
    const res = await execFileAsync(process.execPath, args, { env: cleanEnv, timeout: 180000, maxBuffer: 8 * 1024 * 1024, windowsHide: true });
    stderr = res.stderr || '';
  } catch (err) {
    exitCode = err.code ?? 1;
    stderr = err.stderr || err.message || '';
  }
  const lhr = JSON.parse(await fs.readFile(outputPath, 'utf8'));
  const pct = (id) => (typeof lhr.categories?.[id]?.score === 'number' ? Math.round(lhr.categories[id].score * 100) : null);
  return {
    exitCode,
    durationMs: Math.round(performance.now() - t0),
    reportPath: outputPath,
    categories: {
      performance: pct('performance'),
      accessibility: pct('accessibility'),
      bestPractices: pct('best-practices'),
      seo: pct('seo'),
    },
    metrics: {
      fcpMs: Math.round(lhr.audits?.['first-contentful-paint']?.numericValue ?? 0),
      lcpMs: Math.round(lhr.audits?.['largest-contentful-paint']?.numericValue ?? 0),
      cls: Number((lhr.audits?.['cumulative-layout-shift']?.numericValue ?? 0).toFixed(4)),
      tbtMs: Math.round(lhr.audits?.['total-blocking-time']?.numericValue ?? 0),
      speedIndexMs: Math.round(lhr.audits?.['speed-index']?.numericValue ?? 0),
      ttfbMs: Math.round(lhr.audits?.['server-response-time']?.numericValue ?? 0),
    },
    robotsTxtAuditScore: lhr.audits?.['robots-txt']?.score ?? null,
    stderrSnippet: stderr.trim().slice(0, 240),
  };
}

async function runPlaywrightSuite(mode, outModeDir, screenshotDir) {
  const axeSource = await fs.readFile(AXE_PATH, 'utf8');
  const browser = await chromium.launch({
    ...(CHROME_PATH ? { executablePath: CHROME_PATH } : {}),
    headless: true,
    args: ['--no-proxy-server', '--disable-background-networking'],
  });
  const result = { pages: {}, preConsentCheck: {}, checkoutFlow: {}, adminRegression: {} };
  try {
    const viewTargets = [
      { key: 'home', url: `${ORIGIN}/`, shot: `${mode}-home` },
      { key: 'shop', url: `${ORIGIN}/shop/`, shot: `${mode}-shop` },
      { key: 'categoryClothing', url: `${ORIGIN}/product-category/clothing/`, shot: null },
      { key: 'productHoodieLogo', url: `${ORIGIN}/product/hoodie-with-logo/`, shot: `${mode}-product-hoodie` },
      { key: 'productVneckTee', url: `${ORIGIN}/product/v-neck-t-shirt/`, shot: `${mode}-product-variable` },
      { key: 'sizeGuide', url: `${ORIGIN}/size-guide-and-care/`, shot: `${mode}-size-guide` },
      { key: 'contact', url: `${ORIGIN}/contact/`, shot: null },
    ];

    const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
    const page = await ctx.newPage();
    const externalUrls = [];
    page.on('request', (r) => {
      const u = r.url();
      if (/^https?:\/\//i.test(u) && !u.startsWith(ORIGIN)) externalUrls.push(u);
    });

    // Visit Home first cleanly to verify pre-consent cookies before clicking any banner
    await page.goto(`${ORIGIN}/`, { waitUntil: 'networkidle', timeout: 60000 });
    const preCookies = await ctx.cookies();
    const hasGaBeforeConsent = preCookies.some((c) => c.name === '_ga_demo_wc' || c.name === 'qv_demo_analytics');
    const consentBannerVisible = await page.locator('#qv-consent-banner').isVisible().catch(() => false);
    result.preConsentCheck = {
      cookieNamesBeforeAction: preCookies.map((c) => c.name),
      hasTrackingCookieBeforeConsent: hasGaBeforeConsent,
      consentBannerVisible,
    };

    for (const vp of [
      { name: 'desktop', width: 1366, height: 900 },
      { name: 'mobile', width: 390, height: 844 },
    ]) {
      await page.setViewportSize({ width: vp.width, height: vp.height });
      result.pages[vp.name] = {};
      for (const t of viewTargets) {
        await page.goto(t.url, { waitUntil: 'domcontentloaded', timeout: 60000 });
        await page.addScriptTag({ content: axeSource });
        const domCheck = await page.evaluate(async () => {
          const overflowPx = document.documentElement.scrollWidth - document.documentElement.clientWidth;
          const axe = await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } });
          return {
            overflowPx,
            violationCount: axe.violations.length,
            violations: axe.violations.map((v) => ({ id: v.id, impact: v.impact, nodes: v.nodes.length, help: v.help })),
          };
        });
        result.pages[vp.name][t.key] = domCheck;
        if (t.shot) {
          await page.screenshot({ path: path.join(screenshotDir, `${t.shot}-${vp.name}.png`), fullPage: false });
        }
      }
    }

    // Opt-in consent + Variable Product + Cart + Checkout + Order confirmation + Telemetry verification
    await page.setViewportSize({ width: 1366, height: 900 });
    await page.goto(`${ORIGIN}/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    if (await page.locator('#qv-consent-accept').count()) {
      await page.click('#qv-consent-accept');
      await page.waitForTimeout(300);
    }

    await page.goto(`${ORIGIN}/product/v-neck-t-shirt/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.selectOption('#pa_color', 'blue');
    await page.selectOption('#pa_size', 'medium');
    await page.waitForSelector('.woocommerce-variation-price .woocommerce-Price-amount', { timeout: 15000 });
    const selectedVariantPrice = await page.locator('.woocommerce-variation-price .woocommerce-Price-amount').first().innerText();
    await page.click('button.single_add_to_cart_button');
    await page.waitForLoadState('domcontentloaded');

    await page.goto(`${ORIGIN}/product/hoodie-with-logo/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const stockBefore = await page.locator('.summary p.stock').innerText();
    await page.click('button.single_add_to_cart_button');
    await page.waitForLoadState('domcontentloaded');

    await page.goto(`${ORIGIN}/cart/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const cartItemCount = await page.locator('table.shop_table.cart tr.cart_item').count();
    await page.screenshot({ path: path.join(screenshotDir, `${mode}-cart-desktop.png`) });

    await page.goto(`${ORIGIN}/checkout/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.fill('#billing_first_name', 'Nikhil');
    await page.fill('#billing_last_name', 'DemoAudit');
    await page.fill('#billing_address_1', '100 Demo Commerce Plaza');
    await page.fill('#billing_city', 'Austin');
    await page.selectOption('#billing_state', 'TX');
    await page.fill('#billing_postcode', '78701');
    await page.fill('#billing_phone', '5550100199');
    await page.fill('#billing_email', 'audit-buyer@example.invalid');
    await page.screenshot({ path: path.join(screenshotDir, `${mode}-checkout-desktop.png`) });
    await page.waitForTimeout(500);
    await page.waitForFunction(() => document.querySelectorAll('.blockOverlay').length === 0, { timeout: 25000 });
    await page.click('#place_order');
    await page.waitForURL(/order-received/, { timeout: 60000 });
    const orderReceivedUrl = page.url();
    const orderId = Number((await page.locator('.woocommerce-order-overview__order strong').innerText()).trim());
    const orderPagePiiLeakInUrl = /demo_email=|audit-buyer/i.test(orderReceivedUrl);

    // Reload thank-you page once to test purchase conversion idempotency
    await page.reload({ waitUntil: 'domcontentloaded', timeout: 60000 });

    await page.goto(`${ORIGIN}/product/hoodie-with-logo/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const stockAfter = await page.locator('.summary p.stock').innerText();

    // WP Admin & WooCommerce HPOS regression
    await page.goto(`${ORIGIN}/wp-login.php`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    if (await page.locator('#user_login').count()) {
      await page.fill('#user_login', 'admin');
      await page.fill('#user_pass', 'password');
      await page.click('#wp-submit');
      await page.waitForURL(/wp-admin/, { timeout: 45000 });
    }
    await page.goto(`${ORIGIN}/wp-admin/admin.php?page=wc-orders`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const ordersHtml = await page.content();
    const orderFoundInAdmin = ordersHtml.includes(`#${orderId}`) || ordersHtml.includes('DemoAudit');

    // Check offline telemetry log in WP options if present (`post-fix` idempotent tracker)
    const telemetryOpt = await page.evaluate(async () => {
      try {
        const res = await fetch('/?qv_telemetry_debug=1');
        if (!res.ok) return null;
        return await res.json();
      } catch {
        return null;
      }
    });

    result.checkoutFlow = {
      selectedVariantPrice,
      cartItemCount,
      stockBefore,
      orderReceivedUrl,
      orderId,
      orderPagePiiLeakInUrl,
      stockAfter,
      telemetryDebug: telemetryOpt,
    };
    result.adminRegression = { orderFoundInAdmin };
    result.externalNetworkRequestsCount = externalUrls.length;
    result.externalNetworkRequestsSample = [...new Set(externalUrls)].slice(0, 10);

    await fs.writeFile(path.join(outModeDir, 'playwright-e2e-a11y.json'), JSON.stringify(result, null, 2));
  } finally {
    await browser.close();
  }
  return result;
}

async function main() {
  const mode = parseMode();
  const outModeDir = path.join(EVIDENCE_ROOT, mode);
  const screenshotDir = path.join(EVIDENCE_ROOT, 'screenshots');
  await fs.mkdir(outModeDir, { recursive: true });
  await fs.mkdir(screenshotDir, { recursive: true });

  console.log(`[Audit:${mode}] Starting isolated loopback server...`);
  const srv = await startPlayground(path.join(outModeDir, `playground-${mode}.log`));
  try {
    // 1. Direct HTTP / Redirect / Canonical / Faceted / Sitemap / Shopping Feed probes
    console.log(`[Audit:${mode}] Running HTTP, redirect, faceted nav & Shopping XML feed probes...`);
    const robotsRes = await directHttpGet(`${ORIGIN}/robots.txt`);
    const llmsRes = await directHttpGet(`${ORIGIN}/llms.txt`);
    const sitemapRes = await directHttpGet(`${ORIGIN}/wp-sitemap.xml`);
    const feedRes = await directHttpGet(`${ORIGIN}/feed/shopping-products.xml`);
    const oldCatRes = await directHttpGet(`${ORIGIN}/old-catalog/`, { maxRedirects: 4 });
    const retiredRes = await directHttpGet(`${ORIGIN}/product/legacy-fleece-hoodie-2023/`);
    const missing404Res = await directHttpGet(`${ORIGIN}/nonexistent-sku-404/`);
    const page2Res = await directHttpGet(`${ORIGIN}/shop/page/2/`);
    const facetColorRes = await directHttpGet(`${ORIGIN}/shop/?filter_color=blue`);
    const sortPriceRes = await directHttpGet(`${ORIGIN}/shop/?orderby=price`);
    const priceRangeRes = await directHttpGet(`${ORIGIN}/shop/?min_price=15&max_price=50`);
    const searchRes = await directHttpGet(`${ORIGIN}/?s=hoodie`);
    const jacketRes = await directHttpGet(`${ORIGIN}/product/jacket/`);
    const socksRes = await directHttpGet(`${ORIGIN}/product/socks/`);
    const vneckRes = await directHttpGet(`${ORIGIN}/product/v-neck-t-shirt/`);
    const cartRes = await directHttpGet(`${ORIGIN}/cart/`);
    const checkoutRes = await directHttpGet(`${ORIGIN}/checkout/`);

    const httpProbes = {
      robotsTxt: { status: robotsRes.status, body: robotsRes.body },
      llmsTxt: { status: llmsRes.status, bodyPreview: llmsRes.body.slice(0, 400) },
      wpSitemapIndex: { status: sitemapRes.status, childSitemaps: [...sitemapRes.body.matchAll(/<loc>(.*?)<\/loc>/g)].map((m) => m[1]) },
      shoppingFeedXml: { status: feedRes.status, validation: feedRes.status === 200 ? validateShoppingXml(feedRes.body) : { validXml: false, status: feedRes.status } },
      oldCatalogRedirect: { initialStatus: oldCatRes.initialStatus, hops: oldCatRes.hops, redirectLocation: oldCatRes.redirectLocation, finalStatus: oldCatRes.finalStatus, finalUrl: oldCatRes.finalUrl },
      retiredProduct: { status: retiredRes.status, robotsMeta: extractMetaCanonicalAndSchema(retiredRes.body).robotsMeta },
      true404: { status: missing404Res.status },
      shopPage2: { status: page2Res.status, ...extractMetaCanonicalAndSchema(page2Res.body) },
      facetFilterColor: { status: facetColorRes.status, ...extractMetaCanonicalAndSchema(facetColorRes.body) },
      sortOrderbyPrice: { status: sortPriceRes.status, ...extractMetaCanonicalAndSchema(sortPriceRes.body) },
      filterPriceRange: { status: priceRangeRes.status, ...extractMetaCanonicalAndSchema(priceRangeRes.body) },
      internalSearch: { status: searchRes.status, ...extractMetaCanonicalAndSchema(searchRes.body) },
      outOfStockJacket: { status: jacketRes.status, ...extractMetaCanonicalAndSchema(jacketRes.body) },
      backorderSocks: { status: socksRes.status, ...extractMetaCanonicalAndSchema(socksRes.body) },
      variableVneckTee: { status: vneckRes.status, ...extractMetaCanonicalAndSchema(vneckRes.body) },
      cartRobots: extractMetaCanonicalAndSchema(cartRes.body),
      checkoutRobots: extractMetaCanonicalAndSchema(checkoutRes.body),
    };
    await fs.writeFile(path.join(outModeDir, 'http-probes.json'), JSON.stringify(httpProbes, null, 2));

    // 2. RankX CLI Suite
    console.log(`[Audit:${mode}] Running RankX CLI audit-page, crawl-site, check-sitemap, check-crawlers, analyze-gsc...`);
    const rankxTargets = [
      ['home', `${ORIGIN}/`],
      ['shop', `${ORIGIN}/shop/`],
      ['category-clothing', `${ORIGIN}/product-category/clothing/`],
      ['product-hoodie-logo', `${ORIGIN}/product/hoodie-with-logo/`],
      ['product-vneck-tee', `${ORIGIN}/product/v-neck-t-shirt/`],
      ['product-jacket', `${ORIGIN}/product/jacket/`],
      ['size-guide', `${ORIGIN}/size-guide-and-care/`],
      ['contact', `${ORIGIN}/contact/`],
    ];
    const pageReports = [];
    for (const [slug, url] of rankxTargets) {
      const r = await runRankX('audit-page.mjs', [url], path.join(outModeDir, `rankx-page-${slug}.json`));
      pageReports.push({ slug, ...summarizeRankXPage(r) });
    }
    const crawlMax = mode === 'post-fix' ? '120' : '70';
    const crawlRes = await runRankX('crawl-site.mjs', [ORIGIN, '--max', crawlMax, '--concurrency', '2', '--retry-delay', '1500'], path.join(outModeDir, 'rankx-crawl.json'));
    const sitemapCheckRes = await runRankX('check-sitemap.mjs', [`${ORIGIN}/wp-sitemap.xml`, '--concurrency', '2'], path.join(outModeDir, 'rankx-sitemap.json'));
    const crawlersRes = await runRankX('check-crawlers.mjs', [ORIGIN, '--live'], path.join(outModeDir, 'rankx-crawlers.json'));
    const gscRes = await runRankX('analyze-gsc.mjs', [path.join(EVIDENCE_ROOT, 'baseline', 'gsc-shop-baseline.csv')], path.join(outModeDir, 'rankx-gsc.json'));

    // 3. Playwright Functional + axe-core + Consent + Checkout E2E
    console.log(`[Audit:${mode}] Running Playwright + axe-core + checkout E2E...`);
    const pw = await runPlaywrightSuite(mode, outModeDir, screenshotDir);

    // 4. Sequential 3x Mobile + 3x Desktop Lighthouse on Home and Product Page
    console.log(`[Audit:${mode}] Running 3x Mobile + 3x Desktop Lighthouse on Home and Product...`);
    const lhTargets = [
      { key: 'home', url: `${ORIGIN}/` },
      { key: 'product', url: `${ORIGIN}/product/hoodie-with-logo/` },
    ];
    const lighthouse = {};
    for (const lt of lhTargets) {
      const mobileRuns = [];
      const desktopRuns = [];
      for (let i = 1; i <= 3; i++) {
        mobileRuns.push(await runLighthouseSingle(lt.url, path.join(outModeDir, `lh-${lt.key}-mobile-${i}.json`)));
        desktopRuns.push(await runLighthouseSingle(lt.url, path.join(outModeDir, `lh-${lt.key}-desktop-${i}.json`), ['--preset=desktop']));
      }
      const medStats = (runs) => ({
        performance: median(runs.map((r) => r.categories.performance)),
        accessibility: median(runs.map((r) => r.categories.accessibility)),
        bestPractices: median(runs.map((r) => r.categories.bestPractices)),
        seo: median(runs.map((r) => r.categories.seo)),
        fcpMs: median(runs.map((r) => r.metrics.fcpMs)),
        lcpMs: median(runs.map((r) => r.metrics.lcpMs)),
        cls: median(runs.map((r) => r.metrics.cls)),
        tbtMs: median(runs.map((r) => r.metrics.tbtMs)),
      });
      lighthouse[lt.key] = {
        mobileMedian: medStats(mobileRuns),
        desktopMedian: medStats(desktopRuns),
        mobileRuns,
        desktopRuns,
      };
    }

    const summary = {
      auditedAt: new Date().toISOString(),
      mode,
      strictLoopbackListeners: srv.listeners,
      rankxSummary: {
        pageReports,
        crawlFindings: crawlRes.parsed?.findings ?? [],
        crawlStats: crawlRes.parsed?.facts ?? null,
        sitemapFindings: sitemapCheckRes.parsed?.findings ?? [],
        sitemapExitCode: sitemapCheckRes.exitCode,
        crawlersFindings: crawlersRes.parsed?.findings ?? [],
        gscExitCode: gscRes.exitCode,
      },
      httpProbesSummary: {
        robotsStatus: httpProbes.robotsTxt.status,
        sitemapChildren: httpProbes.wpSitemapIndex.childSitemaps,
        shoppingFeedValid: httpProbes.shoppingFeedXml.validation.validXml,
        shoppingFeedItems: httpProbes.shoppingFeedXml.validation.itemCount ?? 0,
        oldCatalogHops: httpProbes.oldCatalogRedirect.hops,
        oldCatalogInitialStatus: httpProbes.oldCatalogRedirect.initialStatus,
        retiredStatus: httpProbes.retiredProduct.status,
        true404Status: httpProbes.true404.status,
        facetColorCanonical: httpProbes.facetFilterColor.canonical,
        facetColorRobots: httpProbes.facetFilterColor.robotsMeta,
        sortPriceCanonical: httpProbes.sortOrderbyPrice.canonical,
        sortPriceRobots: httpProbes.sortOrderbyPrice.robotsMeta,
        page2Canonical: httpProbes.shopPage2.canonical,
      },
      playwrightSummary: {
        preConsentCheck: pw.preConsentCheck,
        checkoutFlow: pw.checkoutFlow,
        adminRegression: pw.adminRegression,
        externalNetworkRequestsCount: pw.externalNetworkRequestsCount,
      },
      lighthouse,
    };

    await fs.writeFile(path.join(outModeDir, `${mode}-summary.json`), JSON.stringify(summary, null, 2));
    console.log(JSON.stringify(summary, null, 2));
  } finally {
    await stopTree(srv.child.pid);
    const { stdout: finalListen } = await runPs(
      `@(Get-NetTCPConnection -LocalPort ${PORT} -State Listen -ErrorAction SilentlyContinue).Count`
    );
    assert.equal(Number(finalListen.trim()), 0, 'Port 9411 must be closed after audit');
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
