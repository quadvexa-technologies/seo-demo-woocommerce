<?php
/**
 * Lock-free atomic full-page HTML cache drop-in for Quadvexa DEMO-02 WooCommerce.
 * Strictly Windows Nodefs safe (no flock / LOCK_EX), strictly bypasses query strings,
 * logged-in users, admin, WooCommerce AJAX/REST, Cart, Checkout, My Account, and
 * active cart/session cookies so personalized cart state never leaks across requests.
 */
defined('ABSPATH') || exit;

(function () {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    if (!empty($_GET)) {
        return;
    }
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $path = parse_url($uri, PHP_URL_PATH) ?: '/';

    // Bypass dynamic/transactional/admin/API routes and XML feeds completely (cache .txt /robots.txt & /llms.txt cleanly for fast Lighthouse fetchResource)
    if (preg_match('#\.xml$#i', $path)) {
        return;
    }
    $bypass_prefixes = ['/wp-admin', '/wp-login', '/wp-json', '/cart', '/checkout', '/my-account', '/feed'];
    foreach ($bypass_prefixes as $pfx) {
        if (stripos($path, $pfx) === 0) {
            return;
        }
    }
    if (isset($_SERVER['HTTP_COOKIE'])) {
        $cookies = $_SERVER['HTTP_COOKIE'];
        if (
            strpos($cookies, 'wordpress_logged_in_') !== false ||
            strpos($cookies, 'woocommerce_items_in_cart') !== false ||
            strpos($cookies, 'wp_woocommerce_session_') !== false ||
            strpos($cookies, 'comment_author_') !== false
        ) {
            return;
        }
    }

    $cache_dir = WP_CONTENT_DIR . '/cache/qv-html';
    if (!is_dir($cache_dir)) {
        @mkdir($cache_dir, 0775, true);
    }
    $key = md5(($path === '/' ? '/' : rtrim($path, '/') . '/'));
    $cache_file = $cache_dir . '/' . $key . '.html';
    $meta_file  = $cache_dir . '/' . $key . '.meta.json';
    $ttl = 300;

    if (file_exists($cache_file) && file_exists($meta_file) && (time() - filemtime($cache_file) < $ttl)) {
        $meta = @json_decode(@file_get_contents($meta_file), true);
        if (is_array($meta) && !empty($meta['ct']) && (int) ($meta['status'] ?? 200) === 200) {
            header('Content-Type: ' . $meta['ct']);
            header('X-QV-Cache: HIT');
            readfile($cache_file);
            exit;
        }
    }

    ob_start(function ($buffer) use ($cache_file, $meta_file, $path) {
        $code = http_response_code();
        if ($code === 200 && strlen($buffer) > 64 && strpos($buffer, 'Fatal error') === false) {
            $ct = 'text/html; charset=UTF-8';
            if ($path === '/robots.txt') {
                $ct = 'text/plain; charset=UTF-8';
            } elseif ($path === '/llms.txt') {
                $ct = 'text/markdown; charset=UTF-8';
            } else {
                foreach (headers_list() as $h) {
                    if (stripos($h, 'Content-Type:') === 0) {
                        $ct = trim(substr($h, 13));
                        break;
                    }
                }
            }
            $tmp_html = $cache_file . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
            $tmp_meta = $meta_file . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
            if (@file_put_contents($tmp_html, $buffer) !== false) {
                @rename($tmp_html, $cache_file);
            }
            if (@file_put_contents($tmp_meta, json_encode(['status' => 200, 'ct' => $ct, 'ts' => time()])) !== false) {
                @rename($tmp_meta, $meta_file);
            }
        }
        return $buffer;
    });
})();
