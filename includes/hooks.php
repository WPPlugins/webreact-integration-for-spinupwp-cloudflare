<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Purge the entire Cloudflare zone cache when a SpinupWP site is purged.
 *
 * @param mixed $result
 * @return void
 */
add_action('spinupwp_site_purged', function ($result) {
    $settings = SpinupwpCf_Settings_DTO::from_options();
    if (!$settings->purge_enabled) {
        return;
    }
    $service = new SpinupwpCf_Cloudflare_Service($settings);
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
    $settings = SpinupwpCf_Settings_DTO::from_options();
    if (!$settings->purge_enabled) {
        return;
    }
    $service = new SpinupwpCf_Cloudflare_Service($settings);
    $urls = [];
    if (is_object($post) && isset($post->ID)) {
        $urls[] = get_permalink($post->ID);
    }
    if (isset($result['urls']) && is_array($result['urls'])) {
        $urls = array_merge($urls, $result['urls']);
    }
    $urls = array_filter(array_unique($urls));
    if ($urls) {
        $service->purge_urls($urls);
    }
}, 10, 2);

/**
 * Purge a single URL from Cloudflare when a SpinupWP URL is purged.
 *
 * @param string $url     The URL to purge.
 * @param bool   $deleted Whether the URL was deleted.
 * @return void
 */
add_action('spinupwp_url_purged', function ($url, $deleted) {
    $settings = SpinupwpCf_Settings_DTO::from_options();
    if (!$settings->purge_enabled) {
        return;
    }
    $service = new SpinupwpCf_Cloudflare_Service($settings);
    if ($url) {
        $service->purge_urls([$url]);
    }
}, 10, 2);
