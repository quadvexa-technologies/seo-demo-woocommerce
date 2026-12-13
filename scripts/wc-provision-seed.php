<?php
/**
 * Quadvexa DEMO-02 WooCommerce Offline Provisioning & Catalog Seeder.
 * Reads ONLY pinned local upstream CSVs (sample_products.csv + experimental_fashion_sample_9_products.csv)
 * and local cached product images from /wordpress/wp-content/uploads/vexacraft-seed/product-images/.
 * Zero external HTTP requests. Zero core modifications.
 */
if (!defined('ABSPATH')) {
    require_once '/wordpress/wp-load.php';
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/taxonomy.php';

function qv_d02_parse_csv($file) {
    $rows = [];
    if (!file_exists($file)) {
        return $rows;
    }
    $fh = fopen($file, 'rb');
    if (!$fh) {
        return $rows;
    }
    $header = fgetcsv($fh, 0, ',', '"', '');
    if (!$header) {
        fclose($fh);
        return $rows;
    }
    // Strip UTF-8 BOM on first column
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
    while (($data = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        if (count($data) === 1 && trim((string) $data[0]) === '') {
            continue;
        }
        $assoc = [];
        foreach ($header as $i => $col) {
            $assoc[$col] = $data[$i] ?? '';
        }
        $rows[] = $assoc;
    }
    fclose($fh);
    return $rows;
}

function qv_d02_attach_local_image($filename, $uploads_src_dir, &$cache) {
    $filename = basename(trim((string) $filename));
    if ($filename === '') {
        return 0;
    }
    if (isset($cache[$filename])) {
        return $cache[$filename];
    }
    $existing = get_posts([
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'posts_per_page' => 1,
        'meta_key'       => '_qv_source_file',
        'meta_value'     => $filename,
        'fields'         => 'ids',
    ]);
    if (!empty($existing)) {
        $cache[$filename] = (int) $existing[0];
        return $cache[$filename];
    }

    $src = rtrim($uploads_src_dir, '/') . '/' . $filename;
    if (!file_exists($src)) {
        return 0;
    }

    $upload_dir = wp_upload_dir();
    $dest_dir = trailingslashit($upload_dir['basedir']) . 'vexacraft-products';
    wp_mkdir_p($dest_dir);
    $dest = trailingslashit($dest_dir) . $filename;
    copy($src, $dest);

    $filetype = wp_check_filetype($filename, null);
    $title = ucwords(str_replace(['-', '_', '.jpg', '.jpeg', '.png', '.webp'], [' ', ' ', '', '', '', ''], $filename));
    $attach_id = wp_insert_attachment([
        'guid'           => trailingslashit($upload_dir['baseurl']) . 'vexacraft-products/' . $filename,
        'post_mime_type' => $filetype['type'] ?: 'image/jpeg',
        'post_title'     => sanitize_text_field($title),
        'post_content'   => '',
        'post_status'    => 'inherit',
    ], $dest);

    if (!is_wp_error($attach_id) && $attach_id > 0) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $meta = wp_generate_attachment_metadata($attach_id, $dest);
        if (!empty($meta)) {
            wp_update_attachment_metadata($attach_id, $meta);
        }
        update_post_meta($attach_id, '_qv_source_file', $filename);
        update_post_meta($attach_id, '_wp_attachment_image_alt', sanitize_text_field($title . ' product photo'));
        $cache[$filename] = (int) $attach_id;
        return $cache[$filename];
    }
    return 0;
}

function qv_d02_ensure_categories($cat_string, &$cat_cache) {
    $ids = [];
    $groups = array_filter(array_map('trim', explode(',', (string) $cat_string)));
    foreach ($groups as $path) {
        $parts = array_filter(array_map('trim', explode('>', $path)));
        $parent_id = 0;
        $running = '';
        foreach ($parts as $part) {
            $running .= ($running === '' ? '' : '>') . $part;
            if (isset($cat_cache[$running])) {
                $parent_id = $cat_cache[$running];
                continue;
            }
            $term = term_exists($part, 'product_cat', $parent_id);
            if (!$term) {
                $term = wp_insert_term($part, 'product_cat', ['parent' => $parent_id]);
            }
            if (!is_wp_error($term)) {
                $tid = (int) (is_array($term) ? $term['term_id'] : $term);
                $cat_cache[$running] = $tid;
                $parent_id = $tid;
            }
        }
        if ($parent_id > 0) {
            $ids[] = $parent_id;
        }
    }
    return array_values(array_unique($ids));
}

function qv_d02_ensure_global_attributes() {
    if (!function_exists('wc_create_attribute')) {
        return;
    }
    $wanted = [
        'color' => ['name' => 'Color', 'terms' => ['Blue', 'Green', 'Red', 'Beige', 'Gray', 'Yellow']],
        'size'  => ['name' => 'Size', 'terms' => ['Large', 'Medium', 'Small']],
    ];
    foreach ($wanted as $slug => $cfg) {
        $tax = 'pa_' . $slug;
        $attr_id = wc_attribute_taxonomy_id_by_name($slug);
        if (!$attr_id) {
            $attr_id = wc_create_attribute([
                'name'         => $cfg['name'],
                'slug'         => $slug,
                'type'         => 'select',
                'order_by'     => 'menu_order',
                'has_archives' => false,
            ]);
        }
        if (!taxonomy_exists($tax)) {
            register_taxonomy($tax, ['product'], ['hierarchical' => false, 'show_ui' => false, 'query_var' => true, 'rewrite' => false]);
        }
        foreach ($cfg['terms'] as $term_name) {
            if (!term_exists($term_name, $tax)) {
                wp_insert_term($term_name, $tax);
            }
        }
    }
    delete_transient('wc_attribute_taxonomies');
}

function qv_d02_build_product_attributes($row) {
    $attrs = [];
    for ($n = 1; $n <= 2; $n++) {
        $name = trim((string) ($row["Attribute {$n} name"] ?? ''));
        $vals_raw = trim((string) ($row["Attribute {$n} value(s)"] ?? ''));
        if ($name === '') {
            continue;
        }
        $is_global = ((string) ($row["Attribute {$n} global"] ?? '0') === '1');
        $vals = array_values(array_filter(array_map('trim', explode(',', $vals_raw))));
        if (empty($vals)) {
            if (strtolower($name) === 'size') {
                $vals = ['Large', 'Medium', 'Small'];
            } else {
                $vals = ['Standard'];
            }
        }
        $attr = new WC_Product_Attribute();
        $slug = sanitize_title($name);
        $tax = 'pa_' . $slug;
        if ($is_global && taxonomy_exists($tax)) {
            $term_ids = [];
            foreach ($vals as $v) {
                $t = term_exists($v, $tax);
                if (!$t) {
                    $t = wp_insert_term($v, $tax);
                }
                if (!is_wp_error($t)) {
                    $term_ids[] = (int) (is_array($t) ? $t['term_id'] : $t);
                }
            }
            $attr->set_id(wc_attribute_taxonomy_id_by_name($slug));
            $attr->set_name($tax);
            $attr->set_options($term_ids);
        } else {
            $attr->set_id(0);
            $attr->set_name($name);
            $attr->set_options($vals);
        }
        $attr->set_position($n - 1);
        $attr->set_visible(true);
        $attr->set_variation(strpos((string) ($row['Type'] ?? ''), 'variable') !== false);
        $attrs[] = $attr;
    }
    return $attrs;
}

function qv_d02_provision_all($seed_dir) {
    $errors = [];

    if (function_exists('wp_set_current_user')) {
        wp_set_current_user(1);
    }

    // Ensure readable pretty permalinks immediately
    global $wp_rewrite;
    $wp_rewrite->set_permalink_structure('/%postname%/');
    $wp_rewrite->flush_rules(true);

    if (!class_exists('WooCommerce')) {
        return ['ok' => false, 'error' => 'WooCommerce plugin not loaded'];
    }

    // Core store + offline COD + HPOS options before install/sync
    update_option('blogname', 'VexaCraft Outfitters');
    update_option('blogdescription', 'Simulated Apparel and Indie Audio Store - Demonstration Only');
    update_option('blog_public', '1');
    update_option('woocommerce_store_address', '100 Demo Commerce Plaza');
    update_option('woocommerce_store_address_2', 'Suite 200');
    update_option('woocommerce_store_city', 'Austin');
    update_option('woocommerce_default_country', 'US:TX');
    update_option('woocommerce_store_postcode', '78701');
    update_option('woocommerce_currency', 'USD');
    update_option('woocommerce_price_num_decimals', '2');
    update_option('woocommerce_weight_unit', 'lbs');
    update_option('woocommerce_dimension_unit', 'in');
    update_option('woocommerce_allow_tracking', 'no');
    update_option('woocommerce_show_marketplace_suggestions', 'no');
    update_option('woocommerce_task_list_hidden', 'yes');
    update_option('woocommerce_onboarding_profile', ['skipped' => true]);
    update_option('woocommerce_coming_soon', 'no');
    update_option('woocommerce_store_pages_only', 'no');
    update_option('woocommerce_calc_taxes', 'yes');
    update_option('woocommerce_prices_include_tax', 'no');
    update_option('woocommerce_enable_guest_checkout', 'yes');
    update_option('woocommerce_enable_signup_and_login_from_checkout', 'no');
    update_option('woocommerce_manage_stock', 'yes');
    update_option('woocommerce_hold_stock_minutes', '0');
    update_option('woocommerce_notify_low_stock_amount', '2');
    update_option('woocommerce_custom_orders_table_enabled', 'yes');
    update_option('woocommerce_custom_orders_table_data_sync_enabled', 'no');
    update_option('woocommerce_catalog_columns', 4);
    update_option('woocommerce_catalog_rows', 3);

    update_option('woocommerce_cod_settings', [
        'enabled'            => 'yes',
        'title'              => 'Offline Demo Test Payment (No Charge)',
        'description'        => 'Simulated demonstration order completion. Zero real payment is charged or transmitted.',
        'instructions'       => 'Simulated demo order recorded locally in WooCommerce HPOS SQLite database.',
        'enable_for_methods' => [],
        'enable_for_virtual' => 'yes',
    ]);
    update_option('woocommerce_bacs_settings', ['enabled' => 'no']);
    update_option('woocommerce_cheque_settings', ['enabled' => 'no']);
    update_option('woocommerce_gateway_order', ['cod' => 0]);

    // Trigger WooCommerce installer & HPOS tables cleanly on SQLite
    require_once WC_ABSPATH . 'includes/class-wc-install.php';
    WC_Install::install();
    if (class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer')) {
        $sync = wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class);
        if (method_exists($sync, 'create_database_tables')) {
            $sync->create_database_tables();
        }
    }

    // Create downloadable local demo audio sample inside WooCommerce approved download directory
    $upload_dir = wp_upload_dir();
    $demo_dl_dir = trailingslashit($upload_dir['basedir']) . 'woocommerce_uploads';
    wp_mkdir_p($demo_dl_dir);
    $dl_file = trailingslashit($demo_dl_dir) . 'vexacraft-demo-audio-note.txt';
    file_put_contents($dl_file, "VexaCraft Simulated Digital Audio Track (Offline Demo Placeholder).\nZero external audio hosted.\n");
    $dl_url = trailingslashit($upload_dir['baseurl']) . 'woocommerce_uploads/vexacraft-demo-audio-note.txt';
    if (class_exists('\Automattic\WooCommerce\Internal\ProductDownloads\ApprovedDirectories\Register')) {
        $reg = wc_get_container()->get(\Automattic\WooCommerce\Internal\ProductDownloads\ApprovedDirectories\Register::class);
        if (method_exists($reg, 'add_approved_directory')) {
            try {
                $reg->add_approved_directory(trailingslashit($upload_dir['baseurl']) . 'woocommerce_uploads/', true);
                $reg->add_approved_directory(trailingslashit($upload_dir['basedir']) . 'woocommerce_uploads/', true);
            } catch (\Throwable $ignore) {}
        }
    }

    // Flat rate offline shipping zone (US / Rest of World)
    if (class_exists('WC_Shipping_Zones')) {
        $zones = WC_Shipping_Zones::get_zones();
        if (empty($zones)) {
            $zone = new WC_Shipping_Zone();
            $zone->set_zone_name('Simulated Domestic US');
            $zone->add_location('US', 'country');
            $zone->save();
            $instance_id = $zone->add_shipping_method('flat_rate');
            if ($instance_id) {
                update_option('woocommerce_flat_rate_' . $instance_id . '_settings', [
                    'title'      => 'Standard Demo Shipping',
                    'tax_status' => 'taxable',
                    'cost'       => '5.00',
                ]);
            }
            $zone->add_shipping_method('free_shipping');
        }
    }

    // Import sample tax rates
    global $wpdb;
    $tax_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_tax_rates");
    if ($tax_count === 0 && file_exists($seed_dir . '/sample_tax_rates.csv')) {
        $tax_rows = qv_d02_parse_csv($seed_dir . '/sample_tax_rates.csv');
        foreach ($tax_rows as $tr) {
            WC_Tax::_insert_tax_rate([
                'tax_rate_country'  => $tr['Country Code'] ?? 'US',
                'tax_rate_state'    => $tr['State Code'] ?? '',
                'tax_rate_rate'     => $tr['Rate %'] ?? '0',
                'tax_rate_name'     => $tr['Tax Name'] ?? 'Tax',
                'tax_rate_priority' => (int) ($tr['Priority'] ?? 1),
                'tax_rate_compound' => (int) ($tr['Compound'] ?? 0),
                'tax_rate_shipping' => (int) ($tr['Shipping'] ?? 1),
                'tax_rate_class'    => $tr['Tax Class'] ?? '',
            ]);
        }
    }

    qv_d02_ensure_global_attributes();

    // Ensure clean Storefront WooCommerce core + editorial pages
    $pages_spec = [
        'home' => [
            'title'   => 'VexaCraft Outfitters — Simulated Apparel & Audio Store',
            'slug'    => 'home',
            'content' => '<section class="vexacraft-hero"><h2>Apparel, Accessories &amp; Indie Audio (Simulated Catalog)</h2><p>Browse our 24-item demonstration catalog powered by official WooCommerce sample products and Storefront, running strictly offline on local WordPress SQLite with High-Performance Order Storage (HPOS).</p><p><a class="button" href="/shop/">Browse Full Catalog</a> <a class="button alt" href="/size-guide-and-care/">Apparel Size Guide</a></p></section><h2>Featured Apparel &amp; Gear</h2>[products limit="8" columns="4" orderby="popularity"]<h2>Shop by Category</h2>[product_categories number="6" columns="3" hide_empty="1"]',
        ],
        'shop' => [
            'title'   => 'Shop',
            'slug'    => 'shop',
            'content' => '',
        ],
        'cart' => [
            'title'   => 'Cart',
            'slug'    => 'cart',
            'content' => '[woocommerce_cart]',
        ],
        'checkout' => [
            'title'   => 'Checkout',
            'slug'    => 'checkout',
            'content' => '[woocommerce_checkout]',
        ],
        'my-account' => [
            'title'   => 'My account',
            'slug'    => 'my-account',
            'content' => '[woocommerce_my_account]',
        ],
        'size-guide-and-care' => [
            'title'   => 'Apparel Size Guide & Fabric Care',
            'slug'    => 'size-guide-and-care',
            'content' => '<p>Use this size chart for VexaCraft tees, polos, hoodies, and knitwear in the simulated catalog.</p><table><thead><tr><th scope="col">Size</th><th scope="col">Chest (in)</th><th scope="col">Length (in)</th><th scope="col">Fit Note</th></tr></thead><tbody><tr><td>Small</td><td>36-38</td><td>27</td><td>Trim everyday fit</td></tr><tr><td>Medium</td><td>39-41</td><td>28</td><td>Standard true-to-size fit</td></tr><tr><td>Large</td><td>42-44</td><td>29</td><td>Relaxed chest and shoulder fit</td></tr></tbody></table><h2>Care Instructions</h2><p>Machine wash cold inside out on gentle cycle. Tumble dry low or hang dry to preserve screen-printed logos.</p>',
        ],
        'about' => [
            'title'   => 'About VexaCraft Outfitters',
            'slug'    => 'about',
            'content' => '<p><strong>VexaCraft Outfitters</strong> is a non-commercial, simulated WooCommerce storefront maintained locally by Quadvexa for e-commerce technical SEO, structured data, accessibility, and checkout regression verification.</p><p>Fictional Warehouse: 100 Demo Commerce Plaza, Suite 200, Austin, TX 78701 (no real retail fulfillment occurs).</p>',
        ],
        'shipping-and-returns' => [
            'title'   => 'Shipping, Returns & Buying FAQ',
            'slug'    => 'shipping-and-returns',
            'content' => '<h2>Simulated Shipping Policy</h2><p>Standard Demo Shipping is $5.00 flat rate across the domestic US demonstration zone, with digital audio downloads marked virtual and exempt from physical shipping.</p><h2>Returns Policy (Simulated)</h2><p>In a production storefront matching this policy, unworn apparel within 30 days is eligible for exchange or refund. No real returns are processed on this demo instance.</p>',
        ],
        'contact' => [
            'title'   => 'Contact Support',
            'slug'    => 'contact',
            'content' => '<p>Have questions about product sizing or a simulated test order? Send a local test message below (saved strictly to the local WordPress SQLite database; zero external email sent).</p>[vexacraft_support_form]',
        ],
        'privacy-policy' => [
            'title'   => 'Privacy Policy & Consent Preferences',
            'slug'    => 'privacy-policy',
            'content' => '<p><strong>Simulated Store Notice:</strong> This demonstration store collects zero personal data externally and sends zero analytics to remote servers. Optional local measurement telemetry is strictly gated behind explicit opt-in consent.</p>',
        ],
    ];

    $page_ids = [];
    foreach ($pages_spec as $key => $spec) {
        $found = get_page_by_path($spec['slug']);
        if ($found) {
            wp_update_post([
                'ID'           => $found->ID,
                'post_title'   => $spec['title'],
                'post_content' => $spec['content'],
                'post_status'  => 'publish',
            ]);
            $page_ids[$key] = (int) $found->ID;
        } else {
            $pid = wp_insert_post([
                'post_type'    => 'page',
                'post_status'  => 'publish',
                'post_title'   => $spec['title'],
                'post_name'    => $spec['slug'],
                'post_content' => $spec['content'],
            ]);
            $page_ids[$key] = (int) $pid;
        }
    }

    update_option('show_on_front', 'page');
    update_option('page_on_front', $page_ids['home']);
    update_option('woocommerce_shop_page_id', $page_ids['shop']);
    update_option('woocommerce_cart_page_id', $page_ids['cart']);
    update_option('woocommerce_checkout_page_id', $page_ids['checkout']);
    update_option('woocommerce_myaccount_page_id', $page_ids['my-account']);
    update_option('wp_page_for_privacy_policy', $page_ids['privacy-policy']);
    wp_publish_post($page_ids['privacy-policy']);

    // Load upstream CSV rows cleanly
    $rows_main = qv_d02_parse_csv($seed_dir . '/sample_products.csv');
    $rows_exp  = qv_d02_parse_csv($seed_dir . '/experimental_fashion_sample_9_products.csv');
    $all_rows  = array_merge($rows_main, $rows_exp);

    $img_cache = [];
    $cat_cache = [];
    $sku_to_id = [];
    $parent_rows = [];
    $var_rows = [];

    foreach ($all_rows as $r) {
        $type = strtolower(trim((string) ($r['Type'] ?? '')));
        if ($type === 'variation') {
            $var_rows[] = $r;
        } elseif ($type !== '') {
            $parent_rows[] = $r;
        }
    }

    $created_parents = 0;
    $created_variations = 0;
    $images_dir = $seed_dir . '/product-images';

    // First pass: parent products
    foreach ($parent_rows as $r) {
        $sku = trim((string) ($r['SKU'] ?? ''));
        $existing_id = $sku !== '' ? wc_get_product_id_by_sku($sku) : 0;
        if ($existing_id > 0) {
            $sku_to_id[$sku] = $existing_id;
            continue;
        }

        $raw_type = strtolower(trim((string) $r['Type']));
        if (strpos($raw_type, 'variable') !== false) {
            $product = new WC_Product_Variable();
        } elseif (strpos($raw_type, 'grouped') !== false) {
            $product = new WC_Product_Grouped();
        } elseif (strpos($raw_type, 'external') !== false) {
            $product = new WC_Product_External();
        } else {
            $product = new WC_Product_Simple();
        }

        $name = trim((string) $r['Name']);
        $product->set_name($name);
        $product->set_status('publish');
        $product->set_catalog_visibility($r['Visibility in catalog'] ?: 'visible');
        $product->set_featured(((string) $r['Is featured?']) === '1');
        $product->set_sku($sku);
        $product->set_short_description($r['Short description'] ?? '');
        $product->set_description($r['Description'] ?? '');
        $product->set_reviews_allowed(((string) ($r['Allow customer reviews?'] ?? '1')) === '1');
        $product->set_tax_status($r['Tax status'] ?: 'taxable');
        if (!empty($r['Tax class'])) {
            $product->set_tax_class($r['Tax class']);
        }
        if ($r['Weight (lbs)'] !== '') {
            $product->set_weight($r['Weight (lbs)']);
        }
        if ($r['Length (in)'] !== '') {
            $product->set_length($r['Length (in)']);
        }
        if ($r['Width (in)'] !== '') {
            $product->set_width($r['Width (in)']);
        }
        if ($r['Height (in)'] !== '') {
            $product->set_height($r['Height (in)']);
        }

        if (strpos($raw_type, 'virtual') !== false) {
            $product->set_virtual(true);
        }
        if (strpos($raw_type, 'downloadable') !== false) {
            $product->set_downloadable(true);
            $dl_obj = new WC_Product_Download();
            $dl_obj->set_name($name . ' Demo Audio');
            $dl_obj->set_file($dl_url);
            $product->set_downloads([$dl_obj]);
            $product->set_download_limit(5);
            $product->set_download_expiry(30);
        }

        // Price normalization (Blouse in experimental CSV had blank price)
        $reg_price = trim((string) ($r['Regular price'] ?? ''));
        $sale_price = trim((string) ($r['Sale price'] ?? ''));
        if ($sku === 'woo-fashion-blouse' && $reg_price === '') {
            $reg_price = '24';
        }
        if ($sku === 'woo-fashion-socks') {
            $reg_price = ''; // parent variable holds child variation prices
        }
        if ($reg_price !== '') {
            $product->set_regular_price($reg_price);
        }
        if ($sale_price !== '') {
            $product->set_sale_price($sale_price);
        }

        if ($product->is_type('external')) {
            $product->set_product_url('https://example.invalid/demo-partner-pennant');
            $product->set_button_text($r['Button text'] ?: 'View Partner Showcase (Demo)');
        }

        // Realistic inventory diversity
        if ($sku === 'woo-hoodie-with-logo') {
            $product->set_manage_stock(true);
            $product->set_stock_quantity(12);
            $product->set_stock_status('instock');
        } elseif ($sku === 'woo-fashion-jacket' || $sku === 'woo-fashion-shirt-cream') {
            $product->set_manage_stock(true);
            $product->set_stock_quantity(0);
            $product->set_stock_status('outofstock');
        } elseif ($sku === 'woo-cap') {
            $product->set_manage_stock(true);
            $product->set_stock_quantity(2);
            $product->set_stock_status('instock');
        } elseif ($sku === 'woo-fashion-socks') {
            $product->set_manage_stock(false);
            $product->set_stock_status('onbackorder');
        } else {
            $qty = trim((string) ($r['Stock'] ?? ''));
            if ($qty !== '') {
                $product->set_manage_stock(true);
                $product->set_stock_quantity((int) $qty);
            }
            $product->set_stock_status(((string) ($r['In stock?'] ?? '1')) === '0' ? 'outofstock' : 'instock');
        }

        // Categories
        $cat_ids = qv_d02_ensure_categories($r['Categories'] ?? '', $cat_cache);
        if (!empty($cat_ids)) {
            $product->set_category_ids($cat_ids);
        }

        // Images from local pinned files
        $img_urls = array_values(array_filter(array_map('trim', explode(',', (string) ($r['Images'] ?? '')))));
        $attach_ids = [];
        foreach ($img_urls as $u) {
            $aid = qv_d02_attach_local_image(basename(parse_url($u, PHP_URL_PATH)), $images_dir, $img_cache);
            if ($aid > 0) {
                $attach_ids[] = $aid;
            }
        }
        if (!empty($attach_ids)) {
            $product->set_image_id($attach_ids[0]);
            if (count($attach_ids) > 1) {
                $product->set_gallery_image_ids(array_slice($attach_ids, 1));
            }
        }

        // Attributes for variable & attribute-filtered products
        if ($sku === 'woo-fashion-socks') {
            $r['Attribute 1 name'] = 'Size';
            $r['Attribute 1 value(s)'] = 'Large, Medium, Small';
            $r['Attribute 1 global'] = '1';
        }
        $attrs = qv_d02_build_product_attributes($r);
        if (!empty($attrs)) {
            $product->set_attributes($attrs);
        }

        $pid = $product->save();
        if ($pid > 0) {
            $sku_to_id[$sku] = (int) $pid;
            $created_parents++;
        } else {
            $errors[] = "Failed to save parent product {$sku}";
        }
    }

    // Second pass: Grouped child links (`logo-collection`)
    if (!empty($sku_to_id['logo-collection'])) {
        $grouped = wc_get_product($sku_to_id['logo-collection']);
        if ($grouped && $grouped->is_type('grouped')) {
            $children = array_values(array_filter([
                $sku_to_id['woo-hoodie-with-logo'] ?? 0,
                $sku_to_id['woo-tshirt'] ?? 0,
                $sku_to_id['woo-beanie'] ?? 0,
            ]));
            $grouped->set_children($children);
            $grouped->save();
        }
    }

    // Third pass: CSV variation rows + generated Sweater & Socks variations
    $extra_vars = [
        ['SKU' => 'woo-fashion-sweater-green-m', 'Name' => 'Sweater - Green, Medium', 'Parent' => 'woo-fashion-sweater', 'Regular price' => '18', 'Sale price' => '16', 'Stock' => '3', 'In stock?' => '1', 'Attribute 1 name' => 'Color', 'Attribute 1 value(s)' => 'Green', 'Attribute 2 name' => 'Size', 'Attribute 2 value(s)' => 'Medium', 'Images' => '167113823-3f0757ff-c7c2-44d0-a1e9-0b006772b39a.jpeg'],
        ['SKU' => 'woo-fashion-sweater-beige-l', 'Name' => 'Sweater - Beige, Large',  'Parent' => 'woo-fashion-sweater', 'Regular price' => '18', 'Sale price' => '16', 'Stock' => '2', 'In stock?' => '1', 'Attribute 1 name' => 'Color', 'Attribute 1 value(s)' => 'Beige', 'Attribute 2 name' => 'Size', 'Attribute 2 value(s)' => 'Large',  'Images' => '167113851-84b1da86-5c2a-4cce-9deb-4444848778d4.jpeg'],
        ['SKU' => 'woo-fashion-socks-s',         'Name' => 'Socks - Small',           'Parent' => 'woo-fashion-socks',   'Regular price' => '3',  'Sale price' => '',   'Stock' => '',  'In stock?' => '1', 'Attribute 1 name' => 'Size',  'Attribute 1 value(s)' => 'Small', 'Attribute 2 name' => '', 'Attribute 2 value(s)' => '', 'Images' => ''],
        ['SKU' => 'woo-fashion-socks-m',         'Name' => 'Socks - Medium',          'Parent' => 'woo-fashion-socks',   'Regular price' => '3',  'Sale price' => '',   'Stock' => '',  'In stock?' => '1', 'Attribute 1 name' => 'Size',  'Attribute 1 value(s)' => 'Medium','Attribute 2 name' => '', 'Attribute 2 value(s)' => '', 'Images' => ''],
        ['SKU' => 'woo-fashion-socks-l',         'Name' => 'Socks - Large',           'Parent' => 'woo-fashion-socks',   'Regular price' => '4',  'Sale price' => '',   'Stock' => '',  'In stock?' => '1', 'Attribute 1 name' => 'Size',  'Attribute 1 value(s)' => 'Large', 'Attribute 2 name' => '', 'Attribute 2 value(s)' => '', 'Images' => ''],
    ];

    foreach (array_merge($var_rows, $extra_vars) as $vr) {
        $vsku = trim((string) ($vr['SKU'] ?? ''));
        if ($vsku !== '' && wc_get_product_id_by_sku($vsku) > 0) {
            continue;
        }
        $psku = trim((string) ($vr['Parent'] ?? ''));
        $parent_id = $sku_to_id[$psku] ?? wc_get_product_id_by_sku($psku);
        if (!$parent_id) {
            continue;
        }
        $var = new WC_Product_Variation();
        $var->set_parent_id($parent_id);
        $var->set_status('publish');
        if ($vsku !== '') {
            $var->set_sku($vsku);
        }
        if ($vr['Regular price'] !== '') {
            $var->set_regular_price($vr['Regular price']);
        }
        if ($vr['Sale price'] !== '') {
            $var->set_sale_price($vr['Sale price']);
        }
        if (($psku === 'woo-fashion-socks')) {
            $var->set_stock_status('onbackorder');
        } elseif (($vr['Stock'] ?? '') !== '') {
            $var->set_manage_stock(true);
            $var->set_stock_quantity((int) $vr['Stock']);
            $var->set_stock_status('instock');
        } else {
            $var->set_stock_status('instock');
        }

        // Match attribute keys against parent product (`pa_*` or custom)
        $parent_prod = wc_get_product($parent_id);
        $parent_attrs = $parent_prod ? $parent_prod->get_attributes() : [];
        $v_attrs = [];
        for ($n = 1; $n <= 2; $n++) {
            $an = trim((string) ($vr["Attribute {$n} name"] ?? ''));
            $av = trim((string) ($vr["Attribute {$n} value(s)"] ?? ''));
            if ($an === '') {
                continue;
            }
            $tax_key = 'pa_' . sanitize_title($an);
            $raw_key = sanitize_title($an);
            if (isset($parent_attrs[$tax_key])) {
                $v_attrs[$tax_key] = $av !== '' ? sanitize_title($av) : '';
            } else {
                $v_attrs[$raw_key] = $av;
            }
        }
        $var->set_attributes($v_attrs);

        if (!empty($vr['Images'])) {
            $aid = qv_d02_attach_local_image(basename(parse_url(trim($vr['Images']), PHP_URL_PATH)), $images_dir, $img_cache);
            if ($aid > 0) {
                $var->set_image_id($aid);
            }
        }

        $vid = $var->save();
        if ($vid > 0) {
            $created_variations++;
        }
        if ($parent_prod) {
            WC_Product_Variable::sync($parent_id);
        }
    }

    // Configure Storefront primary + handheld navigation menu cleanly
    $menu_name = 'Primary Store Navigation';
    $menu_obj = wp_get_nav_menu_object($menu_name);
    $menu_id = $menu_obj ? (int) $menu_obj->term_id : (int) wp_create_nav_menu($menu_name);
    $existing_items = wp_get_nav_menu_items($menu_id);
    if (empty($existing_items)) {
        $nav_links = [
            ['Home', home_url('/')],
            ['Shop', home_url('/shop/')],
            ['Clothing', get_term_link($cat_cache['Clothing'], 'product_cat')],
            ['Size Guide', home_url('/size-guide-and-care/')],
            ['Shipping & FAQ', home_url('/shipping-and-returns/')],
            ['Cart', home_url('/cart/')],
            ['Contact', home_url('/contact/')],
        ];
        foreach ($nav_links as [$label, $url]) {
            if (!is_wp_error($url)) {
                wp_update_nav_menu_item($menu_id, 0, [
                    'menu-item-title'  => $label,
                    'menu-item-url'    => $url,
                    'menu-item-status' => 'publish',
                    'menu-item-type'   => 'custom',
                ]);
            }
        }
        set_theme_mod('nav_menu_locations', [
            'primary'   => $menu_id,
            'secondary' => $menu_id,
            'handheld'  => $menu_id,
        ]);
    }

    // Configure Storefront sidebar layered-nav & price-filter widgets for faceted navigation
    update_option('widget_woocommerce_product_categories', [
        2 => ['title' => 'Product Categories', 'orderby' => 'name', 'dropdown' => 0, 'count' => 1, 'hierarchical' => 1, 'show_children_only' => 0, 'hide_empty' => 1],
        '_multiwidget' => 1,
    ]);
    update_option('widget_woocommerce_price_filter', [
        2 => ['title' => 'Filter by Price'],
        '_multiwidget' => 1,
    ]);
    update_option('widget_woocommerce_layered_nav', [
        2 => ['title' => 'Filter by Color', 'attribute' => 'color', 'display_type' => 'list', 'query_type' => 'and'],
        3 => ['title' => 'Filter by Size', 'attribute' => 'size', 'display_type' => 'list', 'query_type' => 'and'],
        '_multiwidget' => 1,
    ]);
    update_option('sidebars_widgets', [
        'wp_inactive_widgets' => [],
        'sidebar-1' => [
            'woocommerce_product_categories-2',
            'woocommerce_price_filter-2',
            'woocommerce_layered_nav-2',
            'woocommerce_layered_nav-3',
        ],
        'footer-1' => [],
        'footer-2' => [],
        'footer-3' => [],
        'footer-4' => [],
        'array_version' => 3,
    ]);

    if (function_exists('wc_update_product_lookup_tables')) {
        wc_update_product_lookup_tables();
    }
    delete_transient('wc_term_counts');
    $wp_rewrite->flush_rules(true);

    $total_parents = (int) wp_count_posts('product')->publish;
    $total_vars = (int) wp_count_posts('product_variation')->publish;
    $cats = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);

    return [
        'ok'                 => empty($errors),
        'errors'             => $errors,
        'createdParents'     => $created_parents,
        'createdVariations'  => $created_variations,
        'totalProducts'      => $total_parents,
        'totalVariations'    => $total_vars,
        'totalPages'         => (int) wp_count_posts('page')->publish,
        'totalCategories'    => is_array($cats) ? count($cats) : 0,
        'attachmentsCreated' => count($img_cache),
        'hposEnabled'        => get_option('woocommerce_custom_orders_table_enabled'),
        'pageIds'            => $page_ids,
    ];
}
