import assert from 'node:assert/strict';
import { execFile, execFileSync, spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import fs from 'node:fs/promises';
import http from 'node:http';
import net from 'node:net';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);
const DEMO_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const SITE_ROOT = DEMO_ROOT;
const WP_SITE = path.join(SITE_ROOT, 'wp-site');
const BACKUPS_DIR = path.join(DEMO_ROOT, 'backups');
const WP_CLI = process.env.WP_PLAYGROUND_CLI || path.join(DEMO_ROOT, 'tools', 'wp-playground', 'wp-playground-localhost.mjs');
const WP_CACHE = process.env.WP_CACHE_DIR || path.join(DEMO_ROOT, 'tools', 'wp-cache');
const PORT = 9411;

function runPs(script) {
  const encoded = Buffer.from(script, 'utf16le').toString('base64');
  return execFileAsync('powershell.exe', ['-NoProfile', '-NonInteractive', '-EncodedCommand', encoded], { windowsHide: true });
}
function tcpOk(host, port) {
  return new Promise(r => {
    const s = net.createConnection({ host, port, timeout: 700 });
    s.on('connect', () => { s.destroy(); r(true); });
    s.on('error', () => { s.destroy(); r(false); });
    s.on('timeout', () => { s.destroy(); r(false); });
  });
}
function directGet(url) {
  return new Promise((resolve, reject) => {
    const u = new URL(url);
    const req = http.request({ hostname: u.hostname, port: Number(u.port || 80), path: `${u.pathname}${u.search}`, method: 'GET', timeout: 45000 }, res => {
      const c = []; res.on('data', d => c.push(d)); res.on('end', () => resolve({ status: res.statusCode, body: Buffer.concat(c).toString('utf8') }));
    });
    req.on('error', reject); req.end();
  });
}
async function stopTree(pid) {
  if (!pid) return;
  await execFileAsync('taskkill', ['/PID', String(pid), '/T', '/F'], { windowsHide: true }).catch(() => {});
  await new Promise(r => setTimeout(r, 1200));
}

