<?php

/**
 * Data Transfer Object for SpinupWP Cloudflare settings.
 *
 * @psalm-immutable
 */

if (!defined('ABSPATH')) {
    exit;
}

final class SpinupwpCf_Settings_DTO
{
    /** @var string */
    public string $zone_id;
    /** @var string */
    public string $email;
    /** @var string */
    public string $api_key; // Actual API key (legacy)
    /** @var string */
    public string $api_token; // API token (stored in spinupwp_cf_api_key for backwards compatibility)
    /** @var string */
    public string $auth_type; // 'key' or 'token'
    /** @var bool */
    public bool $purge_enabled;

    /**
     * @param string $zone_id
     * @param string $email
     * @param string $api_key
     * @param string $api_token
     * @param string $auth_type
     * @param bool   $purge_enabled
     */
    public function __construct($zone_id, $email, $api_key, $api_token, $auth_type, $purge_enabled)
    {
        $this->zone_id = (string) $zone_id;
        $this->email = (string) $email;
        $this->api_key = (string) $api_key;
        $this->api_token = (string) $api_token;
        $this->auth_type = self::normalize_auth_type($auth_type);
        $this->purge_enabled = (bool) $purge_enabled;
    }

    /**
     * Create DTO from WordPress options.
     *
     * Backwards compatibility: tokens are stored in spinupwp_cf_api_key field.
     * Legacy API keys are stored in spinupwp_cf_api_key_legacy.
     *
     * @return self
     */
    public static function from_options()
    {
        $auth_type = get_option('spinupwp_cf_auth_type', 'token');

        // For backwards compatibility, tokens are in spinupwp_cf_api_key
        $api_token = (string) get_option('spinupwp_cf_api_key', '');
        $api_key = (string) get_option('spinupwp_cf_api_key_legacy', '');

        return new self(
            get_option('spinupwp_cf_zone_id', ''),
            get_option('spinupwp_cf_email', ''),
            $api_key,
            $api_token,
            $auth_type,
            (bool) get_option('spinupwp_cf_purge_enabled', false)
        );
    }

    /**
     * Reduce an auth type to one of the two supported values.
     *
     * Anything other than the legacy key mode resolves to the recommended
     * token mode, so an empty or unexpected option can never leave the plugin
     * in a state where no credential fields apply.
     *
     * @param mixed $auth_type
     * @return string Either 'key' or 'token'.
     */
    public static function normalize_auth_type($auth_type): string
    {
        return $auth_type === 'key' ? 'key' : 'token';
    }
}
