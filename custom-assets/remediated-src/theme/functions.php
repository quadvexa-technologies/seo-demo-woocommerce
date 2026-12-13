<?php
/**
 * Storefront VexaCraft Child — Remediated v2.0.0.
 * Zero upstream Storefront edits. Enforces offline assets, high-contrast WCAG AA UX,
 * optimized LCP WebP hero with explicit dimensions, mobile responsive tables, product FAQs,
 * alternative in-stock suggestions on out-of-stock pages, and explicit opt-in consent UI.
 */
defined('ABSPATH') || exit;

// 1. Remove upstream Google Fonts + WP Core Emoji CDN + Gravatar CDN for 100% offline purity
add_filter('storefront_google_font_families', '__return_empty_array', 999);
add_filter('emoji_svg_url', '__return_false');
add_filter('option_show_avatars', '__return_zero');

add_action('init', function () {
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('admin_print_scripts', 'print_emoji_detection_script');
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('admin_print_styles', 'print_emoji_styles');
});

add_action('wp_enqueue_scripts', function () {
    wp_dequeue_style('storefront-fonts');
    wp_deregister_style('storefront-fonts');
    wp_dequeue_style('source-sans-pro');
    wp_deregister_style('source-sans-pro');
    wp_enqueue_style(
        'storefront-vexacraft-child',
        get_stylesheet_uri(),
        array('storefront-style', 'storefront-woocommerce-style'),
        '2.0.0'
    );
}, 999);

add_action('enqueue_embed_scripts', function () {
    wp_dequeue_style('source-sans-pro');
    wp_deregister_style('source-sans-pro');
}, 999);

// 2. High-contrast Store Notice Header
add_action('storefront_before_header', function () {
    echo '<div class="vexacraft-demo-banner" role="note">'
        . '<strong>SIMULATED DEMONSTRATION STORE:</strong> VexaCraft Outfitters is an offline Quadvexa WooCommerce demo. Zero real orders or payments are processed. '
        . '<a href="/shipping-and-returns/">Simulated Policies</a>'
        . '</div>';
}, 5);

// 3. Optimized WebP LCP Hero Banner on Homepage (explicit width/height, fetchpriority=high, zero lazy load)
add_action('storefront_before_content', function () {
    if (is_front_page()) {
        $upload = wp_upload_dir();
        $hero_webp = trailingslashit($upload['baseurl']) . 'vexacraft-media/hero-vexacraft-optimized.webp';
        echo '<section class="vexacraft-hero-card" aria-label="Featured Storefront Showcase">';
        echo '<div class="vexacraft-hero-media">';
        echo '<img src="' . esc_url($hero_webp) . '" alt="VexaCraft Outfitters simulated apparel and indie audio showcase banner" width="1200" height="540" fetchpriority="high" decoding="async">';
        echo '</div>';
        echo '<div class="vexacraft-hero-actions">';
        echo '<a class="vexacraft-cta-primary" href="/shop/">Shop All 25 Products</a>';
        echo '<a class="vexacraft-cta-secondary" href="/product-category/clothing/hoodies/">Browse Hoodies</a>';
        echo '<a class="vexacraft-cta-secondary" href="/size-guide-and-care/">Apparel Size Guide</a>';
        echo '</div>';
        echo '</section>';
    }
}, 5);

// 4. Add accessible rel="nofollow" on add-to-cart archive URLs to prevent crawl traps
add_filter('woocommerce_loop_add_to_cart_args', function ($args) {
    $rel = isset($args['attributes']['rel']) ? $args['attributes']['rel'] . ' ' : '';
    $args['attributes']['rel'] = trim($rel . 'nofollow');
    return $args;
}, 20);

// 4b. Optimize LCP & Next-Gen WebP delivery: eager/high-priority primary product hero + swap local .webp siblings preserving exact width/height
add_filter('wp_get_attachment_image_attributes', function ($attr, $attachment, $size) {
    static $seen_product_img = false;
    if (!$seen_product_img && (is_product() || is_front_page() || is_shop() || is_product_category())) {
        $seen_product_img = true;
        unset($attr['loading']);
        $attr['fetchpriority'] = 'high';
        $attr['decoding'] = 'async';
    }
    return $attr;
}, 99, 3);

