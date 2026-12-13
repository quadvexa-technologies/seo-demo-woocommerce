# VexaCraft Outfitters — WooCommerce Technical SEO, Schema & Checkout Demo (`DEMO-02`)

> **Portfolio Disclosure & Restricted Lab Scope:** **VexaCraft Outfitters** (`http://127.0.0.1:9411/`) is a fictional e-commerce demonstration built on `WooCommerce 11.3.1`, `Storefront 4.6.2`, `WordPress 7.2`, and `The SEO Framework 5.2.3`. Independently reviewed and accepted within **restricted localhost laboratory scope** (`8` explicit platform/lab boundaries preserved in [`evidence/KNOWN-LIMITATIONS.md`](./evidence/KNOWN-LIMITATIONS.md)).

- **Customer-Readable Walkthrough:** [`CASE-STUDY.md`](./CASE-STUDY.md)
- **Live Services Reference:** [`https://quadvexa.com/contact`](https://quadvexa.com/contact)
- **Attribution Rule:** Core WordPress/WooCommerce/Storefront files remain unmodified (`0` core edits); Quadvexa custom fixes reside cleanly under `custom-assets/remediated-src/`.

---

## 1. Key Capabilities & Findings (`Baseline -> Remediated`)

| Area (`127.0.0.1:9411`) | Baseline (`v1`) | Remediated (`v2`) | Evidence |
|---|---|---|---|
| WooCommerce `11.3.1` Lockout & SQLite Bridge | `coming_soon = yes` blocks crawlers; `ReserveStock` InnoDB lock breaks SQLite orders | Anonymous storefront fixed; documented `hold_stock_minutes => 0` lab bridge | [`evidence/SQLITE-HPOS-COMPATIBILITY-2026-12-09.json`](./evidence/SQLITE-HPOS-COMPATIBILITY-2026-12-09.json) |
| RankX Store Audits (`8` templates) & Sitemap | `1` error + warnings; `3` sitemap errors (`41` warn) | **`8/8` `0` err / `0` warn**; **`41/41` sitemap clean (`exitCode 0`)** | [`evidence/post-fix-summary.json`](./evidence/post-fix-summary.json) |
| Merchant Feed & E-Commerce JSON-LD | `/feed/shopping-products.xml` `404`; broken `EUR 0.00` + fake `4.9` rating | Valid **`32`-SKU RSS 2.0 XML (`200`)** + clean `OnlineStore`/`Product`/`ProductGroup` | [`evidence/post-fix-summary.json`](./evidence/post-fix-summary.json) |
| Pre-Consent Privacy & HPOS Checkout | **`8` pre-consent cookies** (`_ga` + `7 sbjs_*`) + `?demo_email=` leak | **`0` pre-consent cookies**; PII stripped; **HPOS Order `#109` (`12 -> 11`)** | [`evidence/post-fix-summary.json`](./evidence/post-fix-summary.json) |
| Lighthouse Desktop / Mobile Medians | Desktop `80/96/100/75` (`CLS 0.2232`); Mobile `63/93` | Desktop **`98 / 100 / 100 / 100`** (`CLS 0`); Mobile **`76 / 96 / 100 / 100`** (`CLS 0`) | [`evidence/post-fix-summary.json`](./evidence/post-fix-summary.json) |
| Explicit Retained Limitations | — | **8 documented lab/platform limits** (`1` contrast, `2` orphans, Mobile LCP `4.39–5.13s`, SQLite workaround, etc.) | [`evidence/KNOWN-LIMITATIONS.md`](./evidence/KNOWN-LIMITATIONS.md) |

---

## 2. Quick Verification & Upstream Asset Restoration

```bash
python scripts/verify_clean_repo.py
find custom-assets scripts -name '*.php' -print0 | xargs -0 -n1 php -l
```

Third-party WooCommerce product photos are intentionally excluded from Git (`THIRD-PARTY-NOTICES.md`) and can be fetched locally via `node scripts/pin-upstream-assets.mjs` using official SHA-256 pins in `vendor-pins/PIN-MANIFEST.json`. Licensed under **GPL-3.0-or-later** ([`LICENSE`](./LICENSE)).
