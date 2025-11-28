<?php
/**
 * Plugin Name: Webreact integration for SpinupWP and Cloudflare
 * Description: Integrates SpinupWP with Cloudflare for cache purging.
 * Version: 1.0.0
 * Author: Webreact
 * License: GPL2
 * Text Domain: webreact-integration-for-spinupwp-cloudflare
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-settings-dto.php';
require_once __DIR__ . '/includes/class-cloudflare-service.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/adminbar.php';
require_once __DIR__ . '/includes/hooks.php';
