<?php

/**
 * Service layer for Cloudflare API integration.
 *
 * Handles credential checks and cache purging for a given zone.
 *
 * @see https://developers.cloudflare.com/api/
 */

if (!defined('ABSPATH')) {
    exit;
}

final class SpinupwpCf_Cloudflare_Service
{
    /**
     * Base URL for the Cloudflare API.
     *
     * @var string
     */
    private const API_BASE = 'https://api.cloudflare.com/client/v4/';

    /**
     * Transient holding the cached result of the last credential verification.
     *
     * Kept in sync with the name deleted by uninstall.php.
     *
     * @var string
     */
    private const VERIFY_TRANSIENT = 'spinupwp_cf_verified';

    /**
     * How long a successful verification stays cached, in seconds.
     *
     * @var int
     */
    private const VERIFY_TTL_VALID = 12 * HOUR_IN_SECONDS;

    /**
     * How long a failed verification stays cached, in seconds.
     *
     * Deliberately short so corrected credentials take effect quickly.
     *
     * @var int
     */
    private const VERIFY_TTL_INVALID = 5 * MINUTE_IN_SECONDS;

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
     * Check whether every credential required by the active auth type is present.
     *
     * This makes no network request, so it is safe to call on every page load.
     *
     * @return bool
     */
    public function has_credentials(): bool
    {
        if (!$this->settings->zone_id) {
            return false;
        }

        if ($this->settings->auth_type === 'token') {
            return (bool) $this->settings->api_token;
        }

        return (bool) ($this->settings->email && $this->settings->api_key);
    }

    /**
     * Verify the stored credentials against the Cloudflare API.
     *
     * The result is cached alongside a hash of the credentials it was produced
     * from, so changing any credential invalidates the cache on its own.
     *
     * @param bool $force Bypass the cached result and re-check.
     * @return true|WP_Error True when the credentials are valid.
     */
    public function verify_credentials(bool $force = false)
    {
        if (!$this->has_credentials()) {
            return new WP_Error(
                'spinupwp_cf_missing_credentials',
                __('Cloudflare credentials are incomplete.', 'webreact-integration-for-spinupwp-cloudflare')
            );
        }

        if (!$force) {
            $cached = get_transient(self::VERIFY_TRANSIENT);

            if (
                is_array($cached)
                && isset($cached['fingerprint'], $cached['valid'])
                && hash_equals((string) $cached['fingerprint'], $this->fingerprint())
            ) {
                if ($cached['valid']) {
                    return true;
                }

                return new WP_Error(
                    'spinupwp_cf_invalid_credentials',
                    (string) ($cached['message'] ?? __('The Cloudflare credentials were rejected.', 'webreact-integration-for-spinupwp-cloudflare'))
                );
            }
        }

        $result = $this->settings->auth_type === 'token'
            ? $this->verify_token()
            : $this->verify_key();

        $failed = is_wp_error($result);

        set_transient(
            self::VERIFY_TRANSIENT,
            [
                'fingerprint' => $this->fingerprint(),
                'valid'       => !$failed,
                'message'     => $failed ? $result->get_error_message() : '',
            ],
            $failed ? self::VERIFY_TTL_INVALID : self::VERIFY_TTL_VALID
        );

        return $result;
    }

    /**
     * Purge the entire Cloudflare zone cache.
     *
     * @return true|WP_Error
     */
    public function purge_zone()
    {
        return $this->purge(['purge_everything' => true]);
    }

    /**
     * Purge specific URLs from the Cloudflare cache.
     *
     * @param string[] $urls
     * @return true|WP_Error
     */
    public function purge_urls(array $urls)
    {
        $urls = array_values(array_filter(array_unique($urls)));

        if (!$urls) {
            return new WP_Error(
                'spinupwp_cf_no_urls',
                __('No URLs were supplied to purge.', 'webreact-integration-for-spinupwp-cloudflare')
            );
        }

        return $this->purge(['files' => $urls]);
    }

