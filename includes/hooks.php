<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Build the Cloudflare service when automatic purging is enabled.
 *
 * @return SpinupwpCf_Cloudflare_Service|null Null when purging is switched off.
 */
function spinupwp_cf_auto_purge_service(): ?SpinupwpCf_Cloudflare_Service
{
    $settings = SpinupwpCf_Settings_DTO::from_options();

    if (!$settings->purge_enabled) {
        return null;
    }

    return new SpinupwpCf_Cloudflare_Service($settings);
}

/**
 * Purge the entire Cloudflare zone cache when a SpinupWP site is purged.
 *
 * @param mixed $result
 * @return void
 */
add_action('spinupwp_site_purged', function ($result) {
    $service = spinupwp_cf_auto_purge_service();

    if (!$service) {
        return;
    }

    $service->purge_zone();
});

/**
 * Purge specific URLs from Cloudflare when a SpinupWP post is purged.
 *
 * @param object $post   The post object.
 * @param array  $result The purge result, may contain URLs.
 * @return void
 */
add_action('spinupwp_post_purged', function ($post, $result) {
    $service = spinupwp_cf_auto_purge_service();

    if (!$service) {
        return;
    }

    $urls = [];

    if (is_object($post) && isset($post->ID)) {
        $urls[] = get_permalink($post->ID);
    }

    if (is_array($result) && isset($result['urls']) && is_array($result['urls'])) {
        $urls = array_merge($urls, $result['urls']);
    }

    // purge_urls() filters empties and duplicates, and no-ops on an empty list.
    $service->purge_urls($urls);
}, 10, 2);

/**
 * Purge a single URL from Cloudflare when a SpinupWP URL is purged.
 *
 * @param string $url     The URL to purge.
 * @param bool   $deleted Whether the URL was deleted.
 * @return void
 */
add_action('spinupwp_url_purged', function ($url, $deleted) {
    $service = spinupwp_cf_auto_purge_service();

    if (!$service) {
        return;
    }

    $service->purge_urls([$url]);
}, 10, 2);
