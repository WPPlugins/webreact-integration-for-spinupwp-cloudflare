<?php
/**
 * Uninstall script for SpinupWP Cloudflare.
 *
 * Removes all plugin settings from the database.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('spinupwp_cf_email');
delete_option('spinupwp_cf_zone_id');
delete_option('spinupwp_cf_api_key');
delete_option('spinupwp_cf_purge_enabled');