    /**
     * Discard the cached credential verification result.
     *
     * @return void
     */
    public static function flush_verification_cache(): void
    {
        delete_transient(self::VERIFY_TRANSIENT);
    }

    /**
     * Verify an API token via Cloudflare's token verification endpoint.
     *
     * Tokens scoped to cache purging alone cannot read zone details, so this
     * uses the token endpoint rather than a zone lookup.
     *
     * User-owned tokens verify at `user/tokens/verify`. Account-owned tokens
     * are rejected there and only verify at
     * `accounts/{account_id}/tokens/verify`. Each endpoint rejects the other
     * kind, so the endpoint is chosen per token rather than by whether an
     * account ID happens to be set:
     *
     * - `cfat_` tokens are account-owned: the account endpoint when an
     *   account ID is set, otherwise a message asking for one.
     * - Other tokens try the user endpoint first. Account tokens created
     *   before Cloudflare introduced the `cfat_` prefix carry no prefix, so
     *   when that fails and an account ID is set, the account endpoint is
     *   tried as well.
     *
     * @return true|WP_Error
     */
    private function verify_token()
    {
        $has_account   = $this->settings->account_id !== '';
        $account_token = strpos($this->settings->api_token, 'cfat_') === 0;

        if ($account_token && $has_account) {
            $response = $this->request('GET', $this->account_verify_path());
        } else {
            $response = $this->request('GET', 'user/tokens/verify');

            if (is_wp_error($response) && $this->is_account_token_rejection($response)) {
                return new WP_Error(
                    'spinupwp_cf_account_id_required',
                    __('This is an account-owned API token, which Cloudflare can only verify together with the account it belongs to. Enter the Cloudflare account ID in the settings. Cache purging itself is not affected.', 'webreact-integration-for-spinupwp-cloudflare')
                );
            }

            if (is_wp_error($response) && $has_account) {
                $account_response = $this->request('GET', $this->account_verify_path());

                // Keep the user endpoint's error if both fail: for an
                // unprefixed token that is the more likely explanation.
                if (!is_wp_error($account_response)) {
                    $response = $account_response;
                }
            }
        }

        if (is_wp_error($response)) {
            return $response;
        }

        $status = isset($response['result']['status']) ? (string) $response['result']['status'] : 'active';

        if ($status !== 'active') {
            return new WP_Error(
                'spinupwp_cf_token_inactive',
                sprintf(
                    /* translators: %s: Cloudflare token status, for example "expired". */
                    __('The Cloudflare API token is not active (status: %s).', 'webreact-integration-for-spinupwp-cloudflare'),
                    $status
                )
            );
        }

        return true;
    }

    /**
     * Path of the account-owned token verification endpoint.
     *
     * @return string
     */
    private function account_verify_path(): string
    {
        return 'accounts/' . rawurlencode($this->settings->account_id) . '/tokens/verify';
    }

    /**
     * Whether a failed user token check means an account-owned token was used.
     *
     * Cloudflare answers `user/tokens/verify` for an account-owned token with
     * error 1000 ("Invalid API Token"), the same error a wrong token gets, so
     * the `cfat_` prefix is what tells the two apart.
     *
     * @param WP_Error $error
     * @return bool
     */
    private function is_account_token_rejection(WP_Error $error): bool
    {
        $data = $error->get_error_data();

        return is_array($data)
            && isset($data['cf_code'])
            && (int) $data['cf_code'] === 1000
            && strpos($this->settings->api_token, 'cfat_') === 0;
    }

    /**
     * Verify a legacy email and global API key pair by reading the zone.
     *
     * @return true|WP_Error
     */
    private function verify_key()
    {
        $response = $this->request('GET', 'zones/' . rawurlencode($this->settings->zone_id));

        return is_wp_error($response) ? $response : true;
    }

