import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import https from 'node:https';
import crypto from 'node:crypto';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const PINS = path.join(ROOT, 'vendor-pins');
const DATA_DIR = path.join(PINS, 'sample-data');
const LIC_DIR = path.join(PINS, 'licenses');
const IMG_DIR = path.join(PINS, 'product-images');

for (const d of [
  ROOT,
  PINS,
  DATA_DIR,
  LIC_DIR,
  IMG_DIR,
  path.join(ROOT, 'custom-assets'),
  path.join(ROOT, 'scripts'),
  path.join(ROOT, 'wp-site'),
  path.join(ROOT, 'backups'), path.join(ROOT, 'evidence', 'baseline'), path.join(ROOT, 'evidence', 'post-fix'), path.join(ROOT, 'evidence', 'screenshots')
]) {
  fs.mkdirSync(d, { recursive: true });
}

function downloadFile(url, dest, redirects = 0) {
  return new Promise((resolve, reject) => {
    if (redirects > 8) return reject(new Error('Too many redirects: ' + url));
    https.get(url, { headers: { 'User-Agent': 'Quadvexa-Pin-Downloader/1.0' } }, (res) => {
      if (res.statusCode >= 300 && res.statusCode < 400 && res.headers.location) {
        const nextUrl = res.headers.location.startsWith('http')
          ? res.headers.location
          : new URL(res.headers.location, url).href;
        res.resume();
        return resolve(downloadFile(nextUrl, dest, redirects + 1));
      }
      if (res.statusCode !== 200) {
        res.resume();
        return reject(new Error(`HTTP ${res.statusCode} for ${url}`));
      }
      const out = fs.createWriteStream(dest);
      res.pipe(out);
      out.on('finish', () => out.close(() => resolve(dest)));
      out.on('error', reject);
    }).on('error', reject);
  });
}

function sha256(file) {
  const h = crypto.createHash('sha256');
  h.update(fs.readFileSync(file));
  return h.digest('hex');
}

function parseCsv(text) {
  const rows = []; let row = []; let val = ''; let inQ = false;
  for (let i = 0; i < text.length; i++) {
    const ch = text[i], nx = text[i + 1];
    if (inQ) {
      if (ch === '"' && nx === '"') { val += '"'; i++; }
      else if (ch === '"') inQ = false;
      else val += ch;
    } else {
      if (ch === '"') inQ = true;
      else if (ch === ',') { row.push(val); val = ''; }
      else if (ch === '\r' && nx === '\n') { row.push(val); rows.push(row); row = []; val = ''; i++; }
      else if (ch === '\n') { row.push(val); rows.push(row); row = []; val = ''; }
      else val += ch;
    }
  }
  if (val || row.length) { row.push(val); rows.push(row); }
  return rows;
}

const artifacts = [
  {
    name: 'woocommerce.11.3.1.zip',
    url: 'https://github.com/woocommerce/woocommerce/releases/download/11.3.1/woocommerce.zip',
    dest: path.join(PINS, 'woocommerce.11.3.1.zip')
  },
  {
    name: 'storefront.4.6.2.zip',
    url: 'https://github.com/woocommerce/storefront/releases/download/4.6.2/storefront.zip',
    dest: path.join(PINS, 'storefront.4.6.2.zip')
  },
  {
    name: 'sample_products.csv',
    url: 'https://raw.githubusercontent.com/woocommerce/woocommerce/11.3.1/plugins/woocommerce/sample-data/sample_products.csv',
    dest: path.join(DATA_DIR, 'sample_products.csv')
  },
  {
    name: 'sample_tax_rates.csv',
    url: 'https://raw.githubusercontent.com/woocommerce/woocommerce/11.3.1/plugins/woocommerce/sample-data/sample_tax_rates.csv',
    dest: path.join(DATA_DIR, 'sample_tax_rates.csv')
  },
  {
    name: 'experimental_fashion_sample_9_products.csv',
    url: 'https://raw.githubusercontent.com/woocommerce/woocommerce/11.3.1/plugins/woocommerce/sample-data/experimental_fashion_sample_9_products.csv',
    dest: path.join(DATA_DIR, 'experimental_fashion_sample_9_products.csv')
  },
  {
    name: 'woocommerce-readme.txt',
    url: 'https://raw.githubusercontent.com/woocommerce/woocommerce/11.3.1/plugins/woocommerce/readme.txt',
    dest: path.join(LIC_DIR, 'woocommerce-11.3.1-readme.txt')
  },
  {
    name: 'woocommerce-LICENSE.txt',
    url: 'https://raw.githubusercontent.com/woocommerce/woocommerce/11.3.1/license.txt',
    dest: path.join(LIC_DIR, 'woocommerce-11.3.1-license.txt')
  },
  {
    name: 'storefront-README.txt',
    url: 'https://raw.githubusercontent.com/woocommerce/storefront/4.6.2/README.txt',
    dest: path.join(LIC_DIR, 'storefront-4.6.2-README.txt')
  }
];

