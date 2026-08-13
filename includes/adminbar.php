<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Determine whether the current request is rendering a block editor screen.
 *
 * As of WordPress 7.1 the toolbar is persistently displayed in the Post and
 * Site Editors. The purge link is a full page navigation, which would discard
 * unsaved changes, so the node is omitted on those screens.
 *
 * @return bool
 */
function spinupwp_cf_is_block_editor_screen(): bool
{
    // get_current_screen() only exists once the admin has been loaded, so this
    // is also the front end check.
    if (!function_exists('get_current_screen')) {
        return false;
    }

    $screen = get_current_screen();

    return $screen instanceof WP_Screen && $screen->is_block_editor();
}

/**
 * Add "Purge Cloudflare Cache" node to the admin bar if credentials are set.
 *
 * Runs after the SpinupWP plugin's own node (priority 100) so it can be nested
 * beneath it when present.
 *
 * @param WP_Admin_Bar $wp_admin_bar
 * @return void
 */
add_action('admin_bar_menu', function ($wp_admin_bar) {
    if (!current_user_can(spinupwp_cf_capability())) {
        return;
    }

    if (spinupwp_cf_is_block_editor_screen()) {
        return;
    }

    $service = new SpinupwpCf_Cloudflare_Service(SpinupwpCf_Settings_DTO::from_options());

    // Only a local credential check here — this runs on every page load.
    if (!$service->has_credentials()) {
        return;
    }

    // Core discards nodes whose parent is not registered, so only nest under
    // the SpinupWP menu when that plugin actually provided it.
    $parent = $wp_admin_bar->get_node('spinupwp') ? 'spinupwp' : false;

    $wp_admin_bar->add_node([
        'id'     => 'cloudflare-purge',
        'title'  => __('Purge Cloudflare Cache', 'webreact-integration-for-spinupwp-cloudflare'),
        'parent' => $parent,
        'href'   => wp_nonce_url(
            admin_url('admin-post.php?action=purge_cloudflare_cache'),
            'purge_cloudflare_cache'
        ),
    ]);
}, 101);

/**
 * Handle the admin-post action to purge the Cloudflare cache.
 *
 * @return void
 */
add_action('admin_post_purge_cloudflare_cache', function () {
    if (!current_user_can(spinupwp_cf_capability())) {
        wp_die(
            esc_html__('You do not have permission to purge the Cloudflare cache.', 'webreact-integration-for-spinupwp-cloudflare'),
            '',
            ['response' => 403]
        );
    }

    check_admin_referer('purge_cloudflare_cache');

    $service = new SpinupwpCf_Cloudflare_Service(SpinupwpCf_Settings_DTO::from_options());
    $result = $service->purge_zone();

    spinupwp_cf_store_notice_detail('purged', $result);

    $redirect = wp_get_referer();

    if (!$redirect) {
        $redirect = admin_url('options-general.php?page=' . SPINUPWP_CF_SETTINGS_SLUG);
    }

    wp_safe_redirect(
        add_query_arg('spinupwp_cf_purged', is_wp_error($result) ? 'failed' : 'success', $redirect)
    );
    exit;
});
