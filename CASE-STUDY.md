# Case Study: WooCommerce E-Commerce SEO, Schema, Faceted Hygiene & HPOS Checkout Optimization (`DEMO-02`)

> **Disclosure:** **VexaCraft Outfitters** (`DEMO-02`) is a fictional localhost demonstration evaluated inside an isolated WordPress Playground environment (`₹0` spend) and accepted under restricted laboratory boundaries ([`evidence/KNOWN-LIMITATIONS.md`](./evidence/KNOWN-LIMITATIONS.md)). Zero real Merchant Center approvals, payment processing, or organic traffic exist.

---

## 1. Executive Summary
- **Platform:** WordPress `7.2` · WooCommerce `11.3.1` (`HPOS`) · Storefront `4.6.2` · The SEO Framework `5.2.3`
- **Catalog Scope:** Consolidated `27` official WooCommerce sample parent products (`39` SKUs) into `25` canonical indexable storefront products + `9` product categories + `32`-SKU RSS 2.0 XML Merchant feed.
- **Key Achievement:** Diagnosed WooCommerce `11.3.1` `coming_soon` crawler lockout and SQLite `ReserveStock` transaction failure, eliminated `8` pre-consent cookies (`sbjs_*` + analytics), cut Desktop CLS `0.2232 -> 0` (Desktop Lighthouse **`98 / 100 / 100 / 100`**), passed **`8/8` RankX templates (`0` err/`0` warn)** & **`41/41` sitemap checks**, and documented all `8` remaining lab/platform constraints honestly.

---

## 2. Fictional Client / Project Background
WooCommerce stores frequently look healthy inside logged-in admin previews while leaking crawl budget on layered filter attributes (`?filter_*=`, `?orderby=`), triggering Google Merchant disapprovals from inaccurate placeholder JSON-LD pricing/ratings, dropping Sourcebuster `sbjs_*` cookies prior to consent, and shipping unoptimized PNGs. **VexaCraft Outfitters** establishes Quadvexa's technical remediation capability across complex product variants without modifying WordPress or WooCommerce core plugins.

---

## 3. Initial Technical, SEO, GEO, AEO, Performance & Accessibility Baseline
Under Baseline `v1` (`demo-02-baseline-v1`):
- **Silent Crawler Lockout & Broken Orders:** WooCommerce `11.3.1` defaulted `woocommerce_coming_soon = yes`, blocking anonymous crawlers across shop/product routes while logged-in browsers saw the catalog; meanwhile MySQL-specific `ReserveStock` queries failed on SQLite checkout.
- **Technical & Schema Defects:** `67` URLs lacked meta descriptions; `/feed/shopping-products.xml` returned `404`; `/cart/`, `/checkout/`, and `/author/admin/` polluted the XML sitemap (`3` errors, `41` warnings); JSON-LD emitted wrong `EUR 0.00` prices with fake `4.9/999` aggregate ratings; standalone color duplicates competed with main variable products.
- **Privacy, CWV & Accessibility Gaps:** Dropped `8` cookies before user consent, leaked `?demo_email=` in checkout receipt URLs, pulled `533.0 KB` un-sized PNG hero + CDN requests (`Desktop CLS 0.2232`, Mobile Perf `63`), and scored `93–96` A11y due to contrast failures.

---

## 4. Key Fixes & Engineering Changes Implemented
1. **Storefront Child Theme & Custom SEO Plugin (`storefront-vexacraft-child`, `qv-demo02-seo-core`):** Disabled `coming_soon` crawler block, consolidated color duplicates with clean `301`s (`25` canonical products), applied `noindex, follow` + stripped canonicals on `?filter_*=` / `?orderby=` / `/search`, and added RFC 9309 `/robots.txt` blocking `154` crawl-trap parameter patterns while welcoming AI search bots (`OAI-SearchBot`, `PerplexityBot`, `ChatGPT-User`, `Claude-SearchBot`).
2. **Accurate Merchant Schema, Feed & Variant Data:** Built factual `OnlineStore`, `Product`, and `ProductGroup` (`hasVariant` across SKU/size/color/price + `OutOfStock` alternative guides) alongside `/feed/shopping-products.xml` (`32` SKUs, `0` XML errors).
3. **Media, Caching, Privacy & HPOS Checkout:** Converted `533.0 KB` hero PNG -> `8.9 KB` WebP (`CLS 0`), eliminated third-party CDN calls (`0` external requests), enabled cookie-aware lock-free `advanced-cache.php`, suppressed all `8` pre-consent cookies, scrubbed PII query parameters, bridged `ReserveStock` for offline lab testing (`Order #109`, `12 -> 11`), and remediated `v-neck-t-shirt` aside most contrast issues cleanly.

