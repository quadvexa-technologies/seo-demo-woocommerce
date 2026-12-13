<?php
/**
 * Storefront VexaCraft Child (Clean Initial Provision).
 * Enforces strictly offline operation by removing parent Storefront Google Fonts CDN calls
 * without modifying upstream theme/storefront files.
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
        '1.0.0'
    );
}, 999);

add_action('enqueue_embed_scripts', function () {
    wp_dequeue_style('source-sans-pro');
    wp_deregister_style('source-sans-pro');
}, 999);

add_action('storefront_before_header', function () {
    echo '<div class="vexacraft-demo-banner" role="note" style="background:#102a43;color:#f8fafc;text-align:center;padding:8px 14px;font-size:13px;line-height:1.4;">'
        . '<strong>SIMULATED DEMONSTRATION STORE:</strong> VexaCraft Outfitters is a local Quadvexa WooCommerce demo. No real orders, payments, emails, or shipments occur.'
        . '</div>';
}, 5);
