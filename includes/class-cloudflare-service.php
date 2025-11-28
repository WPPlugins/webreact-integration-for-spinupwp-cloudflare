<?php

/**
 * Service layer for Cloudflare API integration.
 *
 * Handles connection checks and cache purging for a given zone.
 *
 * @see https://api.cloudflare.com/
 */
final class SpinupwpCf_Cloudflare_Service
{
    /**
     * DTO with Cloudflare credentials and settings.
     *
     * @var SpinupwpCf_Settings_DTO
     */
    private SpinupwpCf_Settings_DTO $settings;

    /**
     * SpinupwpCf_Cloudflare_Service constructor.
     *
     * @param SpinupwpCf_Settings_DTO $settings
     */
    public function __construct(SpinupwpCf_Settings_DTO $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Check if all required credentials are present.
     *
     * @return bool
     */
    public function is_connected(): bool
    {
        return $this->settings->email && $this->settings->zone_id && $this->settings->api_key;
    }

    /**
     * Purge the entire Cloudflare zone cache.
     *
     * @return bool
     */
    public function purge_zone(): bool
    {
        return $this->purge(['purge_everything' => true]);
    }

    /**
     * Purge specific URLs from Cloudflare cache.
     *
     * @param string[] $urls
     * @return bool
     */
    public function purge_urls(array $urls): bool
    {
        if (empty($urls)) {
            return false;
        }
        return $this->purge(['files' => array_values($urls)]);
    }

    /**
     * Send a purge request to Cloudflare.
     *
     * @param array $body
     * @return bool
     */
    private function purge(array $body): bool
    {
        if (!$this->is_connected()) {
            return false;
        }

        $endpoint = "https://api.cloudflare.com/client/v4/zones/{$this->settings->zone_id}/purge_cache";
        $args = [
            'headers' => [
                'X-Auth-Email' => sanitize_email($this->settings->email),
                'X-Auth-Key'   => sanitize_text_field($this->settings->api_key),
                'Content-Type' => 'application/json',
            ],
            'body'      => wp_json_encode($body),
            'timeout'   => 10,
            'sslverify' => true,
        ];

        $response = wp_remote_post($endpoint, $args);

        return is_array($response)
               && !is_wp_error($response)
               && isset($response['response']['code'])
               && $response['response']['code'] === 200;
    }
}
