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
    /** @var string */
    public string $account_id; // Cloudflare account ID, needed to verify account-owned tokens

    /**
     * @param string $zone_id
     * @param string $email
     * @param string $api_key
     * @param string $api_token
     * @param string $auth_type
     * @param bool   $purge_enabled
     * @param string $account_id
     */
    public function __construct($zone_id, $email, $api_key, $api_token, $auth_type, $purge_enabled, $account_id = '')
    {
        $this->zone_id = (string) $zone_id;
        $this->email = (string) $email;
        $this->api_key = (string) $api_key;
        $this->api_token = (string) $api_token;
        $this->auth_type = self::normalize_auth_type($auth_type);
        $this->purge_enabled = (bool) $purge_enabled;
        $this->account_id = self::normalize_account_id($account_id);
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
            (bool) get_option('spinupwp_cf_purge_enabled', false),
            get_option('spinupwp_cf_account_id', '')
        );
    }

    /**
     * Clean up a Cloudflare account ID.
     *
     * Account IDs are 32 hexadecimal characters. Surrounding whitespace is
     * trimmed and the value is lowercased; anything else is left for the
     * Cloudflare API to reject, so a typo shows up as an error instead of
     * silently disappearing.
     *
     * @param mixed $account_id
     * @return string
     */
    public static function normalize_account_id($account_id): string
    {
        return strtolower(trim(sanitize_text_field((string) $account_id)));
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
