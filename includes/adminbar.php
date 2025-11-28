<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Add "Purge Cloudflare Cache" node to the admin bar if credentials are set.
 *
 * @param WP_Admin_Bar $wp_admin_bar
 * @return void
 */
add_action('admin_bar_menu', function ($wp_admin_bar) {
    $settings = SpinupwpCf_Settings_DTO::from_options();
    $service = new SpinupwpCf_Cloudflare_Service($settings);
    if ($service->is_connected()) {
        $wp_admin_bar->add_node([
            'id'    => 'cloudflare-purge',
            'title' => __('Purge Cloudflare Cache', 'webreact-integration-for-spinupwp-cloudflare'),
            'parent'=> 'spinupwp',
            'href'  => wp_nonce_url(admin_url('admin-post.php?action=purge_cloudflare_cache'), 'purge_cloudflare_cache'),
        ]);
    }
}, 100);

/**
 * Handle the admin-post action to purge the Cloudflare cache.
 *
 * @return void
 */
add_action('admin_post_purge_cloudflare_cache', function () {
    if (!check_admin_referer('purge_cloudflare_cache', '_wpnonce', false)) {
        wp_die(esc_html_e('Security check failed. Please refresh and try again.', 'webreact-integration-for-spinupwp-cloudflare'));
    }
    $settings = SpinupwpCf_Settings_DTO::from_options();
    $service = new SpinupwpCf_Cloudflare_Service($settings);
    $service->purge_zone();
    wp_safe_redirect(wp_get_referer());
    exit;
});