async function main() {
  const { stdout: l0 } = await runPs(`@(Get-NetTCPConnection -LocalPort ${PORT} -State Listen -ErrorAction SilentlyContinue).Count`);
  assert.equal(Number(l0.trim()), 0, 'Port 9411 must be closed before Baseline v1 stage');

  const wpContent = path.join(WP_SITE, 'wp-content');
  execFileSync('python', ['-c', `import shutil, os
shutil.copytree(r'${path.join(SITE_ROOT, 'custom-assets', 'baseline-src', 'theme')}', r'${path.join(wpContent, 'themes', 'storefront-vexacraft-child')}', dirs_exist_ok=True)
shutil.copytree(r'${path.join(SITE_ROOT, 'custom-assets', 'baseline-src', 'plugin', 'qv-demo02-seo-core')}', r'${path.join(wpContent, 'plugins', 'qv-demo02-seo-core')}', dirs_exist_ok=True)
os.makedirs(r'${path.join(wpContent, 'uploads', 'vexacraft-media')}', exist_ok=True)
shutil.copy2(r'${path.join(SITE_ROOT, 'custom-assets', 'images', 'hero-vexacraft-baseline.png')}', r'${path.join(wpContent, 'uploads', 'vexacraft-media', 'hero-vexacraft-baseline.png')}')
`], { timeout: 60000 });

  const bpPath = path.join(SITE_ROOT, 'scripts', 'tmp-baseline-bp.json');
  const php = `<?php
require_once '/wordpress/wp-load.php';
update_option('woocommerce_coming_soon', 'no');
update_option('woocommerce_store_pages_only', 'no');
$hl_id = wc_get_product_id_by_sku('woo-hoodie-with-logo');
if ($hl_id) {
    $hl = wc_get_product($hl_id);
    if ($hl) {
        $hl->set_manage_stock(true);
        $hl->set_stock_quantity(12);
        $hl->set_stock_status('instock');
        $hl->save();
    }
}
$sg = get_page_by_path('size-guide-and-care');
if ($sg) {
    $c = str_replace('<table>', '<table class="vexacraft-fixed-chart">', $sg->post_content);
    wp_update_post(['ID' => $sg->ID, 'post_content' => $c]);
}
// Set Homepage SEO title blank override off cleanly + clear category descriptions for Baseline v1 audit
foreach (get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]) as $t) {
    wp_update_term($t->term_id, 'product_cat', ['description' => '']);
}
global $wp_rewrite;
$wp_rewrite->set_permalink_structure('/%postname%/');
$wp_rewrite->flush_rules(true);
file_put_contents('/wordpress/wp-content/uploads/baseline-stage-ok.json', json_encode(['ok' => true, 'at' => gmdate('c')]));
`;
  await fs.writeFile(bpPath, JSON.stringify({
    preferredVersions: { php: '8.3', wp: '7.2' },
    features: { networking: false },
    constants: { WP_MEMORY_LIMIT: '512M', WP_HTTP_BLOCK_EXTERNAL: true },
    steps: [{ step: 'runPHP', code: php }]
  }, null, 2));

  let logs = '';
  const child = spawn(process.execPath, [
    WP_CLI, 'server', `--port=${PORT}`, '--wp=7.2', '--php=8.3',
    '--mount-dir-before-install', WP_SITE, '/wordpress',
    '--wordpress-install-mode=install-from-existing-files-if-needed',
    `--blueprint=${bpPath}`
  ], { cwd: SITE_ROOT, env: { ...process.env, USERPROFILE: WP_CACHE }, stdio: ['ignore', 'pipe', 'pipe'] });
  child.stdout.on('data', d => logs += d.toString());
  child.stderr.on('data', d => logs += d.toString());

  try {
    const deadline = Date.now() + 240000;
    while (Date.now() < deadline) {
      if ((await tcpOk('127.0.0.1', PORT)) && /WordPress is running on/i.test(logs)) break;
      await new Promise(r => setTimeout(r, 800));
    }
    let home = await directGet(`http://127.0.0.1:${PORT}/`);
    if (home.status >= 300 && home.status < 400) {
      home = await directGet(`http://127.0.0.1:${PORT}/`);
    }
    assert.equal(home.status, 200);
    assert.ok(home.body.includes('hero-vexacraft-baseline.png'), 'Baseline hero PNG must be rendered');
    assert.ok(home.body.includes('_ga_demo_wc'), 'Baseline pre-consent cookie defect must be active');
    const vneck = await directGet(`http://127.0.0.1:${PORT}/product/v-neck-t-shirt/`);
    assert.equal(vneck.status, 200);
    assert.ok(vneck.body.includes('id="pa_color"'), 'Anonymous visitors must see variable product attributes cleanly (not Coming Soon blocker)');
  } finally {
    await stopTree(child.pid);
    await fs.rm(bpPath, { force: true });
    await fs.rm(path.join(wpContent, 'uploads', 'baseline-stage-ok.json'), { force: true });
  }

  const zipPath = path.join(BACKUPS_DIR, 'demo-02-baseline-v1.zip');
  const shaPath = path.join(BACKUPS_DIR, 'demo-02-baseline-v1.sha256');
  await fs.rm(zipPath, { force: true });
  execFileSync('python', ['-c', `import os, hashlib, zipfile
site = r'${WP_SITE}'
dst = r'${zipPath}'
entries = []
with zipfile.ZipFile(dst, 'w', zipfile.ZIP_DEFLATED, compresslevel=1) as zf:
  for root, dirs, files in os.walk(os.path.join(site, 'wp-content')):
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
with open(r'${shaPath}', 'w', encoding='utf-8') as mf:
  mf.write('\\n'.join(entries) + '\\n')
`], { timeout: 180000 });
  const buf = await fs.readFile(zipPath);
  const sha = createHash('sha256').update(buf).digest('hex');
  console.log(JSON.stringify({ ok: true, baselineBackupZip: zipPath, bytes: buf.length, mb: Number((buf.length / 1048576).toFixed(2)), sha256: sha }, null, 2));
}

main().catch(err => { console.error(err); process.exit(1); });
