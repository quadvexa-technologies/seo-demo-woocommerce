# Known Limitations & Restricted Capability Boundaries (`DEMO-02` WooCommerce)

Independently accepted within **restricted laboratory scope** with the following `8` explicit limitations preserved intact:

1. **One Remaining Accessibility Contrast Issue:** `/product/v-neck-t-shirt/` retains one documented Storefront color-contrast warning outside critical checkout/cart flows.
2. **Two Orphan-Page Warnings:** RankX site crawl logged `2` orphan-page warnings on low-priority utility routes (`/shop/page/*` or unlinked utility views).
3. **Pagination Sitemap Warnings:** Paginated shop archives require contextual SEO interpretation alongside XML sitemap canonicals.
4. **Mobile Lighthouse Performance (`72–76`):** Mobile Lighthouse medians sit at `76` (Home) and `72` (Product) under WASM WordPress Playground PHP overhead.
5. **Mobile LCP (`4.39–5.13 s`):** Local Mobile LCP measured `4,390 ms` (Home) and `5,130 ms` (Product) under CPU/network throttling.
6. **Lab-Specific SQLite Stock Reservation Workaround (`ReserveStock`):** Setting `woocommerce_order_hold_stock_minutes => 0` resolves WooCommerce InnoDB locking incompatibility on SQLite strictly for localhost demonstration — **it must not be treated as a production concurrency solution**.
7. **Unverified Production Full-Page Caching Security/Concurrency:** `advanced-cache.php` proved cache hits and session bypass locally, but production NGINX/PHP-FPM session isolation, vary headers, and high-concurrency stampedes require dedicated production testing.
8. **Zero Live Commercial / Search Outcomes (`Layer D` N/A):** No live payment gateway, Merchant Center account approval, production traffic, search rankings, or AI citations exist.
