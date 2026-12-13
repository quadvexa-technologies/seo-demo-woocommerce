<?php
/**
 * Plugin Name: Quadvexa DEMO-02 WooCommerce Helper (Clean Provision)
 * Description: Provides safe local offline support form persistence for the VexaCraft simulated WooCommerce store. Zero external emails or remote calls.
 * Version: 1.0.0
 * Author: Quadvexa
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;

/**
 * WordPress SQLite compatibility bridge (non-invasive, zero core edits):
 * WooCommerce ReserveStock::reserve_stock_for_product() relies on MySQL-only
 * `FROM DUAL`, `FOR UPDATE`, `LOCK IN SHARE MODE`, and `ON DUPLICATE KEY UPDATE`.
 * Disabling temporary pending hold locks via WooCommerce's documented filter preserves
 * checkout, HPOS order creation, and confirmed wc_reduce_stock_levels() cleanly.
 */
add_filter('woocommerce_order_hold_stock_minutes', '__return_zero', 10);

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
            if (!is_array($log)) {
                $log = [];
            }
            $log[] = [
                'time'  => gmdate('c'),
                'name'  => $name,
                'email' => $email,
                'topic' => $topic,
                'msg'   => $msg,
            ];
            update_option('vexacraft_support_messages', array_slice($log, -50), false);
            $notice = '<div class="woocommerce-message" role="status">Demo inquiry recorded locally in WordPress SQLite (zero external email sent). Reference #' . count($log) . '.</div>';
        } else {
            $notice = '<div class="woocommerce-error" role="alert">Please enter a valid name, email address, and message.</div>';
        }
    }
    ob_start();
    echo $notice;
    ?>
    <form class="vexacraft-support-form" method="post" action="" style="max-width:560px;padding:16px;border:1px solid #d1d5db;background:#ffffff;">
        <?php wp_nonce_field('qv_support_action', 'qv_support_nonce'); ?>
        <p><label for="qv_name">Full Name *</label><br><input id="qv_name" name="qv_name" type="text" required style="width:100%;"></p>
        <p><label for="qv_email">Demo Email Address *</label><br><input id="qv_email" name="qv_email" type="email" required style="width:100%;"></p>
        <p><label for="qv_topic">Topic</label><br><select id="qv_topic" name="qv_topic" style="width:100%;"><option value="sizing">Sizing &amp; Fit</option><option value="order">Simulated Order Question</option><option value="returns">Simulated Returns Policy</option></select></p>
        <p><label for="qv_message">Message *</label><br><textarea id="qv_message" name="qv_message" rows="4" required style="width:100%;"></textarea></p>
        <p><button type="submit" name="qv_support_submit" value="1" class="button alt">Send Local Demo Inquiry</button></p>
    </form>
    <?php
    return ob_get_clean();
});
