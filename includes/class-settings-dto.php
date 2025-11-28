<?php

/**
 * Data Transfer Object for SpinupWP Cloudflare settings.
 *
 * @psalm-immutable
 */
final class SpinupwpCf_Settings_DTO
{
    /** @var string */
    public string $email;
    /** @var string */
    public string $zone_id;
    /** @var string */
    public string $api_key;
    /** @var bool */
    public bool $purge_enabled;

    /**
     * @param string $email
     * @param string $zone_id
     * @param string $api_key
     * @param bool   $purge_enabled
     */
    public function __construct($email, $zone_id, $api_key, $purge_enabled)
    {
        $this->email = (string) $email;
        $this->zone_id = (string) $zone_id;
        $this->api_key = (string) $api_key;
        $this->purge_enabled = (bool) $purge_enabled;
    }

    /**
     * Create DTO from WordPress options.
     *
     * @return self
     */
    public static function from_options()
    {
        return new self(
            get_option('spinupwp_cf_email', ''),
            get_option('spinupwp_cf_zone_id', ''),
            get_option('spinupwp_cf_api_key', ''),
            (bool) get_option('spinupwp_cf_purge_enabled', false)
        );
    }
}
