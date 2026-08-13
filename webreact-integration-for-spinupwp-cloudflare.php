<?php
/**
 * Plugin Name: Webreact integration for SpinupWP and Cloudflare
 * Description: Integrates SpinupWP with Cloudflare for cache purging.
 * Version: 1.2.0
 * Author: Webreact
 * Requires at least: 5.2
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: webreact-integration-for-spinupwp-cloudflare
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('SPINUPWP_CF_VERSION')) {
    define('SPINUPWP_CF_VERSION', '1.2.0');
}

if (!defined('SPINUPWP_CF_SETTINGS_SLUG')) {
    define('SPINUPWP_CF_SETTINGS_SLUG', 'webreact-integration-for-spinupwp-cloudflare');
}

require_once __DIR__ . '/includes/class-settings-dto.php';
require_once __DIR__ . '/includes/class-cloudflare-service.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/adminbar.php';
require_once __DIR__ . '/includes/hooks.php';
require_once __DIR__ . '/includes/site-health.php';

/**
 * Add a Settings shortcut to the plugin's row on the Plugins screen.
 *
 * @param string[] $links
 * @return string[]
 */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    if (!is_array($links)) {
        return $links;
    }

    array_unshift(
        $links,
        sprintf(
            '<a href="%1$s">%2$s</a>',
            esc_url(admin_url('options-general.php?page=' . SPINUPWP_CF_SETTINGS_SLUG)),
            esc_html__('Settings', 'webreact-integration-for-spinupwp-cloudflare')
        )
    );

    return $links;
});
