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
delete_option('spinupwp_cf_api_key_legacy');
delete_option('spinupwp_cf_auth_type');
delete_option('spinupwp_cf_purge_enabled');
delete_option('spinupwp_cf_account_id');

// Matches SpinupwpCf_Cloudflare_Service::VERIFY_TRANSIENT; this file runs
// standalone, so the plugin's classes are not loaded here.
delete_transient('spinupwp_cf_verified');