add_filter('wp_get_attachment_image_src', function ($image, $attachment_id, $size, $icon) {
    if (!is_array($image) || empty($image[0])) {
        return $image;
    }
    $url = $image[0];
    $webp_url = preg_replace('/\.(jpe?g|png)$/i', '.webp', $url);
    if ($webp_url && $webp_url !== $url) {
        $upload = wp_upload_dir();
        if (strpos($webp_url, $upload['baseurl']) === 0) {
            $rel = substr($webp_url, strlen($upload['baseurl']));
            if (file_exists($upload['basedir'] . $rel)) {
                $image[0] = $webp_url;
            }
        }
    }
    return $image;
}, 99, 4);

// 5. Wrap tables inside keyboard-accessible responsive horizontal-scroll containers so mobile 390px has zero overflow
add_filter('the_content', function ($content) {
    if (stripos($content, '<table') !== false) {
        $content = str_replace('class="vexacraft-fixed-chart"', 'class="vexacraft-responsive-table"', $content);
        $content = preg_replace('/(<table\b[^>]*>[\s\S]*?<\/table>)/i', '<div class="vexacraft-table-scroll" tabindex="0" role="region" aria-label="Scrollable sizing specification table">$1</div>', $content);
    }
    return $content;
}, 20);

// 6. Add server-rendered Product Quick Facts, Sizing/Delivery FAQ, and Out-of-Stock Alternatives on single products
add_action('woocommerce_after_single_product_summary', function () {
    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }
    $sku   = $product->get_sku() ?: ('VC-' . $product->get_id());
    $stock = $product->get_stock_status();
    $avail_label = ($stock === 'outofstock')
        ? 'Currently Out of Stock (restock simulation inactive)'
        : (($stock === 'onbackorder') ? 'Available on Backorder (ships in 5-7 business days in simulation)' : 'In Stock (ready for immediate demo dispatch)');

    if ($stock === 'outofstock' || $stock === 'onbackorder') {
        $alts = wc_get_products([
            'status'       => 'publish',
            'stock_status' => 'instock',
            'limit'        => 3,
            'exclude'      => [$product->get_id()],
            'orderby'      => 'popularity',
        ]);
        if (!empty($alts)) {
            echo '<section class="vexacraft-stock-alternatives" aria-label="In-Stock Alternatives">';
            echo '<h2>' . ($stock === 'outofstock' ? 'Out of Stock — Recommended In-Stock Alternatives' : 'Need Faster Dispatch? In-Stock Options') . '</h2>';
            echo '<ul>';
            foreach ($alts as $alt) {
                echo '<li><a href="' . esc_url($alt->get_permalink()) . '">' . esc_html($alt->get_name()) . '</a> (' . wp_kses_post($alt->get_price_html()) . ')</li>';
            }
            echo '</ul>';
            echo '</section>';
        }
    }

    echo '<section class="vexacraft-product-facts" aria-label="Product Specifications and Buying FAQ">';
    echo '<h2>Specifications, Sizing &amp; Simulated Ordering FAQ</h2>';
    echo '<p><strong>SKU:</strong> ' . esc_html($sku) . ' &middot; <strong>Brand:</strong> VexaCraft Outfitters &middot; <strong>Condition:</strong> New &middot; <strong>Availability:</strong> ' . esc_html($avail_label) . '</p>';
    echo '<details open><summary>Sizing &amp; Fit Guidance</summary><p>Refer to the <a href="/size-guide-and-care/">Apparel Size Guide &amp; Fabric Care</a> chart for chest, waist, and care measurements across Small, Medium, and Large fits.</p></details>';
    echo '<details><summary>Shipping &amp; Simulated Returns Policy</summary><p>Simulated physical items ship via $5.00 Standard Demo Shipping inside the domestic US zone; digital audio items qualify as virtual downloads. See <a href="/shipping-and-returns/">Shipping &amp; Returns</a> for full terms.</p></details>';
    echo '<details><summary>Is Any Real Payment Processed at Checkout?</summary><p>No. This store operates strictly offline with Offline Demo Test Payment recorded locally in WooCommerce HPOS SQLite.</p></details>';
    echo '</section>';
}, 12);

// 7. Accessibility: Fix heading hierarchy or accessible labels on Storefront orderby & search widgets
add_action('wp_footer', function () {
    ?>
    <script>
    (function(){
      document.querySelectorAll('select.orderby').forEach(function(sel){
        if (!sel.getAttribute('aria-label')) sel.setAttribute('aria-label', 'Sort catalog products');
      });
      document.querySelectorAll('.woocommerce-product-search input[type="search"], .widget_search input[type="search"]').forEach(function(inp){
        if (!inp.getAttribute('aria-label')) inp.setAttribute('aria-label', 'Search store products');
      });
    })();
    </script>
    <?php
}, 20);
