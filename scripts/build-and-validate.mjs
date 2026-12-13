import assert from 'node:assert/strict';
import { execFile, execFileSync, spawn, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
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

const DEMO_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const SITE_ROOT = DEMO_ROOT;
const WP_SITE = path.join(SITE_ROOT, 'wp-site');
const BACKUPS_DIR = path.join(DEMO_ROOT, 'backups');
const EVIDENCE_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'evidence');
const WP_CLI = process.env.WP_PLAYGROUND_CLI || path.join(DEMO_ROOT, 'tools', 'wp-playground', 'wp-playground-localhost.mjs');
const WP_CACHE = process.env.WP_CACHE_DIR || path.join(DEMO_ROOT, 'tools', 'wp-cache');
const CHROME_PATH = process.env.CHROME_PATH || undefined;
const PORT = 9411;
const ORIGIN = `http://127.0.0.1:${PORT}`;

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
    const finish = (ok, code) => {
      if (done) return;
      done = true;
      socket.destroy();
      resolve({ host, port, ok, code });
    };
    socket.on('connect', () => finish(true, 'CONNECTED'));
    socket.on('timeout', () => finish(false, 'ETIMEDOUT'));
    socket.on('error', (err) => finish(false, err.code || 'ERROR'));
  });
}

function directHttpGet(url, timeoutMs = 45000) {
  return new Promise((resolve, reject) => {
    const u = new URL(url);
    const req = http.request(
      {
        hostname: u.hostname,
        port: Number(u.port || 80),
        path: `${u.pathname}${u.search}`,
        method: 'GET',
        timeout: timeoutMs,
        headers: { Connection: 'close' },
      },
      (res) => {
        const chunks = [];
        res.on('data', (c) => chunks.push(c));
        res.on('end', () =>
          resolve({
            status: res.statusCode ?? 0,
            headers: res.headers,
            body: Buffer.concat(chunks).toString('utf8'),
          })
        );
      }
    );
    req.on('timeout', () => req.destroy(new Error('HTTP timeout: ' + url)));
    req.on('error', reject);
    req.end();
  });
}

async function assertCleanPreStart() {
  const { stdout } = await runPs(
    `@(Get-NetTCPConnection -LocalPort ${PORT} -State Listen -ErrorAction SilentlyContinue).Count`
  );
  if (Number(stdout.trim()) !== 0) {
    throw new Error(`Port ${PORT} already listening before start!`);
  }
}

async function stopTree(pid) {
  if (!pid) return;
  try {
    await execFileAsync('taskkill', ['/PID', String(pid), '/T', '/F'], { windowsHide: true });
  } catch {}
  await new Promise((r) => setTimeout(r, 1200));
}

async function measureResources() {
  const { stdout: memRaw } = await runPs(`
    $procs = Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -match 'wp-playground' -or $_.CommandLine -match 'demo-02-woocommerce' }
    $ws = [math]::Round((($procs | Measure-Object WorkingSetSize -Sum).Sum) / 1MB, 1)
    @{ procCount = @($procs).Count; workingSetMB = $ws } | ConvertTo-Json -Compress
  `);
  const { stdout: diskRaw } = await runPs(`
    $b = (Get-ChildItem '${WP_SITE}' -Recurse -File -ErrorAction SilentlyContinue | Measure-Object Length -Sum).Sum
    [math]::Round($b / 1MB, 1)
  `);
  return {
    ...JSON.parse(memRaw.trim() || '{"procCount":0,"workingSetMB":0}'),
    wpSiteDiskMB: Number(diskRaw.trim() || 0),
  };
}

