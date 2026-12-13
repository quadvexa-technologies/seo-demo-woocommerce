<?php
/**
 * Storefront VexaCraft Child — Baseline v1 (Controlled Defects).
 * Keeps parent Storefront unmodified while introducing realistic store defects.
 */
defined('ABSPATH') || exit;

add_filter('storefront_google_font_families', '__return_empty_array', 999);

add_action('wp_enqueue_scripts', function () {
    wp_dequeue_style('storefront-fonts');
    wp_deregister_style('storefront-fonts');
    wp_dequeue_style('source-sans-pro');
    wp_deregister_style('source-sans-pro');
    wp_enqueue_style(
        'storefront-vexacraft-child',
        get_stylesheet_uri(),
        array('storefront-style', 'storefront-woocommerce-style'),
        '1.0.0-baseline'
    );
}, 999);

add_action('enqueue_embed_scripts', function () {
    wp_dequeue_style('source-sans-pro');
    wp_deregister_style('source-sans-pro');
}, 999);

// Defect WC-04: Suppress Storefront breadcrumbs on frontend
add_action('wp', function () {
    remove_action('storefront_before_content', 'woocommerce_breadcrumb', 10);
}, 20);

// Defect WC-09: Unoptimized large PNG hero without width/height and lazy-loaded (CLS + LCP issue)
add_action('storefront_before_content', function () {
    if (is_front_page()) {
        $upload = wp_upload_dir();
        $hero_src = trailingslashit($upload['baseurl']) . 'vexacraft-media/hero-vexacraft-baseline.png';
        echo '<div style="margin:12px auto;max-width:1200px;padding:0 16px;">';
        echo '<img src="' . esc_url($hero_src) . '" loading="lazy" style="width:100%;display:block;" alt="">';
        echo '<div class="vexacraft-low-contrast-badge">Simulated Warehouse Sale - Use filter &amp; cart links below</div>';
        echo ' <a href="/old-catalog/">Legacy Apparel Catalog</a>';
        echo '</div>';
    }
}, 5);

// Defect WC-10: Missing accessible label + low contrast banner
add_action('storefront_before_header', function () {
    echo '<div style="background:#f1f5f9;color:#94a3b8;text-align:center;padding:8px 14px;font-size:13px;">'
        . 'SIMULATED DEMONSTRATION STORE: VexaCraft Outfitters (Offline Demo Only). '
        . '<a href="/product/legacy-fleece-hoodie-2023/" style="color:#94a3b8;">Archived Fleece Promo</a>'
        . '</div>';
}, 5);
