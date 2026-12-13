<?php
/**
 * Quadvexa DEMO-02 WooCommerce Remediated v2 Content, Duplicate Consolidation & TSF Configurator.
 * Executed cleanly during remediate-demo-02.mjs inside @wp-playground/cli PHP-WASM.
 */
if (!defined('ABSPATH')) {
    require_once '/wordpress/wp-load.php';
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user(1);

// Activate pinned The SEO Framework 5.2.3 cleanly
if (!is_plugin_active('autodescription/autodescription.php')) {
    activate_plugin('autodescription/autodescription.php');
}
update_option('woocommerce_coming_soon', 'no');
update_option('woocommerce_store_pages_only', 'no');
update_option('woocommerce_feature_order_attribution_enabled', 'no');

$upload_dir = wp_upload_dir();
$og_fallback_url = trailingslashit($upload_dir['baseurl']) . 'vexacraft-media/hero-vexacraft-optimized.webp';

// Configure TSF cleanly preserving defaults (WP core sitemaps retained for sitemap-redirect + wp_sitemaps_* hygiene filters)
$tsf_defaults = class_exists('\The_SEO_Framework\Data\Plugin\Setup')
    ? \The_SEO_Framework\Data\Plugin\Setup::get_default_options()
    : [];
$tsf_opts = get_option('autodescription-site-settings', []);
if (!is_array($tsf_opts)) {
    $tsf_opts = [];
}
$tsf_opts = array_merge($tsf_defaults, $tsf_opts, [
    'sitemaps_output'           => 0,
    'sitemaps_modified'         => 1,
    'title_separator'           => '|',
    'title_rem_additions'       => 0,
    'homepage_tagline'          => 0,
    'homepage_title'            => 'VexaCraft Outfitters | Simulated Apparel & Indie Audio Store',
    'homepage_description'      => 'Shop 25 simulated apparel, headwear, hoodies, and indie audio products in USD with verified specs, clear size guides, and offline HPOS order workflows.',
    'homepage_social_image_url' => $og_fallback_url,
    'social_image_fb_url'       => $og_fallback_url,
    'author_noindex'            => 1,
    'date_noindex'              => 1,
    'search_noindex'            => 1,
    'noindex_post_types'        => ['attachment' => 1, 'post' => 1],
    'noindex_taxonomies'        => ['post_format' => 1, 'post_tag' => 1, 'category' => 1, 'product_tag' => 1],
    'site_noindex'              => 0,
]);
update_option('autodescription-site-settings', $tsf_opts);

// Page SEO metadata & enriched buying/support copy
$page_seo = [
    'home' => [
        'title' => 'VexaCraft Outfitters | Simulated Apparel & Indie Audio Store',
        'desc'  => 'Shop 25 simulated apparel, headwear, hoodies, and indie audio products in USD with transparent specs, size charts, and offline WooCommerce HPOS checkout.',
    ],
    'shop' => [
        'title' => 'Shop Full Apparel & Audio Catalog | VexaCraft Outfitters',
        'desc'  => 'Browse cotton tees, fleece hoodies, knit sweaters, outerwear, accessories, and digital indie tracks across 7 structured WooCommerce categories.',
    ],
    'size-guide-and-care' => [
        'title'   => 'Apparel Size Guide & Fabric Care Chart | VexaCraft Outfitters',
        'desc'    => 'Find exact chest and length measurements in inches for Small, Medium, and Large tees, sweaters, and hoodies plus machine-wash fabric care tips.',
        'content' => '<p><strong>Choose the right fit first time:</strong> Every VexaCraft Outfitters cotton tee, polo, sweater, and fleece hoodie uses standardized unisex US sizing measured flat in inches across Small, Medium, and Large garments.</p><h2>Unisex Apparel Size Chart (Inches)</h2><table><thead><tr><th scope="col">Size</th><th scope="col">Chest Width (in)</th><th scope="col">Body Length (in)</th><th scope="col">Shoulder Fit Note</th></tr></thead><tbody><tr><td>Small (S)</td><td>36 - 38 in</td><td>27.0 in</td><td>Trim tailored shoulder and sleeves</td></tr><tr><td>Medium (M)</td><td>39 - 41 in</td><td>28.0 in</td><td>Standard true-to-size everyday fit</td></tr><tr><td>Large (L)</td><td>42 - 44 in</td><td>29.5 in</td><td>Relaxed chest room for layering over tees</td></tr></tbody></table><h2>Garment Wash &amp; Screen-Print Care</h2><p>Turn screen-printed VexaCraft Logo tees and embroidered hoodies inside out before machine washing cold on a gentle cycle. Avoid chlorine bleach and tumble dry on low heat or lay flat to dry so heavyweight cotton fleece keeps its shape without shrinkage.</p><p>Need help comparing between hoodie weights or outerwear sizing? Visit our <a href="/shop/">full apparel catalog</a>, inspect <a href="/product/v-neck-t-shirt/">variable tees</a>, or check <a href="/shipping-and-returns/">simulated shipping and 30-day return guidance</a>.</p>',
    ],
    'shipping-and-returns' => [
        'title'   => 'Shipping, Returns & Ordering FAQ | VexaCraft Outfitters',
        'desc'    => 'Review simulated $5.00 domestic flat-rate US shipping rates, virtual audio download delivery, and our offline 30-day simulated exchange and return terms.',
        'content' => '<p><strong>Clear simulated fulfillment terms:</strong> Physical apparel and accessories use a $5.00 Standard Demo Shipping flat rate across the domestic US demonstration zone, while virtual indie audio tracks deliver immediately after simulated order confirmation.</p><h2>Simulated Shipping Methods</h2><p>Orders placed via Offline Demo Test Payment complete locally inside WooCommerce High-Performance Order Storage (HPOS) SQLite without sending external emails or charging payment cards. Out-of-stock garments clearly show availability alternatives, and backorder socks display expected 5-7 business day handling notes.</p><h2>30-Day Simulated Exchanges &amp; Returns</h2><p>In a live storefront configuration matching this policy, unworn garments with original tags may be exchanged for another size within 30 days. Digital audio downloads are non-refundable once accessed. Browse <a href="/size-guide-and-care/">our size chart</a> before selecting a variant or <a href="/contact/">send a local support test note</a>.</p>',
    ],
    'about' => [
        'title' => 'About VexaCraft Outfitters (Simulated Store) | Quadvexa',
        'desc'  => 'Learn about VexaCraft Outfitters, a local offline WooCommerce demonstration store built by Quadvexa for ecommerce SEO, structured data, and accessibility testing.',
    ],
    'contact' => [
        'title'   => 'Contact Customer Support (Local Demo) | VexaCraft Outfitters',
        'desc'    => 'Contact VexaCraft Outfitters support regarding sizing, product care, or simulated demo orders. Messages save strictly to the local SQLite database.',
        'content' => '<p><strong>Need sizing advice or order clarification?</strong> Submit our local support form below to test accessible customer-service inquiries on this simulated WooCommerce storefront. Every submission is stored exclusively in the local WordPress SQLite database with zero external transmission or third-party email triggers.</p><h2>Support Hours &amp; Simulated Dispatch Info</h2><p>Fictional Warehouse Desk: 100 Demo Commerce Plaza, Suite 200, Austin, TX 78701. Before submitting a size question, feel free to check our <a href="/size-guide-and-care/">Apparel Size Guide</a> or review <a href="/shipping-and-returns/">Simulated Shipping &amp; Returns FAQ</a>. You can also browse active <a href="/product-category/clothing/hoodies/">cotton fleece hoodies</a> and <a href="/shop/">the full 25-product store catalog</a>.</p>[vexacraft_support_form]',
    ],
    'privacy-policy' => [
        'title' => 'Privacy Policy & Consent Preferences | VexaCraft Outfitters',
        'desc'  => 'Understand VexaCraft Outfitters offline privacy controls: zero external tracking, zero PII URL leakage, and explicit opt-in consent before any local demo telemetry.',
    ],
];

foreach ($page_seo as $slug => $cfg) {
    $p = get_page_by_path($slug);
    if (!$p) {
        continue;
    }
    $upd = ['ID' => $p->ID];
    if (!empty($cfg['content'])) {
        $upd['post_content'] = $cfg['content'];
    }
    wp_update_post($upd);
    update_post_meta($p->ID, '_genesis_title', $cfg['title']);
    update_post_meta($p->ID, '_tsf_title_no_blogname', 1);
    update_post_meta($p->ID, '_genesis_description', $cfg['desc']);
    update_post_meta($p->ID, '_social_image_url', $og_fallback_url);
}

// Remove leftover default WordPress Hello World post & Sample Page cleanly
foreach (['hello-world' => 'post', 'sample-page' => 'page'] as $leftover_slug => $ptype) {
    $lp = get_page_by_path($leftover_slug, OBJECT, $ptype);
    if ($lp) {
        wp_delete_post($lp->ID, true);
    }
}

// Reset Hoodie with Logo stock cleanly to 12 before post-fix tests & clear test telemetry logs
$hl_id = wc_get_product_id_by_sku('woo-hoodie-with-logo');
if ($hl_id) {
    $hl = wc_get_product($hl_id);
    if ($hl) {
        $hl->set_manage_stock(true);
        $hl->set_stock_quantity(12);
        $hl->set_stock_status('instock');
        $hl->save();
    }
}
delete_option('vexacraft_demo_telemetry');

// Consolidate duplicate color URLs (`shirt-cream` & `shirt-green`) cleanly behind primary `/product/shirt/`
$shirt_id = wc_get_product_id_by_sku('woo-fashion-shirt');
if ($shirt_id) {
    $shirt = wc_get_product($shirt_id);
    if ($shirt) {
        $shirt->set_short_description('Soft breathable combed-cotton casual button-up shirt available in Classic Blue, with legacy Cream and Forest Green archival releases consolidated here.');
        $shirt->set_description("Crafted from heavyweight breathable organic cotton twill, the VexaCraft Casual Shirt transitions easily from workwear layering to weekend wear. Regular price \$20.00 (on sale \$18.00 USD) in stock and ready for demo checkout.\n\nMaterial & Care: 100% ring-spun cotton twill (165 GSM), pre-shrunk finish, reinforced collar stays. Cold machine wash gentle cycle. Refer to our Apparel Size Guide for chest measurements.");
        $shirt->save();
    }
}
foreach (['woo-fashion-shirt-cream', 'woo-fashion-shirt-green'] as $dup_sku) {
    $did = wc_get_product_id_by_sku($dup_sku);
    if ($did) {
        $dp = wc_get_product($did);
        if ($dp) {
            $dp->set_status('draft');
            $dp->set_catalog_visibility('hidden');
            $dp->save();
            wc_delete_product_transients($did);
        }
    }
}
if (function_exists('wc_delete_product_transients')) {
    wc_delete_product_transients();
}

// Upgrade ALL active catalog product descriptions (eliminating boilerplate Latin filler) & unique TSF metadata
$products = wc_get_products(['status' => 'publish', 'limit' => 100]);
foreach ($products as $prod) {
    if ($prod->get_catalog_visibility() === 'hidden') {
        continue;
    }
    $name = $prod->get_name();
    $sku  = $prod->get_sku() ?: ('VC-' . $prod->get_id());
    $price_num = $prod->get_price() !== '' ? number_format((float) $prod->get_price(), 2) : '18.00';
    $stock_status = $prod->get_stock_status();
    $avail_phrase = ($stock_status === 'outofstock')
        ? 'Currently marked out of stock with in-stock alternatives listed'
        : (($stock_status === 'onbackorder') ? 'Available for backorder shipment in 5-7 business days' : 'In stock for offline demo checkout');

    $cats = wp_get_post_terms($prod->get_id(), 'product_cat', ['fields' => 'names']);
    $cat_label = (!empty($cats) && !is_wp_error($cats)) ? implode(', ', $cats) : 'Apparel';
    $is_virtual = $prod->is_virtual();

    $short = $is_virtual
        ? "{$name} (SKU {$sku}) - Digital indie audio release from VexaCraft Outfitters priced at \${$price_num} USD for instant offline demo download."
        : "{$name} (SKU {$sku}) - Quality {$cat_label} piece by VexaCraft Outfitters priced at \${$price_num} USD. {$avail_phrase}.";

    $long = $is_virtual
        ? "Stream and download the simulated indie release '{$name}' directly from VexaCraft Outfitters. Encoded as a virtual digital item (zero physical shipping fee applied at checkout).\n\nFormat & Licensing: Royalty-free local placeholder track inside our WooCommerce HPOS offline sandbox. Priced at \${$price_num} USD with verified online schema and shopping feed parity."
        : "Designed for durable everyday wear, {$name} belongs to our {$cat_label} lineup at VexaCraft Outfitters (SKU {$sku}). Offered at \${$price_num} USD with transparent sizing specifications and offline WooCommerce order fulfillment.\n\nMaterials & Sizing: Engineered from pre-shrunk combed cotton blends or durable accessory hardware with reinforced seams. Pair with our Apparel Size Guide (36-44 in chest coverage) and \$5.00 domestic flat-rate demo shipping policy. Availability status: {$avail_phrase}.";

    if ($prod->get_sku() !== 'woo-fashion-shirt') {
        $prod->set_short_description($short);
        $prod->set_description($long);
        $prod->save();
    }

    update_post_meta($prod->get_id(), '_genesis_title', "{$name} (\${$price_num} USD) | VexaCraft Outfitters");
    update_post_meta($prod->get_id(), '_tsf_title_no_blogname', 1);
    update_post_meta($prod->get_id(), '_genesis_description', "Buy {$name} (SKU {$sku}) for \${$price_num} USD at VexaCraft Outfitters. {$avail_phrase} with clear size charts and demo checkout.");
    $p_img_url = $prod->get_image_id() ? wp_get_attachment_url($prod->get_image_id()) : $og_fallback_url;
    update_post_meta($prod->get_id(), '_social_image_url', $p_img_url ?: $og_fallback_url);
}

// Upgrade ALL product_cat descriptions & TSF term metadata
$cat_guides = [
    'clothing'    => ['Clothing & Apparel | VexaCraft Outfitters', 'Explore VexaCraft Outfitters simulated clothing collection spanning organic cotton tees, heavyweight hoodies, knitwear sweaters, and button-up shirts with clear inch sizing.'],
    'tshirts'     => ['Cotton T-Shirts & Polos | VexaCraft Outfitters', 'Browse VexaCraft short-sleeve, long-sleeve, polo, and variable multi-color V-neck cotton tees available in Small, Medium, and Large fits starting at $15.00 USD.'],
    'hoodies'     => ['Pullover & Zip Hoodies | VexaCraft Outfitters', 'Shop fleece pullover hoodies, embroidered VexaCraft logo hoodies, pocket sweatshirts, and full-zip fleece jackets priced from $35.00 to $45.00 USD.'],
    'accessories' => ['Hats, Beanies, Belts & Sunglasses | VexaCraft Outfitters', 'Discover everyday caps, knit winter beanies, brass-buckle belts, backorder merino socks, and eyewear accessories inside the VexaCraft simulated store.'],
    'music'       => ['Indie Digital Audio Releases | VexaCraft Outfitters', 'Explore virtual downloadable indie singles and full albums exempt from shipping charges in our local WooCommerce checkout simulation.'],
    'decor'       => ['Studio Pennants & Goods | VexaCraft Outfitters', 'Browse collectible partner studio decor items and showcase pennants curated inside the VexaCraft Outfitters catalog.'],
    'sweater'     => ['Knitwear & Sweaters | VexaCraft Outfitters', 'Shop multi-size cotton knit sweaters in Forest Green and Warm Beige variations with clear chest sizing and live variant inventory tracking.'],
    'shirts'      => ['Casual Button-Up Shirts & Blouses | VexaCraft Outfitters', 'Explore structured casual cotton twill shirts and tailored blouses with consolidated color options and unified canonical URLs.'],
    'jackets'     => ['Outerwear & Utility Jackets | VexaCraft Outfitters', 'Review technical seasonal jackets displaying accurate out-of-stock status, transparent product schema, and instant in-stock apparel alternatives.'],
];

foreach (get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]) as $t) {
    $cfg = $cat_guides[$t->slug] ?? [ucfirst($t->name) . ' Catalog | VexaCraft Outfitters', "Browse {$t->name} products inside the VexaCraft Outfitters simulated WooCommerce catalog with verified pricing and availability."];
    wp_update_term($t->term_id, 'product_cat', ['description' => $cfg[1]]);
    update_term_meta($t->term_id, 'autodescription-term-meta', [
        'doctitle'    => $cfg[0],
        'description' => $cfg[1],
    ]);
}

if (function_exists('wc_update_product_lookup_tables')) {
    wc_update_product_lookup_tables();
}
global $wp_rewrite;
$wp_rewrite->set_permalink_structure('/%postname%/');
$wp_rewrite->flush_rules(true);