const results = [];
for (const a of artifacts) {
  if (!fs.existsSync(a.dest)) {
    console.log('Downloading', a.name, '...');
    await downloadFile(a.url, a.dest);
  }
  results.push({
    name: a.name,
    url: a.url,
    bytes: fs.statSync(a.dest).size,
    sha256: sha256(a.dest)
  });
}

// Reuse pinned autodescription.5.2.3.zip from demo-01-wordpress without altering demo-01
const srcTsf = process.env.TSF_ZIP_PIN || path.join(PINS, 'autodescription.5.2.3.zip');
const dstTsf = path.join(PINS, 'autodescription.5.2.3.zip');
if (!fs.existsSync(dstTsf)) fs.copyFileSync(srcTsf, dstTsf);
const tsfHash = sha256(dstTsf);
if (tsfHash !== 'c15c3896505d228d69f901753c280746764055d12c711118ed497fdf15ad06bf') {
  throw new Error('TSF SHA-256 mismatch: ' + tsfHash);
}
results.push({
  name: 'autodescription.5.2.3.zip',
  url: 'local copy from demo-01-wordpress/vendor-pins/autodescription.5.2.3.zip',
  bytes: fs.statSync(dstTsf).size,
  sha256: tsfHash
});

// Download all unique product images referenced in sample_products.csv and first 6 products of experimental_fashion_sample_9_products.csv
const sampleRows = parseCsv(fs.readFileSync(path.join(DATA_DIR, 'sample_products.csv'), 'utf8'));
const expRows = parseCsv(fs.readFileSync(path.join(DATA_DIR, 'experimental_fashion_sample_9_products.csv'), 'utf8'));

function extractImages(rows) {
  const h = rows[0] || []; const i = h.indexOf('Images');
  const set = new Set();
  for (const r of rows.slice(1)) {
    (r[i] || '').split(',').map(s => s.trim()).filter(Boolean).forEach(u => set.add(u));
  }
  return [...set];
}

const allImgUrls = [...new Set([...extractImages(sampleRows), ...extractImages(expRows.slice(0, 10))])];
const imgResults = [];
for (const u of allImgUrls) {
  const fname = path.basename(new URL(u).pathname);
  const dest = path.join(IMG_DIR, fname);
  if (!fs.existsSync(dest)) {
    try {
      await downloadFile(u, dest);
    } catch (err) {
      // Fallback mirror in WordPress/blueprints stylish-press for classic Woo sample images
      const ghMirror = `https://raw.githubusercontent.com/WordPress/blueprints/trunk/blueprints/stylish-press/woo-product-images/${fname}`;
      await downloadFile(ghMirror, dest);
    }
  }
  imgResults.push({
    file: fname,
    sourceUrl: u,
    bytes: fs.statSync(dest).size,
    sha256: sha256(dest)
  });
}

const manifest = { generatedAt: new Date().toISOString(), artifacts: results, productImages: imgResults };
fs.writeFileSync(path.join(PINS, 'PIN-MANIFEST.json'), JSON.stringify(manifest, null, 2));
console.log('Pinned artifacts:', results.length, 'Product images:', imgResults.length);
console.log(JSON.stringify(results, null, 2));
