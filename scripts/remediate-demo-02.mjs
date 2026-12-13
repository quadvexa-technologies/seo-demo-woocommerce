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
  assert.equal(Number(l0.trim()), 0, 'Port 9411 must be closed before remediation');

  const wpContent = path.join(WP_SITE, 'wp-content');
  console.log('[Phase D.1] Deploying clean Remediated child theme, plugin, TSF 5.2.3, atomic cache & WebP product images...');
  execFileSync('python', ['-c', `import zipfile, shutil, os
from PIL import Image

wp_content = r'${wpContent}'
with zipfile.ZipFile(r'${path.join(SITE_ROOT, 'vendor-pins', 'autodescription.5.2.3.zip')}', 'r') as zf:
  zf.extractall(os.path.join(wp_content, 'plugins'))

shutil.copytree(r'${path.join(SITE_ROOT, 'custom-assets', 'remediated-src', 'theme')}', os.path.join(wp_content, 'themes', 'storefront-vexacraft-child'), dirs_exist_ok=True)
shutil.copytree(r'${path.join(SITE_ROOT, 'custom-assets', 'remediated-src', 'plugin', 'qv-demo02-seo-core')}', os.path.join(wp_content, 'plugins', 'qv-demo02-seo-core'), dirs_exist_ok=True)
shutil.copy2(r'${path.join(SITE_ROOT, 'custom-assets', 'remediated-src', 'advanced-cache.php')}', os.path.join(wp_content, 'advanced-cache.php'))

media_dir = os.path.join(wp_content, 'uploads', 'vexacraft-media')
os.makedirs(media_dir, exist_ok=True)
shutil.copy2(r'${path.join(SITE_ROOT, 'custom-assets', 'images', 'hero-vexacraft-optimized.webp')}', os.path.join(media_dir, 'hero-vexacraft-optimized.webp'))
old_png = os.path.join(media_dir, 'hero-vexacraft-baseline.png')
if os.path.exists(old_png):
  os.remove(old_png)

prod_img_dir = os.path.join(wp_content, 'uploads', 'vexacraft-products')
webp_made = 0
for root, dirs, files in os.walk(prod_img_dir):
  for fn in files:
    if fn.lower().endswith(('.jpg', '.jpeg', '.png')):
      fp = os.path.join(root, fn)
      wfp = os.path.splitext(fp)[0] + '.webp'
      if not os.path.exists(wfp):
        with Image.open(fp) as im:
          im.convert('RGB').save(wfp, format='WEBP', quality=82, method=6)
        webp_made += 1

cache_dir = os.path.join(wp_content, 'cache', 'qv-html')
if os.path.exists(cache_dir):
  shutil.rmtree(cache_dir)

rem_dir = os.path.join(wp_content, 'uploads', 'vexacraft-remediate')
os.makedirs(rem_dir, exist_ok=True)
shutil.copy2(r'${path.join(SITE_ROOT, 'scripts', 'wc-remediate.php')}', os.path.join(rem_dir, 'wc-remediate.php'))

cfg_path = os.path.join(r'${WP_SITE}', 'wp-config.php')
cfg_txt = open(cfg_path, 'r', encoding='utf-8').read()
for k, v in [('WP_CACHE', 'true'), ('WP_MEMORY_LIMIT', "'512M'")]:
  if f"'{k}'" not in cfg_txt and f'"{k}"' not in cfg_txt:
    cfg_txt = cfg_txt.replace("/* That's all, stop editing!", f"define('{k}', {v});\\n/* That's all, stop editing!")
open(cfg_path, 'w', encoding='utf-8').write(cfg_txt)
print('WebP thumbnails generated:', webp_made)
`], { timeout: 120000 });

  const bpPath = path.join(SITE_ROOT, 'scripts', 'tmp-remediate-bp.json');
  await fs.writeFile(bpPath, JSON.stringify({
    preferredVersions: { php: '8.3', wp: '7.2' },
    features: { networking: false },
    constants: { WP_MEMORY_LIMIT: '512M', WP_HTTP_BLOCK_EXTERNAL: true, WP_CACHE: true },
    steps: [{
      step: 'runPHP',
      code: "<?php require_once '/wordpress/wp-content/uploads/vexacraft-remediate/wc-remediate.php'; file_put_contents('/wordpress/wp-content/uploads/vexacraft-remediate/done.json', json_encode(['ok' => true]));"
    }]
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
    if (home.status >= 300 && home.status < 400) home = await directGet(`http://127.0.0.1:${PORT}/`);
    assert.equal(home.status, 200);
    assert.ok(home.body.includes('hero-vexacraft-optimized.webp'), 'Optimized WebP hero must render');
    assert.ok(!home.body.includes('_ga_demo_wc'), 'Pre-consent _ga_demo_wc cookie defect must be removed');
    const feed = await directGet(`http://127.0.0.1:${PORT}/feed/shopping-products.xml`);
    assert.equal(feed.status, 200, 'Shopping XML feed must serve 200');
  } finally {
    await stopTree(child.pid);
    await fs.rm(bpPath, { force: true });
    await fs.rm(path.join(wpContent, 'uploads', 'vexacraft-remediate'), { recursive: true, force: true });
    await fs.rm(path.join(wpContent, 'cache', 'qv-html'), { recursive: true, force: true });
  }

  console.log('[Phase D.2] Creating cold Final v2 backup ZIP...');
  const zipPath = path.join(BACKUPS_DIR, 'demo-02-final-v2.zip');
  const shaPath = path.join(BACKUPS_DIR, 'demo-02-final-v2.sha256');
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
      with open(fp, 'rb') as rf:
        data = rf.read()
      zf.writestr(arc, data)
      entries.append(f'{hashlib.sha256(data).hexdigest()}  {arc}')
  cfg = os.path.join(site, 'wp-config.php')
  if os.path.exists(cfg):
    with open(cfg, 'rb') as rf:
      cdata = rf.read()
    zf.writestr('wp-config.php', cdata)
    entries.append(f'{hashlib.sha256(cdata).hexdigest()}  wp-config.php')
with open(r'${shaPath}', 'w', encoding='utf-8') as mf:
  mf.write('\\n'.join(entries) + '\\n')
`], { timeout: 480000 });
  const buf = await fs.readFile(zipPath);
  const sha = createHash('sha256').update(buf).digest('hex');

  await fs.writeFile(path.join(SITE_ROOT, 'blueprint-final-v2.json'), JSON.stringify({
    '$schema': 'https://playground.wordpress.net/blueprint-schema.json',
    preferredVersions: { php: '8.3', wp: '7.2' },
    landingPage: '/',
    features: { networking: false },
    constants: { WP_MEMORY_LIMIT: '512M', WP_HTTP_BLOCK_EXTERNAL: true, WP_CACHE: true },
    steps: [
      { step: 'activatePlugin', pluginPath: 'woocommerce/woocommerce.php' },
      { step: 'activatePlugin', pluginPath: 'autodescription/autodescription.php' },
      { step: 'activatePlugin', pluginPath: 'qv-demo02-seo-core/qv-demo02-seo-core.php' },
      { step: 'activateTheme', themeFolderName: 'storefront-vexacraft-child' }
    ]
  }, null, 2));

  console.log(JSON.stringify({ ok: true, finalBackupZip: zipPath, bytes: buf.length, mb: Number((buf.length / 1048576).toFixed(2)), sha256: sha }, null, 2));
}

main().catch(err => { console.error(err); process.exit(1); });
