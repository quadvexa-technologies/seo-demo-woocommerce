# DEMO-02 WooCommerce — Upstream Attribution, Pinning & License Notices

**Project:** Quadvexa `DEMO-02` Simulated WooCommerce Storefront (**VexaCraft Outfitters**)  
**Strategy Policy:** Open-Source-First / Reuse-First (upstream code preserved unmodified; Quadvexa SEO/GEO/AEO/CRO modifications cleanly separated into child theme + custom plugin + drop-in).

---

## 1. Upstream Software & Datasets Reused Unmodified

| Component | Upstream Repository / Release | Version / Tag | License | SHA-256 (`vendor-pins/`) | Local Notice Path |
|---|---|---|---|---|---|
| **WordPress Core** | `WordPress/wordpress-playground` cached WP core ZIP | `7.2` | `GPL-2.0-or-later` | `1c2cc8b25bf47aedc0bf5efcdd3188280cadab326ef40f2f90f84940517889a7` (`7.2.zip`) | `tools/wp-cache/` |
| **WooCommerce Plugin** | `https://github.com/woocommerce/woocommerce/releases/download/11.3.1/woocommerce.zip` | `11.3.1` (`2026-11-19`) | `GPL-2.0` / `GPLv3` (`license.txt`) | `8fe15ed36796eefd8aebc84363520ea10b95e034071353ba3e4773333f09f278` | `vendor-pins/licenses/woocommerce-11.3.1-license.txt` |
| **Storefront Parent Theme** | `https://github.com/woocommerce/storefront/releases/download/4.6.2/storefront.zip` | `4.6.2` (`2025-12-09`) | `GPLv3 or later` (`README.txt`) | `ec73b12166d89a135cef4dacc65cd70942d96974c1a05da196e056fc6a021170` | `vendor-pins/licenses/storefront-4.6.2-README.txt` |
| **The SEO Framework (`autodescription`)** | WordPress.org Plugin Directory (reused verified pin from `demo-01-wordpress`) | `5.2.3` | `GPL-3.0-or-later` | `c15c3896505d228d69f901753c280746764055d12c711118ed497fdf15ad06bf` | `vendor-pins/autodescription.5.2.3.zip` |
| **Official WooCommerce Sample Products** | `woocommerce/woocommerce@11.3.1` `sample-data/sample_products.csv`, `sample_tax_rates.csv`, `experimental_fashion_sample_9_products.csv` | `11.3.1` | `GPLv3` | `1d6f48b6f33f...`, `fa900ba4af51...`, `04a05756c94e...` | `vendor-pins/sample-data/` |
| **Sample Product Photos (`32` JPG/JPEGs)** | Official `woocommercecore.mystagingwebsite.com` & `WordPress/blueprints` `stylish-press/woo-product-images` + `@cottonbro` WooCommerce sample photos (mirrored locally offline) | `11.3.1` / `a7c8c3d` | Upstream WooCommerce / Blueprint sample media attribution | Recorded per-file in `vendor-pins/PIN-MANIFEST.json` | `vendor-pins/product-images/` |

---

## 2. Separation of Upstream vs Quadvexa Code

- **Zero Core Edits:** `wp-includes/`, `wp-admin/`, `wp-content/plugins/woocommerce/`, `wp-content/plugins/autodescription/`, and `wp-content/themes/storefront/` remain **100% unmodified** upstream code.
- **Quadvexa Remediations (`GPL-2.0+`/`GPL-3.0+` compatible):**
  1. `wp-content/themes/storefront-vexacraft-child/` (`style.css`, `functions.php`) — Child theme removing Google Fonts / Emoji / Gravatar outbound requests, adding LCP WebP hero, WCAG 2.1 AA high-contrast fixes, mobile responsive table wrappers, accessible `rel="nofollow"` add-to-cart links, visible Product Specs & Buying FAQs, and out-of-stock alternatives.
  2. `wp-content/plugins/qv-demo02-seo-core/` — Documented WooCommerce SQLite hold-stock compatibility bridge (`woocommerce_order_hold_stock_minutes => 0`), RFC 9309 `robots.txt`, `/llms.txt`, validated local Merchant RSS 2.0 XML product feed (`/feed/shopping-products.xml`), clean `Product` / `ProductGroup` / `OnlineStore` / `FAQPage` JSON-LD, faceted/sort `noindex, follow` + stripped canonicals, single-hop `301` redirects, genuine `410` discontinued handling, XML sitemap exclusions & staggered `<lastmod>`, accessible local support form, explicit opt-in consent UI, PII query scrubbing, and idempotent offline `purchase` telemetry.
  3. `wp-content/advanced-cache.php` — Lock-free atomic full-page HTML cache drop-in strictly bypassing query strings, cart, checkout, my-account, Woo session cookies, AJAX, REST, XML, and `.txt` routes.
  4. Generated WebP conversions (`hero-vexacraft-optimized.webp` + WebP thumbnails generated via local Python Pillow from the pinned sample product media) and fictional demonstration store copy replacing Lorem-Ipsum boilerplate.
