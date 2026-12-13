<?php
/**
 * Plugin Name: Quadvexa DEMO-02 WooCommerce Helper (Baseline v1 Defective State)
 * Description: Baseline v1 controlled SEO/GEO/AEO/CRO/accessibility defect state for VexaCraft Outfitters audit.
 * Version: 1.0.0-baseline
 * Author: Quadvexa
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;

// Preserve verified SQLite checkout compatibility bridge (zero core edits)
add_filter('woocommerce_order_hold_stock_minutes', '__return_zero', 10);

// Defect WC-07 / WC-12: Serve robots.txt blocking AI search crawlers and exposing cart/add-to-cart crawl traps
add_filter('robots_txt', function ($output, $public) {
    return "User-agent: OAI-SearchBot\nDisallow: /\n\nUser-agent: PerplexityBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n";
}, 99, 2);

// Defect WC-01 / WC-02: Duplicate category titles + strip clean meta description
add_filter('pre_get_document_title', function ($title) {
    if (is_product_category()) {
        return 'VexaCraft Outfitters Store Category';
    }
    if (is_front_page()) {
        return 'Home';
    }
    return $title;
}, 99);

// Defect WC-05 / WC-06: Suppress WordPress default canonical and emit dirty query-polluting canonical on shop/faceted/sort URLs
add_action('wp', function () {
    remove_action('wp_head', 'rel_canonical');
}, 10);

add_action('wp_head', function () {
    if (is_shop() || is_product_category() || is_search()) {
        $req = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '/shop/'));
        // Intentionally preserve dirty faceted/sort query params in canonical during Baseline v1
        echo '<link rel="canonical" href="' . esc_url(home_url($req)) . '">' . "\n";
    }
    // Defect WC-03: Broken Product JSON-LD on products + broken JSON-LD syntax on Size Guide
    if (is_product()) {
        global $post;
        $broken_schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => get_the_title($post),
            'sku' => 'DEMO-WRONG-SKU',
            'brand' => ['@type' => 'Brand', 'name' => 'Generic Sample Brand'],
            'offers' => [
                '@type' => 'Offer',
                'price' => '0.00',
                'priceCurrency' => 'EUR',
                'availability' => 'https://schema.org/InStock',
                'url' => get_permalink($post),
            ],
            'aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => '4.9',
                'reviewCount' => '999',
            ],
        ];
        echo '<script type="application/ld+json">' . wp_json_encode($broken_schema) . '</script>' . "\n";
        echo '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","name":"VexaCraft Outfitters","telephone":"+1-000-000-0000","address":"Example Street, Unknown City"}</script>' . "\n";
    } elseif (is_page('size-guide-and-care')) {
        // Intentional unclosed JSON-LD syntax defect caught by RankX json-ld-parse
        echo '<script type="application/ld+json">{"@context":"https://schema.org","@type":"WebPage","name":"Size Guide",</script>' . "\n";
    }
}, 20);

// Defect WC-03: Suppress default WooCommerce structured data so baseline exhibits the broken schema above
add_filter('woocommerce_structured_data_product', '__return_empty_array', 99);
add_filter('woocommerce_structured_data_breadcrumblist', '__return_empty_array', 99);

// Defect WC-07: Add uniform static lastmod causing lastmod-restamp failure on sitemap
add_filter('wp_sitemaps_posts_entry', function ($entry) {
    $entry['lastmod'] = '2026-12-09T00:00:00+00:00';
    return $entry;
}, 99);

// Defect WC-08: Soft-404 (200 OK) on discontinued URL + 2-hop 302 chain + 404 Shopping XML feed
add_action('template_redirect', function () {
    $path = wp_parse_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '/')), PHP_URL_PATH);
    if ($path === '/old-catalog/' || $path === '/old-catalog') {
        wp_redirect(home_url('/legacy-storefront/'), 302);
        exit;
    }
    if ($path === '/legacy-storefront/' || $path === '/legacy-storefront') {
        wp_redirect(home_url('/shop/'), 302);
        exit;
    }
    if ($path === '/product/legacy-fleece-hoodie-2023/' || $path === '/product/legacy-fleece-hoodie-2023') {
        status_header(200);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html><head><title>Promo Page</title></head><body><h1>Archived Promotion</h1><p>This seasonal fleece item is no longer active, view our catalog.</p><a href="/shop/">Shop</a></body></html>';
        exit;
    }
    if ($path === '/feed/shopping-products.xml') {
        status_header(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo '404 Not Found: Shopping feed not configured.';
        exit;
    }
}, 1);

// Defect WC-13: Pre-consent tracking cookie + un-deduplicated telemetry + PII leak demo URL parameter
add_action('wp_footer', function () {
    $is_order = function_exists('is_order_received_page') && is_order_received_page();
    ?>
    <script>
    (function(){
      // Baseline Defect: Drops analytics cookie BEFORE user consent
      document.cookie = "_ga_demo_wc=GA1.1.999888777; path=/; SameSite=Lax";
      window.qvBaselineTelemetry = window.qvBaselineTelemetry || [];
      window.qvBaselineTelemetry.push({
        event: <?php echo $is_order ? "'purchase'" : "'page_view'"; ?>,
        consentGiven: false,
        url: location.href
      });
    })();
    </script>
    <?php
}, 99);

add_filter('woocommerce_get_checkout_order_received_url', function ($url, $order) {
    if ($order && method_exists($order, 'get_billing_email')) {
        $url = add_query_arg('demo_email', rawurlencode($order->get_billing_email()), $url);
    }
    return $url;
}, 10, 2);

// Baseline defective support form (missing accessible label + un-consented cookie leak)
add_shortcode('vexacraft_support_form', function () {
    $notice = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['qv_support_submit'])) {
        $nonce_ok = isset($_POST['qv_support_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['qv_support_nonce'])), 'qv_support_action');
        $name  = sanitize_text_field(wp_unslash($_POST['qv_name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['qv_email'] ?? ''));
        $msg   = sanitize_textarea_field(wp_unslash($_POST['qv_message'] ?? ''));
        if ($nonce_ok && $name !== '' && is_email($email) && $msg !== '') {
            $log = get_option('vexacraft_support_messages', []);
            if (!is_array($log)) $log = [];
            $log[] = ['time' => gmdate('c'), 'name' => $name, 'email' => $email, 'msg' => $msg];
            update_option('vexacraft_support_messages', array_slice($log, -50), false);
            $notice = '<div class="woocommerce-message">Inquiry saved locally (Reference #' . count($log) . ').</div>';
        }
    }
    ob_start();
    echo $notice;
    ?>
    <form class="vexacraft-support-form" method="post" action="">
        <?php wp_nonce_field('qv_support_action', 'qv_support_nonce'); ?>
        <!-- Defect WC-10: Missing <label> / aria-label for form fields + low-contrast button -->
        <p><input id="qv_name" name="qv_name" type="text" placeholder="Full Name *" required style="width:100%;"></p>
        <p><input id="qv_email" name="qv_email" type="email" placeholder="Demo Email *" required style="width:100%;"></p>
        <p><textarea id="qv_message" name="qv_message" rows="4" placeholder="Message *" required style="width:100%;"></textarea></p>
        <p><button type="submit" name="qv_support_submit" value="1" class="vexacraft-low-contrast-badge">Send</button></p>
    </form>
    <?php
    return ob_get_clean();
});