---

## 5. Structured Data, Crawling & Indexing Architecture
- Valid `@graph` structured data verified (`0` schema errors) across Home, Shop, Category, Variable Product, Simple Product, Contact, and Size Guide templates.
- Clean `41`-URL XML sitemap passing `RankX check-sitemap` (`exitCode 0`, `0` errors) and valid `/llms.txt` markdown inventory.

---

## 6. Before-and-After Comparison Table

| Verification Metric | Baseline (`v1`) | Remediated (`v2`) |
|---|---|---|
| RankX Page Audits (`8` templates) | `1` error + warnings | **`8 / 8` (`0` err, `0` warn)** |
| RankX `/sitemap.xml` Check (`41` URLs) | `3` errors, `41` warnings | **`41 / 41` clean (`exitCode 0`)** |
| Pre-Consent Cookies (`_ga` + `sbjs_*`) | `8` cookies + `?demo_email=` URL leak | **`0` pre-consent cookies; `0` URL PII leaks** |
| Desktop Lighthouse (`Home` / `Product`) | `80 / 96 / 100 / 75` (`CLS 0.2232`) | **`98 / 100 / 100 / 100` (`CLS 0`, TTFB `~95–124 ms`)** |
| Mobile Lighthouse (`Home` / `Product`) | `63 / 93 / 100 / 75` | **`76 / 96 / 100 / 100`** / **`72 / 97 / 100 / 100`** (`CLS 0`) |
| Checkout & Inventory Drill | Blocked (`ReserveStock` SQL error) | **HPOS `Order #109` created (`12 -> 11`)** |

---

## 7. Visual Evidence & Screenshots

| Baseline Store (`v1`) | Remediated Store (`v2`) |
|---|---|
| ![Baseline Home](evidence/screenshots/baseline-home-desktop.png) | ![Final Home](evidence/screenshots/post-fix-home-desktop.png) |
| ![Baseline Variable Product](evidence/screenshots/baseline-product-variable-desktop.png) | ![Final Variable Product](evidence/screenshots/post-fix-product-variable-desktop.png) |

---

## 8. How to Reproduce / Inspect Locally
Run `python scripts/verify_clean_repo.py` and `php -l` on custom `.php` files; use `node scripts/pin-upstream-assets.mjs` with `vendor-pins/PIN-MANIFEST.json` + `blueprint-final-v2.json` to reprovision WooCommerce offline with pinned SHA-256 releases.

---

## 9. Known Limitations & Unproven External Outcomes
All **`8` accepted restricted-lab limitations** remain binding (specifically `/product/v-neck-t-shirt/` remaining contrast item, `2` orphan warnings, pagination sitemap notices, Mobile Perf `72–76` / LCP `4.39–5.13s`, lab SQLite `ReserveStock` filter, unverified multi-worker cache isolation, and zero live gateway/Merchant Center/traffic/rankings). See [`evidence/KNOWN-LIMITATIONS.md`](./evidence/KNOWN-LIMITATIONS.md).

---

## 10. Related Demonstrations & Contact
- Central Portfolio Overview (`DEMO-00`–`DEMO-06`): [`@quadvexa-technologies/seo-geo-aeo-portfolio`](https://github.com/quadvexa-technologies/seo-geo-aeo-portfolio)
- Managed Shopify Demo (`DEMO-03`): [`@quadvexa-technologies/seo-demo-shopify`](https://github.com/quadvexa-technologies/seo-demo-shopify)
- **Discuss a WooCommerce Technical SEO Audit:** [`https://quadvexa.com/contact`](https://quadvexa.com/contact)