    /**
     * Send a purge request to Cloudflare.
     *
     * @param array<string, mixed> $body
     * @return true|WP_Error
     */
    private function purge(array $body)
    {
        if (!$this->has_credentials()) {
            return new WP_Error(
                'spinupwp_cf_missing_credentials',
                __('Cloudflare credentials are incomplete.', 'webreact-integration-for-spinupwp-cloudflare')
            );
        }

        $response = $this->request(
            'POST',
            'zones/' . rawurlencode($this->settings->zone_id) . '/purge_cache',
            $body
        );

        return is_wp_error($response) ? $response : true;
    }

    /**
     * Perform a request against the Cloudflare API and interpret the response.
     *
     * Cloudflare can answer with HTTP 200 and a falsy `success` flag, so the
     * decoded body is what decides whether the call actually worked.
     *
     * @param string                    $method HTTP method.
     * @param string                    $path   Path relative to the API base.
     * @param array<string, mixed>|null $body   Optional body, sent as JSON.
     * @return array<string, mixed>|WP_Error Decoded response body on success.
     */
    private function request(string $method, string $path, ?array $body = null)
    {
        $args = [
            'method'    => $method,
            'headers'   => $this->headers(),
            'timeout'   => 10,
            'sslverify' => true,
        ];

        if ($body !== null) {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request(self::API_BASE . $path, $args);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if (is_array($data) && !empty($data['success'])) {
            return $data;
        }

        return new WP_Error(
            'spinupwp_cf_api_error',
            $this->error_message($data, $code),
            [
                'status'  => $code,
                'cf_code' => $this->error_code($data),
            ]
        );
    }

    /**
     * Build the request headers for the active auth type.
     *
     * Values are passed through the sanitizers again on the way out to keep
     * newlines out of headers even if an option was written programmatically.
     *
     * @return array<string, string>
     */
    private function headers(): array
    {
        $headers = ['Content-Type' => 'application/json'];

        if ($this->settings->auth_type === 'token') {
            $headers['Authorization'] = 'Bearer ' . sanitize_text_field($this->settings->api_token);

            return $headers;
        }

        $headers['X-Auth-Email'] = sanitize_email($this->settings->email);
        $headers['X-Auth-Key']   = sanitize_text_field($this->settings->api_key);

        return $headers;
    }

    /**
     * Extract a readable message from a Cloudflare error response.
     *
     * @param mixed $data Decoded response body.
     * @param int   $code HTTP status code.
     * @return string
     */
    private function error_message($data, int $code): string
    {
        if (is_array($data) && !empty($data['errors']) && is_array($data['errors'])) {
            $errors = $data['errors'];
            $first  = reset($errors);

            if (is_array($first) && !empty($first['message'])) {
                return (string) $first['message'];
            }
        }

        return sprintf(
            /* translators: %d: HTTP status code returned by the Cloudflare API. */
            __('Cloudflare returned an unexpected response (HTTP %d).', 'webreact-integration-for-spinupwp-cloudflare'),
            $code
        );
    }

    /**
     * Extract the first Cloudflare error code from an error response.
     *
     * @param mixed $data Decoded response body.
     * @return int|null
     */
    private function error_code($data): ?int
    {
        if (is_array($data) && !empty($data['errors']) && is_array($data['errors'])) {
            $errors = $data['errors'];
            $first  = reset($errors);

            if (is_array($first) && isset($first['code']) && is_numeric($first['code'])) {
                return (int) $first['code'];
            }
        }

        return null;
    }

    /**
     * Hash the current credentials so cached results can be tied to them.
     *
     * @return string
     */
    private function fingerprint(): string
    {
        return wp_hash(
            implode('|', [
                $this->settings->auth_type,
                $this->settings->zone_id,
                $this->settings->email,
                $this->settings->api_key,
                $this->settings->api_token,
                $this->settings->account_id,
            ])
        );
    }
}
