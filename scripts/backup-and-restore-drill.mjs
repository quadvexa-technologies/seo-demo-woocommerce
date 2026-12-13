import assert from 'node:assert/strict';
import { execFile, execFileSync, spawn, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import fs from 'node:fs/promises';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);

const DEMO_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const SITE_ROOT = DEMO_ROOT;
const WP_SITE = path.join(SITE_ROOT, 'wp-site');
const BACKUPS_DIR = path.join(DEMO_ROOT, 'backups');
const EVIDENCE_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', 'evidence');
const RANKX_DIR = process.env.RANKX_DIR || '';
const WP_CLI = process.env.WP_PLAYGROUND_CLI || path.join(DEMO_ROOT, 'tools', 'wp-playground', 'wp-playground-localhost.mjs');
const WP_CACHE_DIR = process.env.WP_CACHE_DIR || path.join(DEMO_ROOT, 'tools', 'wp-cache');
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

async function sha256File(filePath) {
  const data = await fs.readFile(filePath);
  return { hex: createHash('sha256').update(data).digest('hex'), bytes: data.length };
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
        headers: { Connection: 'close', 'User-Agent': 'Quadvexa-Restore-Verifier/1.0' },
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
    req.on('timeout', () => req.destroy(new Error('HTTP timeout')));
    req.on('error', reject);
    req.end();
  });
}

async function assertCleanPort() {
  const { stdout } = await runPs(
    `@(Get-NetTCPConnection -LocalPort ${PORT} -State Listen -ErrorAction SilentlyContinue).Count`
  );
  if (Number(stdout.trim()) !== 0) {
    throw new Error(`Port ${PORT} not clean before step!`);
  }
}

async function stopTree(pid) {
  if (!pid) return;
  try {
    await execFileAsync('taskkill', ['/PID', String(pid), '/T', '/F'], { windowsHide: true });
  } catch {}
  await new Promise((r) => setTimeout(r, 1200));
}