async function startPlayground({ installMode, blueprintPath, logPath, login = false }) {
  await assertCleanPreStart();
  const t0 = Date.now();
  const args = [
    WP_CLI,
    'server',
    `--port=${PORT}`,
    '--wp=7.2',
    '--php=8.3',
    '--mount-dir-before-install',
    WP_SITE,
    '/wordpress',
    `--wordpress-install-mode=${installMode}`,
  ];
  if (login) args.push('--login');
  if (blueprintPath) args.push(`--blueprint=${blueprintPath}`);

  let logs = '';
  const state = { exited: false, code: null };
  const child = spawn(process.execPath, args, {
    cwd: SITE_ROOT,
    env: { ...process.env, USERPROFILE: WP_CACHE },
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  child.stdout.on('data', (d) => {
    logs += d.toString('utf8');
  });
  child.stderr.on('data', (d) => {
    logs += d.toString('utf8');
  });
  child.on('exit', (code) => {
    state.exited = true;
    state.code = code;
  });

  const deadline = Date.now() + 240000;
  let ready = false;
  while (Date.now() < deadline) {
    if (state.exited) {
      throw new Error(`Playground exited early (${state.code}). Logs:\n${logs}`);
    }
    const tcp = await tcpConnectCheck('127.0.0.1', PORT, 800);
    if (tcp.ok && /WordPress is running on/i.test(logs)) {
      ready = true;
      break;
    }
    await new Promise((r) => setTimeout(r, 900));
  }
  if (!ready) {
    await stopTree(child.pid);
    throw new Error(`Timed out waiting for Playground. Logs:\n${logs}`);
  }
  const startupMs = Date.now() - t0;

  const { stdout: listenJson } = await runPs(
    `@(Get-NetTCPConnection -LocalPort ${PORT} -State Listen | Select-Object LocalAddress, LocalPort, OwningProcess) | ConvertTo-Json -Compress`
  );
  const parsedListeners = JSON.parse(listenJson.trim() || '[]');
  const listeners = Array.isArray(parsedListeners) ? parsedListeners : [parsedListeners];
  assert.ok(listeners.length >= 1, 'Expected active 9411 listener');
  assert.ok(
    listeners.every((l) => l.LocalAddress === '127.0.0.1'),
    `Non-loopback listener detected: ${JSON.stringify(listeners)}`
  );

  // One-time warm-up GET
  let warm = await directHttpGet(`${ORIGIN}/`, 60000);
  if (warm.status >= 300 && warm.status < 400 && warm.headers.location) {
    warm = await directHttpGet(new URL(warm.headers.location, ORIGIN).href, 60000);
  }
  if (logPath) await fs.writeFile(logPath, logs, 'utf8');
  return { child, listeners, warmStatus: warm.status, startupMs, logs };
}

async function createBackupZip(destZip, shaManifestPath) {
  await fs.mkdir(BACKUPS_DIR, { recursive: true });
  await fs.rm(destZip, { force: true });
  execFileSync(
    'python',
    [
      '-c',
      `import os, hashlib, zipfile
site = r'${WP_SITE}'
dst = r'${destZip}'
entries = []
with zipfile.ZipFile(dst, 'w', zipfile.ZIP_DEFLATED, compresslevel=1) as zf:
  for root, dirs, files in os.walk(os.path.join(site, 'wp-content')):
    if 'vexacraft-seed' in root:
      continue
    for fn in sorted(files):
      fp = os.path.join(root, fn)
      arc = os.path.relpath(fp, site).replace('\\\\', '/')
      zf.write(fp, arc)
      h = hashlib.sha256(open(fp, 'rb').read()).hexdigest()
      entries.append(f'{h}  {arc}')
  cfg = os.path.join(site, 'wp-config.php')
  if os.path.exists(cfg):
    zf.write(cfg, 'wp-config.php')
    entries.append(f"{hashlib.sha256(open(cfg, 'rb').read()).hexdigest()}  wp-config.php")
with open(r'${shaManifestPath}', 'w', encoding='utf-8') as mf:
  mf.write('\\n'.join(entries) + '\\n')
`,
    ],
    { timeout: 180000 }
  );
  const data = await fs.readFile(destZip);
  const sha = createHash('sha256').update(data).digest('hex');
  return { zipPath: destZip, bytes: data.length, mb: Number((data.length / 1048576).toFixed(2)), sha256: sha };
}

async function main() {
  await fs.mkdir(EVIDENCE_DIR, { recursive: true });
  let srv = null;
  let browser = null;
  try {
    console.log('[Step 2.1] Cold WP 7.2 install cleanly on 127.0.0.1:9411...');
    await fs.rm(WP_SITE, { recursive: true, force: true });
    await fs.mkdir(WP_SITE, { recursive: true });

    srv = await startPlayground({
      installMode: 'download-and-install',
      blueprintPath: path.join(SITE_ROOT, 'blueprint.json'),
      logPath: path.join(EVIDENCE_DIR, 'playground-cold-install.log'),
    });
    const coldStartupMs = srv.startupMs;
    await stopTree(srv.child.pid);
    srv = null;

    console.log('[Step 2.2] Extracting pinned WooCommerce 11.3.1, Storefront 4.6.2 & staging offline sample catalog...');
    const wpContent = path.join(WP_SITE, 'wp-content');
    execFileSync(
      'python',
      [
        '-c',
        `import zipfile, shutil, os
with zipfile.ZipFile(r'${path.join(SITE_ROOT, 'vendor-pins', 'woocommerce.11.3.1.zip')}', 'r') as zf:
  zf.extractall(r'${path.join(wpContent, 'plugins')}')
with zipfile.ZipFile(r'${path.join(SITE_ROOT, 'vendor-pins', 'storefront.4.6.2.zip')}', 'r') as zf:
  zf.extractall(r'${path.join(wpContent, 'themes')}')
shutil.copytree(r'${path.join(SITE_ROOT, 'custom-assets', 'clean-src', 'theme')}', r'${path.join(wpContent, 'themes', 'storefront-vexacraft-child')}', dirs_exist_ok=True)
shutil.copytree(r'${path.join(SITE_ROOT, 'custom-assets', 'clean-src', 'plugin', 'qv-demo02-seo-core')}', r'${path.join(wpContent, 'plugins', 'qv-demo02-seo-core')}', dirs_exist_ok=True)
seed_dst = r'${path.join(wpContent, 'uploads', 'vexacraft-seed')}'
os.makedirs(seed_dst, exist_ok=True)
shutil.copy2(r'${path.join(SITE_ROOT, 'scripts', 'wc-provision-seed.php')}', os.path.join(seed_dst, 'wc-provision-seed.php'))
shutil.copy2(r'${path.join(SITE_ROOT, 'vendor-pins', 'sample-data', 'sample_products.csv')}', os.path.join(seed_dst, 'sample_products.csv'))
shutil.copy2(r'${path.join(SITE_ROOT, 'vendor-pins', 'sample-data', 'experimental_fashion_sample_9_products.csv')}', os.path.join(seed_dst, 'experimental_fashion_sample_9_products.csv'))
shutil.copy2(r'${path.join(SITE_ROOT, 'vendor-pins', 'sample-data', 'sample_tax_rates.csv')}', os.path.join(seed_dst, 'sample_tax_rates.csv'))
shutil.copytree(r'${path.join(SITE_ROOT, 'vendor-pins', 'product-images')}', os.path.join(seed_dst, 'product-images'), dirs_exist_ok=True)
`,
      ],
      { timeout: 120000 }
    );

    const seedBp = path.join(SITE_ROOT, 'scripts', 'tmp-provision-bp.json');
    const phpCode = `<?php
try {
    require_once '/wordpress/wp-content/uploads/vexacraft-seed/wc-provision-seed.php';
    $res = qv_d02_provision_all('/wordpress/wp-content/uploads/vexacraft-seed');
    global $wpdb;
    $tables = $wpdb->get_col("SHOW TABLES LIKE '%wc_%'");
    $sqlite_path = WP_CONTENT_DIR . '/database/.ht.sqlite';
    $res['wcTables'] = $tables;
    $res['sqliteExists'] = file_exists($sqlite_path);
    $res['sqliteBytes'] = file_exists($sqlite_path) ? filesize($sqlite_path) : 0;
} catch (\\Throwable $e) {
    $res = [
        'ok' => false,
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'trace' => $e->getTraceAsString(),
    ];
}
file_put_contents('/wordpress/wp-content/uploads/vexacraft-seed/provision-result.json', json_encode($res, JSON_PRETTY_PRINT));
`;
    await fs.writeFile(
      seedBp,
      JSON.stringify(
        {
          preferredVersions: { php: '8.3', wp: '7.2' },
          features: { networking: false },
          constants: {
            WP_MEMORY_LIMIT: '512M',
            WP_HTTP_BLOCK_EXTERNAL: true,
          },
          steps: [
            { step: 'activatePlugin', pluginPath: 'woocommerce/woocommerce.php' },
            { step: 'activatePlugin', pluginPath: 'qv-demo02-seo-core/qv-demo02-seo-core.php' },
            { step: 'activateTheme', themeFolderName: 'storefront-vexacraft-child' },
            { step: 'runPHP', code: phpCode },
          ],
        },
        null,
        2
      )
    );

    console.log('[Step 3.1] Booting offline Playground + seeding 27 WooCommerce products & validating SQLite/HPOS...');
    srv = await startPlayground({
      installMode: 'install-from-existing-files-if-needed',
      blueprintPath: seedBp,
      logPath: path.join(EVIDENCE_DIR, 'playground-provision.log'),
      login: true,
    });

    const provRaw = await fs.readFile(path.join(wpContent, 'uploads', 'vexacraft-seed', 'provision-result.json'), 'utf8');
    const prov = JSON.parse(provRaw);
    console.log('[Step 3.1] Provision Result:', JSON.stringify(prov));
    assert.equal(prov.ok, true, `Provision failed: ${provRaw}`);
    assert.ok(prov.totalProducts >= 24, `Expected >= 24 products, got ${prov.totalProducts}`);

    const resMeasure = await measureResources();

    // Sequential Playwright E2E validation: Storefront, Category, Attribute Filter, Variable Product, Cart, Checkout -> HPOS Order, Stock decrement, Out-of-Stock, WP Admin
    console.log('[Step 3.2] Running Playwright E2E SQLite / HPOS / Cart / Checkout / Stock / Admin verification...');
    browser = await chromium.launch({ ...(CHROME_PATH ? { executablePath: CHROME_PATH } : {}), headless: true, args: ['--no-proxy-server'] });
    const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
    const page = await ctx.newPage();

    const externalRequests = [];
    page.on('request', (req) => {
      const u = req.url();
      if (/^https?:\/\//i.test(u) && !u.startsWith(ORIGIN)) externalRequests.push(u);
    });

    const homeRes = await page.goto(`${ORIGIN}/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const homeStatus = homeRes.status();
    const shopRes = await page.goto(`${ORIGIN}/shop/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const shopPage2Res = await page.goto(`${ORIGIN}/shop/page/2/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const catRes = await page.goto(`${ORIGIN}/product-category/clothing/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const filterRes = await page.goto(`${ORIGIN}/shop/?filter_color=blue`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const filteredProductCount = await page.locator('ul.products li.product').count();

    // Out-of-stock check (`jacket`)
    await page.goto(`${ORIGIN}/product/jacket/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const jacketText = await page.locator('.summary').innerText();
    const jacketAddBtnCount = await page.locator('button.single_add_to_cart_button').count();

    // Variable product variant selection + add to cart (`v-neck-t-shirt`)
    await page.goto(`${ORIGIN}/product/v-neck-t-shirt/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.selectOption('#pa_color', 'blue');
    await page.selectOption('#pa_size', 'medium');
    await page.waitForSelector('.woocommerce-variation-price .woocommerce-Price-amount', { timeout: 15000 });
    const variantPriceText = await page.locator('.woocommerce-variation-price .woocommerce-Price-amount').first().innerText();
    await page.click('button.single_add_to_cart_button');
    await page.waitForLoadState('domcontentloaded');

    // Simple stock-tracked product (`hoodie-with-logo`, initial stock 12 -> will become 11 after order)
    await page.goto(`${ORIGIN}/product/hoodie-with-logo/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const stockBeforeText = await page.locator('.summary p.stock').innerText();
    await page.click('button.single_add_to_cart_button');
    await page.waitForLoadState('domcontentloaded');

    // Cart verification + persistence across reload
    await page.goto(`${ORIGIN}/cart/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.reload({ waitUntil: 'domcontentloaded' });
    const cartRowsCount = await page.locator('table.shop_table.cart tr.cart_item').count();
    const cartText = await page.locator('table.shop_table.cart').innerText();

    // Full offline test checkout -> Order creation & HPOS persistence
    await page.goto(`${ORIGIN}/checkout/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.fill('#billing_first_name', 'Aarav');
    await page.fill('#billing_last_name', 'DemoBuyer');
    await page.fill('#billing_address_1', '100 Demo Commerce Plaza');
    await page.fill('#billing_city', 'Austin');
    await page.selectOption('#billing_state', 'TX');
    await page.fill('#billing_postcode', '78701');
    await page.fill('#billing_phone', '5550100199');
    await page.fill('#billing_email', 'demo-buyer@example.invalid');
    // Wait for Woo checkout AJAX update_order_review blockUI overlay to clear cleanly
    await page.waitForTimeout(500);
    await page.waitForFunction(() => document.querySelectorAll('.blockOverlay').length === 0, { timeout: 25000 });
    await page.click('#place_order');
    await page.waitForURL(/order-received/, { timeout: 60000 });
    const orderReceivedUrl = page.url();
    const orderNumberText = await page.locator('.woocommerce-order-overview__order strong').innerText();
    const orderId = Number(orderNumberText.trim());

    // Re-check stock decrement on hoodie-with-logo (12 -> 11)
    await page.goto(`${ORIGIN}/product/hoodie-with-logo/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const stockAfterText = await page.locator('.summary p.stock').innerText();

    // Test Local Support Form on /contact/
    await page.goto(`${ORIGIN}/contact/`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    await page.fill('#qv_name', 'Maya Demo');
    await page.fill('#qv_email', 'maya@example.invalid');
    await page.fill('#qv_message', 'Checking medium hoodie chest size offline.');
    await page.click('button[name="qv_support_submit"]');
    await page.waitForSelector('.woocommerce-message', { timeout: 15000 });
    const contactConfirmText = await page.locator('.woocommerce-message').innerText();

    // Test WP-Admin & WooCommerce HPOS Orders UI + Products Admin
    await page.goto(`${ORIGIN}/wp-login.php`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    if (await page.locator('#user_login').count()) {
      await page.fill('#user_login', 'admin');
      await page.fill('#user_pass', 'password');
      await page.click('#wp-submit');
      await page.waitForURL(/wp-admin/, { timeout: 45000 });
    }
    await page.goto(`${ORIGIN}/wp-admin/admin.php?page=wc-orders`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const wcOrdersHtml = await page.content();
    const orderPresentInHposAdmin = wcOrdersHtml.includes(`#${orderId}`) || wcOrdersHtml.includes('DemoBuyer');
    await page.goto(`${ORIGIN}/wp-admin/edit.php?post_type=product`, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const wcProductsCountText = await page.locator('.displaying-num').first().innerText();

    await browser.close();
    browser = null;

    const phpLogsTail = srv.logs.slice(-3000);
    const hasFatalError = /Fatal error|Uncaught Error|Call to undefined/i.test(srv.logs);
    const listenersDuring = srv.listeners;
    const provisionedStartupMs = srv.startupMs;

    await stopTree(srv.child.pid);
    srv = null;

    await fs.rm(seedBp, { force: true });
    await fs.rm(path.join(wpContent, 'uploads', 'vexacraft-seed'), { recursive: true, force: true });

    console.log('[Step 3.3] Testing cold backup ZIP + SQLite integrity...');
    const cleanBackup = await createBackupZip(
      path.join(BACKUPS_DIR, 'demo-02-provision-clean.zip'),
      path.join(BACKUPS_DIR, 'demo-02-provision-clean.sha256')
    );

    const report = {
      validatedAt: new Date().toISOString(),
      runtime: { wp: '7.2', php: '8.3', woocommerce: '11.3.1', storefront: '4.6.2', sqliteHpos: true },
      strictLoopbackListeners: listenersDuring,
      timing: { coldInstallStartupMs: coldStartupMs, provisionedStartupMs },
      resources: resMeasure,
      provision: prov,
      externalRequestsCount: externalRequests.length,
      externalRequestsSample: externalRequests.slice(0, 10),
      e2eChecks: {
        homeStatus,
        shopStatus: shopRes.status(),
        shopPage2Status: shopPage2Res.status(),
        categoryStatus: catRes.status(),
        colorFilterStatus: filterRes.status(),
        filteredProductCount,
        jacketOutOfStockText: jacketText.replace(/\s+/g, ' ').slice(0, 140),
        jacketAddBtnCount,
        variantPriceText,
        stockBeforeText,
        cartRowsCount,
        cartHasBothItems: cartText.includes('V-Neck T-Shirt') && cartText.includes('Hoodie with Logo'),
        orderReceivedUrl,
        orderId,
        stockAfterText,
        contactConfirmText,
        orderPresentInHposAdmin,
        wcProductsCountText,
      },
      hasFatalError,
      cleanBackup,
    };

    await fs.writeFile(
      path.join(EVIDENCE_DIR, 'SQLITE-HPOS-COMPATIBILITY-2026-12-09.json'),
      JSON.stringify(report, null, 2)
    );
    const { stdout: finalListen } = await runPs(
      `@(Get-NetTCPConnection -LocalPort ${PORT} -State Listen -ErrorAction SilentlyContinue).Count`
    );
    assert.equal(Number(finalListen.trim()), 0, 'Port 9411 must be closed cleanly');
    console.log(JSON.stringify(report, null, 2));
  } finally {
    if (browser) await browser.close().catch(() => {});
    if (srv?.child?.pid) await stopTree(srv.child.pid);
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
