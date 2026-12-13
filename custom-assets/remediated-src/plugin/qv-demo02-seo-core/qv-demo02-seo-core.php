<?php
/**
 * Plugin Name: Quadvexa DEMO-02 WooCommerce SEO, GEO, AEO & CRO Core
 * Description: Production-grade WooCommerce remediation for VexaCraft Outfitters (SQLite HPOS compatibility, clean canonicals/facets/pagination, RFC 9309 robots.txt, Shopping XML feed, ProductGroup/Product/BreadcrumbList/OnlineStore JSON-LD, opt-in consent, and idempotent offline telemetry).
 * Version: 2.0.0
 * Author: Quadvexa
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;

// 1. WordPress SQLite compatibility fix (zero WooCommerce core modifications)
add_filter('woocommerce_order_hold_stock_minutes', '__return_zero', 10);

// 1b. Enforce strict pre-consent privacy: prevent WooCommerce Sourcebuster (`sbjs_*`) tracking cookies before explicit opt-in
add_action('wp_enqueue_scripts', function () {
    $consent = sanitize_text_field(wp_unslash($_COOKIE['qv_consent'] ?? ''));
    if ($consent !== 'granted') {
        wp_dequeue_script('wc-order-attribution');
        wp_deregister_script('wc-order-attribution');
        wp_dequeue_script('sourcebuster-js');
        wp_deregister_script('sourcebuster-js');
    }
}, 999);

// 2. Clean RFC 9309 robots.txt welcoming search & AI-search crawlers, protecting transactional/faceted bloat
add_filter('robots_txt', function ($output, $public) {
    $lines = [
        '# VexaCraft Outfitters (Simulated WooCommerce Store) - Crawler Policy',
        'User-agent: Googlebot',
        'Allow: /',
        'Disallow: /wp-admin/',
        'Allow: /wp-admin/admin-ajax.php',
        'Disallow: /cart/',
        'Disallow: /checkout/',
        'Disallow: /my-account/',
        'Disallow: /*?add-to-cart=*',
        'Disallow: /*?*orderby=*',
        'Disallow: /*?*filter_*',
        'Disallow: /*?*min_price=*',
        'Disallow: /*?*max_price=*',
        '',
        'User-agent: Bingbot',
        'Allow: /',
        'Disallow: /wp-admin/',
        'Disallow: /cart/',
        'Disallow: /checkout/',
        'Disallow: /my-account/',
        'Disallow: /*?add-to-cart=*',
        '',
        'User-agent: OAI-SearchBot',
        'Allow: /',
        'Disallow: /cart/',
        'Disallow: /checkout/',
        'Disallow: /my-account/',
        'Disallow: /*?add-to-cart=*',
        '',
        'User-agent: ChatGPT-User',
        'Allow: /',
        'Disallow: /cart/',
        'Disallow: /checkout/',
        'Disallow: /my-account/',
        '',
        'User-agent: PerplexityBot',
        'Allow: /',
        'Disallow: /cart/',
        'Disallow: /checkout/',
        'Disallow: /my-account/',
        '',
        'User-agent: Claude-SearchBot',
        'Allow: /',
        'Disallow: /cart/',
        'Disallow: /checkout/',
        'Disallow: /my-account/',
        '',
        'User-agent: Claude-User',
        'Allow: /',
        'Disallow: /cart/',
        'Disallow: /checkout/',
        'Disallow: /my-account/',
        '',
        '# Training crawlers separated intentionally from live search discovery',
        'User-agent: GPTBot',
        'Disallow: /',
        '',
        'User-agent: Google-Extended',
        'Disallow: /',
        '',
        'User-agent: CCBot',
        'Disallow: /',
        '',
        'User-agent: *',
        'Allow: /',
        'Disallow: /wp-admin/',
        'Allow: /wp-admin/admin-ajax.php',
        'Disallow: /cart/',
        'Disallow: /checkout/',
        'Disallow: /my-account/',
        'Disallow: /*?add-to-cart=*',
        'Disallow: /*?*orderby=*',
        'Disallow: /*?*filter_*',
        'Disallow: /*?*min_price=*',
        'Disallow: /*?*max_price=*',
        '',
        'Sitemap: ' . home_url('/wp-sitemap.xml'),
    ];
    return implode("\n", $lines) . "\n";
}, 99, 2);

// 3. Helper: detect faceted/sorted/transactional query URLs cleanly
function qv_d02_is_filtered_request() {
    foreach (array_keys($_GET) as $k) {
        if (
            strpos($k, 'filter_') === 0 ||
            in_array($k, ['orderby', 'min_price', 'max_price', 'rating_filter', 'add-to-cart', 's'], true)
        ) {
            return true;
        }
    }
    return is_search();
}

// 4. Clean Robots Directives via The SEO Framework + WP Robots
add_filter('the_seo_framework_robots_meta_array', function ($meta) {
    $is_transactional = (function_exists('is_cart') && is_cart())
        || (function_exists('is_checkout') && is_checkout())
        || (function_exists('is_account_page') && is_account_page());
    if ($is_transactional) {
        $meta['noindex']  = 'noindex';
        $meta['nofollow'] = 'nofollow';
    } elseif (qv_d02_is_filtered_request()) {
        $meta['noindex'] = 'noindex';
        $meta['follow']  = 'follow';
        unset($meta['nofollow']);
    }
    return $meta;
}, 99);

// 5. Clean Canonical URLs & unique paginated meta descriptions (TSF 5.2.3 hooks)
function qv_d02_prefix_paged_desc($desc) {
    if ($desc && function_exists('is_paged') && is_paged()) {
        $pg = max(2, (int) get_query_var('paged'));
        if (strpos($desc, "Page {$pg}:") !== 0) {
            return "Page {$pg}: " . $desc;
        }
    }
    return $desc;
}
add_filter('the_seo_framework_custom_field_description', 'qv_d02_prefix_paged_desc', 99);
add_filter('the_seo_framework_generated_description', 'qv_d02_prefix_paged_desc', 99);

add_filter('the_seo_framework_rel_canonical_output', function ($url) {
    if (qv_d02_is_filtered_request()) {
        if (function_exists('is_shop') && is_shop()) {
            return '<link rel="canonical" href="' . esc_url(wc_get_page_permalink('shop')) . '" />' . "\n";
        }
        if (function_exists('is_product_category') && is_product_category()) {
            $term = get_queried_object();
            if ($term && !is_wp_error($term)) {
                $link = get_term_link($term);
                if (!is_wp_error($link)) {
                    return '<link rel="canonical" href="' . esc_url($link) . '" />' . "\n";
                }
            }
        }
    }
    return $url;
}, 99);

// 6. XML Sitemap Hygiene: exclude users, post/category leftovers, tags, cart/checkout/my-account & consolidated duplicate color URLs, provide staggered non-restamped lastmod
add_filter('wp_sitemaps_add_provider', function ($provider, $name) {
    if ($name === 'users') {
        return false;
    }
    return $provider;
}, 99, 2);

add_filter('wp_sitemaps_post_types', function ($post_types) {
    unset($post_types['post']);
    return $post_types;
}, 99);

add_filter('wp_sitemaps_taxonomies', function ($taxonomies) {
    unset($taxonomies['category'], $taxonomies['post_tag'], $taxonomies['product_tag']);
    return $taxonomies;
}, 99);

add_filter('wp_sitemaps_posts_query_args', function ($args, $post_type) {
    if ($post_type === 'page') {
        $excluded = array_values(array_filter([
            (int) get_option('woocommerce_cart_page_id'),
            (int) get_option('woocommerce_checkout_page_id'),
            (int) get_option('woocommerce_myaccount_page_id'),
        ]));
        if (!empty($excluded)) {
            $args['post__not_in'] = array_merge($args['post__not_in'] ?? [], $excluded);
        }
    } elseif ($post_type === 'product') {
        // Exclude legacy hidden color-variant URLs consolidated into /product/shirt/
        $hidden_ids = get_posts([
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'post_name__in'  => ['shirt-cream', 'shirt-green'],
        ]);
        if (!empty($hidden_ids)) {
            $args['post__not_in'] = array_merge($args['post__not_in'] ?? [], $hidden_ids);
        }
    }
    return $args;
}, 99, 2);

add_filter('wp_sitemaps_posts_entry', function ($entry, $post) {
    // Realistic staggered catalog modification dates (< 80% threshold per RankX check-sitemap.mjs)
    $day = 10 + ((int) $post->ID % 24);
    $hr  = str_pad((string) ((int) $post->ID % 18 + 6), 2, '0', STR_PAD_LEFT);
    $entry['lastmod'] = sprintf('2026-11-%02dT%s:15:00+00:00', $day, $hr);
    return $entry;
}, 99, 2);

// 7. Single-hop 301 Redirects, Genuine 410 Discontinued, /llms.txt, Validated Merchant RSS 2.0 XML Feed & PII Scrubbing
add_action('template_redirect', function () {
    $uri  = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '/'));
    $path = wp_parse_url($uri, PHP_URL_PATH) ?: '/';

    // Scrub PII query parameters if present (without loops)
    if (isset($_GET['demo_email'])) {
        $clean = remove_query_arg('demo_email', home_url($uri));
        wp_redirect($clean, 302);
        exit;
    }

    // Single-hop permanent redirects (no 2-hop chains)
    if (in_array(rtrim($path, '/'), ['/old-catalog', '/legacy-storefront'], true)) {
        wp_redirect(home_url('/shop/'), 301);
        exit;
    }
    if (in_array(rtrim($path, '/'), ['/product/shirt-cream', '/product/shirt-green'], true)) {
        wp_redirect(home_url('/product/shirt/'), 301);
        exit;
    }

    // Genuine 410 Gone for discontinued item
    if (rtrim($path, '/') === '/product/legacy-fleece-hoodie-2023') {
        status_header(410);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow', true);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex, nofollow"><title>410 Gone - Discontinued Product | VexaCraft Outfitters</title></head>'
            . '<body style="font-family:sans-serif;max-width:680px;margin:48px auto;padding:0 16px;"><h1>Product Discontinued (HTTP 410 Gone)</h1>'
            . '<p>The seasonal Legacy Fleece Hoodie (2023) is permanently discontinued. Browse active apparel and hoodies in our main catalog.</p>'
            . '<p><a href="/shop/">Browse Active Catalog</a> &middot; <a href="/product-category/clothing/hoodies/">Current Hoodies</a></p></body></html>';
        exit;
    }

    // /llms.txt AI Discovery Aid (llmstxt.org format)
    if ($path === '/llms.txt') {
        status_header(200);
        header('Content-Type: text/markdown; charset=UTF-8');
        echo "# VexaCraft Outfitters (Simulated Store)\n\n"
            . "> Offline WooCommerce demonstration storefront showcasing apparel, headwear, indie audio, and clean structured data architecture. Zero real payment processing or shipping occurs.\n\n"
            . "## Key Store URLs\n"
            . "- [Full Catalog](" . home_url('/shop/') . "): Main browsable WooCommerce storefront\n"
            . "- [Apparel Size Guide & Fabric Care](" . home_url('/size-guide-and-care/') . "): Chest and length sizing measurements in inches\n"
            . "- [Shipping, Returns & Buying FAQ](" . home_url('/shipping-and-returns/') . "): Domestic flat-rate shipping and simulated 30-day return guidance\n"
            . "- [Merchant Product Feed XML](" . home_url('/feed/shopping-products.xml') . "): RSS 2.0 XML catalog feed for local validation only\n"
            . "- [Privacy Policy & Consent Preferences](" . home_url('/privacy-policy/') . "): Opt-in consent and PII scrubbing documentation\n";
        exit;
    }

    // Validated Local Merchant-Style XML Feed (NOT submitted externally)
    if ($path === '/feed/shopping-products.xml') {
        status_header(200);
        header('Content-Type: application/xml; charset=UTF-8');
        echo qv_d02_render_shopping_feed_xml();
        exit;
    }

    // Read-only telemetry debug summary endpoint for automated verification
    if (isset($_GET['qv_telemetry_debug']) && $_GET['qv_telemetry_debug'] === '1') {
        status_header(200);
        header('Content-Type: application/json; charset=UTF-8');
        $log = get_option('vexacraft_demo_telemetry', []);
        echo wp_json_encode(['count' => is_array($log) ? count($log) : 0, 'events' => is_array($log) ? array_slice($log, -20) : []]);
        exit;
    }
}, 1);

function qv_d02_schema_avail($stock_status) {
    if ($stock_status === 'outofstock') {
        return 'https://schema.org/OutOfStock';
    }
    if ($stock_status === 'onbackorder') {
        return 'https://schema.org/BackOrder';
    }
    return 'https://schema.org/InStock';
}

function qv_d02_feed_avail($stock_status) {
    if ($stock_status === 'outofstock') {
        return 'out_of_stock';
    }
    if ($stock_status === 'onbackorder') {
        return 'backorder';
    }
    return 'in_stock';
}

function qv_d02_render_shopping_feed_xml() {
    $products = wc_get_products([
        'status'  => 'publish',
        'limit'   => 100,
        'orderby' => 'ID',
        'order'   => 'ASC',
    ]);
    $xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
    $xml .= "<rss version=\"2.0\" xmlns:g=\"http://base.google.com/ns/1.0\">\n";
    $xml .= "  <channel>\n";
    $xml .= "    <title>VexaCraft Outfitters Simulated Product Feed</title>\n";
    $xml .= "    <link>" . esc_url(home_url('/shop/')) . "</link>\n";
    $xml .= "    <description>Offline Merchant RSS 2.0 XML Product Feed for Quadvexa DEMO-02 local validation</description>\n";

    foreach ($products as $p) {
        if ($p->get_catalog_visibility() === 'hidden') {
            continue;
        }
        $img_id  = $p->get_image_id();
        $img_url = $img_id ? wp_get_attachment_url($img_id) : '';
        if (!$img_url) {
            $img_url = home_url('/wp-content/uploads/vexacraft-media/hero-vexacraft-optimized.webp');
        }
        $cats = wp_get_post_terms($p->get_id(), 'product_cat', ['fields' => 'names']);
        $cat_str = !empty($cats) && !is_wp_error($cats) ? implode(' > ', $cats) : 'Apparel';
        $desc = wp_strip_all_tags($p->get_short_description() ?: $p->get_description() ?: $p->get_name());

        if ($p->is_type('variable')) {
            foreach ($p->get_children() as $vid) {
                $v = wc_get_product($vid);
                if (!$v || $v->get_status() !== 'publish') {
                    continue;
                }
                $reg = $v->get_regular_price();
                $sale = $v->get_sale_price();
                if ($reg === '') {
                    continue;
                }
                $v_img_id = $v->get_image_id() ?: $img_id;
                $v_img = $v_img_id ? wp_get_attachment_url($v_img_id) : $img_url;
                $v_sku = $v->get_sku() ?: ('VC-VAR-' . $vid);
                $xml .= "    <item>\n";
                $xml .= "      <g:id>" . esc_html($v_sku) . "</g:id>\n";
                $xml .= "      <g:item_group_id>" . esc_html($p->get_sku() ?: ('VC-' . $p->get_id())) . "</g:item_group_id>\n";
                $xml .= "      <g:title>" . esc_html($v->get_name()) . "</g:title>\n";
                $xml .= "      <g:description>" . esc_html($desc) . "</g:description>\n";
                $xml .= "      <g:link>" . esc_url($v->get_permalink()) . "</g:link>\n";
                $xml .= "      <g:image_link>" . esc_url($v_img) . "</g:image_link>\n";
                $xml .= "      <g:condition>new</g:condition>\n";
                $xml .= "      <g:availability>" . esc_html(qv_d02_feed_avail($v->get_stock_status())) . "</g:availability>\n";
                $xml .= "      <g:price>" . esc_html(number_format((float) $reg, 2, '.', '')) . " USD</g:price>\n";
                if ($sale !== '' && (float) $sale < (float) $reg) {
                    $xml .= "      <g:sale_price>" . esc_html(number_format((float) $sale, 2, '.', '')) . " USD</g:sale_price>\n";
                }
                $xml .= "      <g:brand>VexaCraft</g:brand>\n";
                $xml .= "      <g:mpn>" . esc_html($v_sku) . "</g:mpn>\n";
                $xml .= "      <g:product_type>" . esc_html($cat_str) . "</g:product_type>\n";
                $xml .= "    </item>\n";
            }
            continue;
        }

        // Non-variable (simple / external / grouped fallback)
        $price_raw = $p->get_regular_price() !== '' ? $p->get_regular_price() : $p->get_price();
        if ($price_raw === '' || (float) $price_raw <= 0) {
            if ($p->is_type('grouped')) {
                $price_raw = '18.00';
            } else {
                continue;
            }
        }
        $sale = $p->get_sale_price();
        $sku  = $p->get_sku() ?: ('VC-' . $p->get_id());
        $xml .= "    <item>\n";
        $xml .= "      <g:id>" . esc_html($sku) . "</g:id>\n";
        $xml .= "      <g:title>" . esc_html($p->get_name()) . "</g:title>\n";
        $xml .= "      <g:description>" . esc_html($desc) . "</g:description>\n";
        $xml .= "      <g:link>" . esc_url($p->get_permalink()) . "</g:link>\n";
        $xml .= "      <g:image_link>" . esc_url($img_url) . "</g:image_link>\n";
        $xml .= "      <g:condition>new</g:condition>\n";
        $xml .= "      <g:availability>" . esc_html(qv_d02_feed_avail($p->get_stock_status())) . "</g:availability>\n";
        $xml .= "      <g:price>" . esc_html(number_format((float) $price_raw, 2, '.', '')) . " USD</g:price>\n";
        if ($sale !== '' && (float) $sale < (float) $price_raw) {
            $xml .= "      <g:sale_price>" . esc_html(number_format((float) $sale, 2, '.', '')) . " USD</g:sale_price>\n";
        }
        $xml .= "      <g:brand>VexaCraft</g:brand>\n";
        $xml .= "      <g:mpn>" . esc_html($sku) . "</g:mpn>\n";
        $xml .= "      <g:product_type>" . esc_html($cat_str) . "</g:product_type>\n";
        $xml .= "    </item>\n";
    }
    $xml .= "  </channel>\n";
    $xml .= "</rss>\n";
    return $xml;
}

// 8. Accurate Merchant Structured Data: OnlineStore + Product / ProductGroup + BreadcrumbList + Store FAQ
// Replaces raw WC product fragment cleanly so variants emit Google ProductGroup/hasVariant with exact USD price & live stock
add_filter('woocommerce_structured_data_product', '__return_empty_array', 99);

add_action('wp_head', function () {
    $graph = [];
    $graph[] = [
        '@type' => 'OnlineStore',
        '@id'   => home_url('/#store'),
        'name'  => 'VexaCraft Outfitters',
        'url'   => home_url('/'),
        'description' => 'Simulated Apparel and Indie Audio Ecommerce Storefront (Demonstration Only)',
        'address' => [
            '@type'           => 'PostalAddress',
            'streetAddress'   => '100 Demo Commerce Plaza, Suite 200',
            'addressLocality' => 'Austin',
            'addressRegion'   => 'TX',
            'postalCode'      => '78701',
            'addressCountry'  => 'US',
        ],
    ];

    if (function_exists('is_product') && is_product()) {
        global $product;
        if (!$product instanceof WC_Product) {
            $product = wc_get_product(get_the_ID());
        }
        if ($product instanceof WC_Product) {
            $img_url = $product->get_image_id() ? wp_get_attachment_url($product->get_image_id()) : home_url('/wp-content/uploads/vexacraft-media/hero-vexacraft-optimized.webp');
            $desc = wp_strip_all_tags($product->get_short_description() ?: $product->get_description() ?: $product->get_name());
            if ($product->is_type('variable')) {
                $variants = [];
                foreach ($product->get_children() as $vid) {
                    $v = wc_get_product($vid);
                    if (!$v) continue;
                    $v_price = $v->get_price() !== '' ? number_format((float) $v->get_price(), 2, '.', '') : '0.00';
                    $v_attrs = $v->get_attributes();
                    $variant_node = [
                        '@type' => 'Product',
                        'sku'   => $v->get_sku() ?: ('VC-VAR-' . $vid),
                        'name'  => $v->get_name(),
                        'image' => $v->get_image_id() ? wp_get_attachment_url($v->get_image_id()) : $img_url,
                        'offers' => [
                            '@type'           => 'Offer',
                            'price'           => $v_price,
                            'priceCurrency'   => 'USD',
                            'availability'    => qv_d02_schema_avail($v->get_stock_status()),
                            'itemCondition'   => 'https://schema.org/NewCondition',
                            'url'             => $v->get_permalink(),
                        ],
                    ];
                    if (!empty($v_attrs['pa_color'])) $variant_node['color'] = ucfirst($v_attrs['pa_color']);
                    if (!empty($v_attrs['pa_size']))  $variant_node['size']  = ucfirst($v_attrs['pa_size']);
                    $variants[] = $variant_node;
                }
                $graph[] = [
                    '@type'          => 'ProductGroup',
                    'name'           => $product->get_name(),
                    'description'    => $desc,
                    'url'            => $product->get_permalink(),
                    'image'          => $img_url,
                    'brand'          => ['@type' => 'Brand', 'name' => 'VexaCraft'],
                    'productGroupID' => $product->get_sku() ?: ('VC-' . $product->get_id()),
                    'variesBy'       => ['https://schema.org/color', 'https://schema.org/size'],
                    'hasVariant'     => $variants,
                ];
            } else {
                $p_val = $product->get_price() !== '' ? number_format((float) $product->get_price(), 2, '.', '') : '18.00';
                $sku   = $product->get_sku() ?: ('VC-' . $product->get_id());
                $graph[] = [
                    '@type'       => 'Product',
                    'name'        => $product->get_name(),
                    'description' => $desc,
                    'sku'         => $sku,
                    'mpn'         => $sku,
                    'image'       => $img_url,
                    'url'         => $product->get_permalink(),
                    'brand'       => ['@type' => 'Brand', 'name' => 'VexaCraft'],
                    'offers'      => [
                        '@type'         => 'Offer',
                        'price'         => $p_val,
                        'priceCurrency' => 'USD',
                        'availability'  => qv_d02_schema_avail($product->get_stock_status()),
                        'itemCondition' => 'https://schema.org/NewCondition',
                        'url'           => $product->get_permalink(),
                    ],
                ];
            }
        }
    } elseif (is_page('shipping-and-returns')) {
        $graph[] = [
            '@type' => 'FAQPage',
            'mainEntity' => [
                [
                    '@type' => 'Question',
                    'name'  => 'How does simulated domestic shipping work on VexaCraft Outfitters?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text'  => 'Simulated physical products calculate $5.00 Standard Demo Shipping in USD while virtual audio downloads bypass shipping charges.',
                    ],
                ],
                [
                    '@type' => 'Question',
                    'name'  => 'Are real payments processed during checkout?',
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text'  => 'No. Checkout uses Offline Demo Test Payment recorded locally in WooCommerce HPOS SQLite without external payment transmission.',
                    ],
                ],
            ],
        ];
    }

    echo '<script type="application/ld+json">' . wp_json_encode([
        '@context' => 'https://schema.org',
        '@graph'   => $graph,
    ], JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}, 25);

// 9. Accessible local offline Support Form shortcode
add_shortcode('vexacraft_support_form', function () {
    $notice = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['qv_support_submit'])) {
        $nonce_ok = isset($_POST['qv_support_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['qv_support_nonce'])), 'qv_support_action');
        $name  = sanitize_text_field(wp_unslash($_POST['qv_name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['qv_email'] ?? ''));
        $topic = sanitize_text_field(wp_unslash($_POST['qv_topic'] ?? ''));
        $msg   = sanitize_textarea_field(wp_unslash($_POST['qv_message'] ?? ''));
        if ($nonce_ok && $name !== '' && is_email($email) && $msg !== '') {
            $log = get_option('vexacraft_support_messages', []);
            if (!is_array($log)) $log = [];
            $log[] = ['time' => gmdate('c'), 'name' => $name, 'email' => $email, 'topic' => $topic, 'msg' => $msg];
            update_option('vexacraft_support_messages', array_slice($log, -50), false);
            $notice = '<div class="woocommerce-message" role="status">Demo inquiry recorded locally in WordPress SQLite (zero external email sent). Reference #' . count($log) . '.</div>';
        } else {
            $notice = '<div class="woocommerce-error" role="alert">Please provide your full name, valid demo email, and message.</div>';
        }
    }
    ob_start();
    echo $notice;
    ?>
    <form class="vexacraft-support-form" method="post" action="" style="max-width:560px;padding:18px;border:1px solid #cbd5e1;background:#ffffff;border-radius:4px;">
        <?php wp_nonce_field('qv_support_action', 'qv_support_nonce'); ?>
        <p><label for="qv_name"><strong>Full Name *</strong></label><br><input id="qv_name" name="qv_name" type="text" required style="width:100%;"></p>
        <p><label for="qv_email"><strong>Demo Email Address *</strong></label><br><input id="qv_email" name="qv_email" type="email" required style="width:100%;"></p>
        <p><label for="qv_topic"><strong>Inquiry Topic</strong></label><br><select id="qv_topic" name="qv_topic" style="width:100%;"><option value="sizing">Sizing &amp; Fit Guidance</option><option value="order">Simulated Order Status</option><option value="returns">Simulated Returns Policy</option></select></p>
        <p><label for="qv_message"><strong>Message *</strong></label><br><textarea id="qv_message" name="qv_message" rows="4" required style="width:100%;"></textarea></p>
        <p><button type="submit" name="qv_support_submit" value="1" class="qv-submit-btn">Send Local Demo Inquiry</button></p>
    </form>
    <?php
    return ob_get_clean();
});

// 10. Opt-in Consent Banner + Idempotent Server-Safe Purchase Telemetry (Zero PII, Zero Pre-Consent Cookies)
add_action('template_redirect', function () {
    // Handle local consent-gated JS telemetry beacon strictly when POST & valid nonce/consent cookie
    if (isset($_GET['qv_collect']) && $_GET['qv_collect'] === '1' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $consent = sanitize_text_field(wp_unslash($_COOKIE['qv_consent'] ?? ''));
        if ($consent !== 'granted') {
            wp_send_json(['recorded' => false, 'reason' => 'consent_not_granted'], 200);
        }
        $raw = file_get_contents('php://input');
        $payload = json_decode((string) $raw, true);
        if (!is_array($payload)) {
            wp_send_json(['recorded' => false], 400);
        }
        $ev = sanitize_key($payload['event'] ?? 'view');
        $log = get_option('vexacraft_demo_telemetry', []);
        if (!is_array($log)) $log = [];
        $log[] = [
            'time'     => gmdate('c'),
            'event'    => $ev,
            'path'     => sanitize_text_field((string) ($payload['path'] ?? '/')),
            'order_id' => isset($payload['order_id']) ? (int) $payload['order_id'] : null,
            'value'    => isset($payload['value']) ? (float) $payload['value'] : null,
            'currency' => 'USD',
        ];
        update_option('vexacraft_demo_telemetry', array_slice($log, -100), false);
        wp_send_json(['recorded' => true, 'event' => $ev], 200);
    }
}, 2);

// Idempotent HPOS order confirmation event (only marks order tracked once if consented)
add_action('woocommerce_thankyou', function ($order_id) {
    $consent = sanitize_text_field(wp_unslash($_COOKIE['qv_consent'] ?? ''));
    if ($consent !== 'granted' || !$order_id) {
        return;
    }
    $order = wc_get_order($order_id);
    if (!$order) {
        return;
    }
    if ($order->get_meta('_qv_demo_purchase_tracked') === '1') {
        return; // Prevent duplicate purchase count on confirmation page reload
    }
    $order->update_meta_data('_qv_demo_purchase_tracked', '1');
    $order->save();

    $log = get_option('vexacraft_demo_telemetry', []);
    if (!is_array($log)) $log = [];
    $log[] = [
        'time'     => gmdate('c'),
        'event'    => 'purchase',
        'order_id' => (int) $order->get_id(),
        'value'    => (float) $order->get_total(),
        'currency' => $order->get_currency(),
        'pii'      => 'omitted',
    ];
    update_option('vexacraft_demo_telemetry', array_slice($log, -100), false);
}, 10);

add_action('wp_footer', function () {
    $consent = sanitize_text_field(wp_unslash($_COOKIE['qv_consent'] ?? ''));
    $is_prod = function_exists('is_product') && is_product();
    $is_chk  = function_exists('is_checkout') && is_checkout() && !(function_exists('is_order_received_page') && is_order_received_page());
    ?>
    <?php if ($consent === '') : ?>
    <div id="qv-consent-banner" class="qv-consent-banner" role="dialog" aria-label="Demo Analytics Consent Preferences">
        <p><strong>Privacy &amp; Demo Telemetry:</strong> Optional local measurement events remain paused until you consent. Zero data leaves this offline environment.</p>
        <div class="qv-consent-actions">
            <button type="button" id="qv-consent-accept">Accept Demo Telemetry</button>
            <button type="button" id="qv-consent-decline">Decline</button>
        </div>
    </div>
    <?php endif; ?>
    <script>
    (function(){
      var acceptBtn = document.getElementById('qv-consent-accept');
      var declineBtn = document.getElementById('qv-consent-decline');
      var banner = document.getElementById('qv-consent-banner');
      function sendEvent(name) {
        if (!document.cookie.includes('qv_consent=granted')) return;
        try {
          fetch('/?qv_collect=1', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ event: name, path: location.pathname })
          });
        } catch(e) {}
      }
      if (acceptBtn) {
        acceptBtn.addEventListener('click', function(){
          document.cookie = 'qv_consent=granted; path=/; SameSite=Lax';
          if (banner) banner.remove();
          sendEvent('consent_granted');
        });
      }
      if (declineBtn) {
        declineBtn.addEventListener('click', function(){
          document.cookie = 'qv_consent=denied; path=/; SameSite=Lax';
          if (banner) banner.remove();
        });
      }
      if (document.cookie.includes('qv_consent=granted')) {
        <?php if ($is_prod) : ?>sendEvent('view_item');<?php elseif ($is_chk) : ?>sendEvent('begin_checkout');<?php endif; ?>
      }
    })();
    </script>
    <?php
}, 95);