async function startPlaygroundOnDir({ mountDir, installMode, blueprintPath }) {
  await assertCleanPort();
  const args = [
    WP_CLI,
    'server',
    `--port=${PORT}`,
    '--wp=7.2',
    '--php=8.3',
    '--mount-dir-before-install',
    mountDir,
    '/wordpress',
    `--wordpress-install-mode=${installMode}`,
  ];
  if (blueprintPath) args.push(`--blueprint=${blueprintPath}`);
  else args.push('--define-bool', 'WP_HTTP_BLOCK_EXTERNAL', 'true', '--define-bool', 'WP_CACHE', 'true');

  let logs = '';
  const state = { exited: false, code: null };
  const child = spawn(process.execPath, args, {
    cwd: SITE_ROOT,
    env: { ...process.env, USERPROFILE: WP_CACHE_DIR },
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  child.stdout.on('data', (d) => (logs += d.toString('utf8')));
  child.stderr.on('data', (d) => (logs += d.toString('utf8')));
  child.on('exit', (code) => {
    state.exited = true;
    state.code = code;
  });

  const deadline = Date.now() + 240000;
  while (Date.now() < deadline) {
    if (state.exited) throw new Error(`Playground exited early (${state.code}). Logs:\n${logs}`);
    if (/WordPress is running on/i.test(logs)) break;
    await new Promise((r) => setTimeout(r, 700));
  }

  const { stdout: listenRaw } = await runPs(
    `@(Get-NetTCPConnection -LocalPort ${PORT} -State Listen | Select-Object LocalAddress, LocalPort, OwningProcess) | ConvertTo-Json -Compress`
  );
  const parsed = JSON.parse(listenRaw.trim() || '[]');
  const listeners = Array.isArray(parsed) ? parsed : [parsed];
  assert.ok(listeners.length >= 1 && listeners.every((l) => l.LocalAddress === '127.0.0.1'), 'Expected 127.0.0.1 listener');

  let warm = await directHttpGet(`${ORIGIN}/`, 45000);
  if (warm.status >= 300 && warm.status < 400 && warm.headers.location) {
    warm = await directHttpGet(new URL(warm.headers.location, ORIGIN).href, 45000);
  }
  return { child, listeners, warmStatus: warm.status };
}

function runRankXAuditPage(url) {
  const res = spawnSync(process.execPath, [path.join(RANKX_DIR, 'audit-page.mjs'), url, '--json'], {
    cwd: SITE_ROOT,
    encoding: 'utf8',
    timeout: 60000,
  });
  const parsed = JSON.parse(res.stdout);
  return {
    exitCode: res.status,
    summary: parsed.summary,
    types: parsed.facts?.types ?? [],
    title: parsed.facts?.title ?? null,
  };
}

async function main() {
  await assertCleanPort();
  const postFixDir = path.join(EVIDENCE_DIR, 'post-fix');
  await fs.mkdir(postFixDir, { recursive: true });

  const finalZipPath = path.join(BACKUPS_DIR, 'demo-02-final-v2.zip');
  const finalShaPath = path.join(BACKUPS_DIR, 'demo-02-final-v2.sha256');
  const zipMeta = await sha256File(finalZipPath);
  const origDbSha = await sha256File(path.join(WP_SITE, 'wp-content', 'database', '.ht.sqlite'));

  // Extract expected .ht.sqlite sha256 recorded inside demo-02-final-v2.sha256 manifest
  const manifestRaw = await fs.readFile(finalShaPath, 'utf8');
  const sqliteManifestLine = manifestRaw.split(/\r?\n/).find((l) => l.endsWith('wp-content/database/.ht.sqlite'));
  const expectedBackupDbSha = sqliteManifestLine ? sqliteManifestLine.split(/\s+/)[0] : origDbSha.hex;

  const disposableRestoreDir = path.join(BACKUPS_DIR, 'disposable-restore-test');
  let srv = null;
  let restoreDrill = null;
  try {
    console.log('[Phase F.1] Creating disposable copy & simulating catastrophic corruption (.ht.sqlite wiped, plugins removed)...');
    await fs.rm(disposableRestoreDir, { recursive: true, force: true });
    execFileSync(
      'python',
      [
        '-c',
        `import shutil, os, zipfile
src = r'${WP_SITE}'
dst = r'${disposableRestoreDir}'
shutil.copytree(src, dst, ignore=shutil.ignore_patterns('qv-html'))
shutil.rmtree(os.path.join(dst, 'wp-content', 'themes', 'storefront-vexacraft-child'), ignore_errors=True)
shutil.rmtree(os.path.join(dst, 'wp-content', 'plugins', 'qv-demo02-seo-core'), ignore_errors=True)
with open(os.path.join(dst, 'wp-content', 'database', '.ht.sqlite'), 'wb') as f:
  f.write(b'CORRUPTED_SIMULATED_BREAK')
if os.path.exists(os.path.join(dst, 'wp-config.php')):
  os.remove(os.path.join(dst, 'wp-config.php'))
shutil.rmtree(os.path.join(dst, 'wp-content'), ignore_errors=True)
with zipfile.ZipFile(r'${finalZipPath}', 'r') as zf:
  zf.extractall(dst)
`,
      ],
      { timeout: 360000 }
    );

    const restoredDbSha = await sha256File(path.join(disposableRestoreDir, 'wp-content', 'database', '.ht.sqlite'));
    assert.equal(restoredDbSha.hex, expectedBackupDbSha, 'Restored .ht.sqlite SHA-256 mismatch against backup manifest!');

    console.log('[Phase F.2] Booting restored disposable WooCommerce instance strictly on 127.0.0.1:9411...');
    srv = await startPlaygroundOnDir({ mountDir: disposableRestoreDir, installMode: 'do-not-attempt-installing' });

    const routes = [
      '/',
      '/shop/',
      '/shop/page/2/',
      '/product-category/clothing/',
      '/product/hoodie-with-logo/',
      '/product/v-neck-t-shirt/',
      '/product/jacket/',
      '/size-guide-and-care/',
      '/shipping-and-returns/',
      '/contact/',
      '/cart/',
      '/my-account/',
    ];
    const verifiedRoutes = [];
    for (const rPath of routes) {
      const res = await directHttpGet(`${ORIGIN}${rPath}`);
      assert.equal(res.status, 200, `Restored route failed: ${rPath} -> ${res.status}`);
      verifiedRoutes.push({ path: rPath, status: res.status });
    }
    const rCheckoutEmpty = await directHttpGet(`${ORIGIN}/checkout/`);
    assert.ok(
      rCheckoutEmpty.status === 302 && /\/cart\//.test(rCheckoutEmpty.headers.location || ''),
      `Expected empty-cart /checkout/ to 302 to /cart/, got ${rCheckoutEmpty.status} -> ${rCheckoutEmpty.headers.location}`
    );
    const rRobots = await directHttpGet(`${ORIGIN}/robots.txt`);
    const rSitemap = await directHttpGet(`${ORIGIN}/wp-sitemap.xml`);
    const rFeed = await directHttpGet(`${ORIGIN}/feed/shopping-products.xml`);
    const rRedirect = await directHttpGet(`${ORIGIN}/old-catalog/`);
    const r410 = await directHttpGet(`${ORIGIN}/product/legacy-fleece-hoodie-2023/`);
    const r404 = await directHttpGet(`${ORIGIN}/nonexistent-sku-404/`);

    assert.equal(rRobots.status, 200);
    assert.equal(rSitemap.status, 200);
    assert.equal(rFeed.status, 200);
    assert.equal(rRedirect.status, 301);
    assert.equal(r410.status, 410);
    assert.equal(r404.status, 404);

    const rankxHome = runRankXAuditPage(`${ORIGIN}/`);
    const rankxProd = runRankXAuditPage(`${ORIGIN}/product/hoodie-with-logo/`);
    assert.equal(rankxHome.exitCode, 0);
    assert.equal(rankxProd.exitCode, 0);

    await stopTree(srv.child.pid);
    srv = null;
    await assertCleanPort();
    await fs.rm(disposableRestoreDir, { recursive: true, force: true });

    restoreDrill = {
      testedAt: new Date().toISOString(),
      passed: true,
      backupArchive: { zipPath: finalZipPath, bytes: zipMeta.bytes, sha256: zipMeta.hex },
      backupManifestDbSha256: expectedBackupDbSha,
      restoredSqliteSha256: restoredDbSha.hex,
      dbSha256Match: restoredDbSha.hex === expectedBackupDbSha,
      liveWpSitePostAuditDbSha256: origDbSha.hex,
      routesVerified200: verifiedRoutes.length,
      emptyCheckoutRedirectStatus: rCheckoutEmpty.status,
      emptyCheckoutRedirectLocation: rCheckoutEmpty.headers.location ?? null,
      robotsStatus: rRobots.status,
      wpSitemapStatus: rSitemap.status,
      shoppingFeedStatus: rFeed.status,
      redirectOldCatalogStatus: rRedirect.status,
      redirectOldCatalogLocation: rRedirect.headers.location ?? null,
      discontinued410Status: r410.status,
      unknown404Status: r404.status,
      rankxHome,
      rankxProd,
      disposableDirRemoved: true,
    };
    await fs.writeFile(path.join(postFixDir, 'backup-restore-drill.json'), JSON.stringify(restoreDrill, null, 2));
    console.log(JSON.stringify(restoreDrill, null, 2));
  } finally {
    if (srv?.child?.pid) await stopTree(srv.child.pid);
    await fs.rm(disposableRestoreDir, { recursive: true, force: true }).catch(() => {});
    await assertCleanPort();
  }
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
