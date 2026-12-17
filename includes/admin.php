<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register plugin settings for Cloudflare integration.
 *
 * Note: spinupwp_cf_api_key stores tokens for backwards compatibility.
 * spinupwp_cf_api_key_legacy stores legacy API keys.
 *
 * @return void
 */
add_action('admin_init', function () {
    register_setting('spinupwp_cf', 'spinupwp_cf_email', ['sanitize_callback' => 'sanitize_email']);
    register_setting('spinupwp_cf', 'spinupwp_cf_zone_id', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('spinupwp_cf', 'spinupwp_cf_api_key', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('spinupwp_cf', 'spinupwp_cf_api_key_legacy', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('spinupwp_cf', 'spinupwp_cf_auth_type', [
        'sanitize_callback' => ['SpinupwpCf_Settings_DTO', 'normalize_auth_type'],
    ]);
    register_setting('spinupwp_cf', 'spinupwp_cf_purge_enabled', ['sanitize_callback' => 'rest_sanitize_boolean']);
    register_setting('spinupwp_cf', 'spinupwp_cf_account_id', [
        'sanitize_callback' => ['SpinupwpCf_Settings_DTO', 'normalize_account_id'],
    ]);
});

/**
 * Build a nonce-protected admin-post URL for a one-off action.
 *
 * The timestamp makes every link unique, so a browser can never replay a
 * stored redirect from an earlier click instead of running the action.
 *
 * @param string $action admin-post action, also used as the nonce action.
 * @return string
 */
function spinupwp_cf_action_url(string $action): string
{
    return wp_nonce_url(
        add_query_arg(
            [
                'action' => $action,
                't'      => time(),
            ],
            admin_url('admin-post.php')
        ),
        $action
    );
}

/**
 * Get the capability required to manage and purge the Cloudflare cache.
 *
 * @return string
 */
function spinupwp_cf_capability(): string
{
    /**
     * Filter the capability required to manage settings and purge the cache.
     *
     * @param string $capability Defaults to 'manage_options'.
     */
    return (string) apply_filters('spinupwp_cf_capability', 'manage_options');
}

/**
 * Build a list of human readable status lines describing the integration.
 *
 * @param SpinupwpCf_Settings_DTO         $settings
 * @param SpinupwpCf_Cloudflare_Service   $service
 * @return string[]
 */
function spinupwp_cf_status_messages(SpinupwpCf_Settings_DTO $settings, SpinupwpCf_Cloudflare_Service $service): array
{
    $status = [];

    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    if (!is_plugin_active('spinupwp/spinupwp.php')) {
        $status[] = __('SpinupWP plugin not active — automatic purging is unavailable.', 'webreact-integration-for-spinupwp-cloudflare');
    }

    if (!$service->has_credentials()) {
        $status[] = __('Cloudflare credentials are incomplete.', 'webreact-integration-for-spinupwp-cloudflare');
    } else {
        $verified = $service->verify_credentials();

        if (is_wp_error($verified)) {
            $status[] = sprintf(
                /* translators: %s: error message returned by the Cloudflare API. */
                __('Cloudflare connection failed: %s', 'webreact-integration-for-spinupwp-cloudflare'),
                $verified->get_error_message()
            );
        } else {
            $status[] = __('Cloudflare API connection established.', 'webreact-integration-for-spinupwp-cloudflare');
        }
    }

    if (!$settings->purge_enabled) {
        $status[] = __('Automatic purging is disabled.', 'webreact-integration-for-spinupwp-cloudflare');
    }

    return $status;
}

/**
 * Add the SpinupWP Cloudflare settings page to the admin menu.
 *
 * @return void
 */
add_action('admin_menu', function () {
    add_options_page(
        'SpinupWP Cloudflare',
        'SpinupWP Cloudflare',
        spinupwp_cf_capability(),
        SPINUPWP_CF_SETTINGS_SLUG,
        /**
         * Render the SpinupWP Cloudflare settings page.
         *
         * @return void
         */
        function () {
            $settings = SpinupwpCf_Settings_DTO::from_options();
            $service = new SpinupwpCf_Cloudflare_Service($settings);
            $status = spinupwp_cf_status_messages($settings, $service);
            ?>
            <div class="wrap">
                <h1><?php esc_html_e('SpinupWP Cloudflare Settings', 'webreact-integration-for-spinupwp-cloudflare'); ?></h1>
                <form method="post" action="options.php">
                    <?php settings_fields('spinupwp_cf'); ?>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Authentication Type', 'webreact-integration-for-spinupwp-cloudflare'); ?></th>
                            <td>
                                <select name="spinupwp_cf_auth_type">
                                    <option value="key" <?php selected($settings->auth_type, 'key'); ?>><?php esc_html_e('API Key (Email + API Key)', 'webreact-integration-for-spinupwp-cloudflare'); ?></option>
                                    <option value="token" <?php selected($settings->auth_type, 'token'); ?>><?php esc_html_e('API Token', 'webreact-integration-for-spinupwp-cloudflare'); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr id="cf-email-row" style="display: <?php echo $settings->auth_type === 'key' ? 'table-row' : 'none'; ?>;">
                            <th scope="row"><?php esc_html_e('Cloudflare Email', 'webreact-integration-for-spinupwp-cloudflare'); ?></th>
                            <td><input type="email" name="spinupwp_cf_email" value="<?php echo esc_attr($settings->email); ?>" class="regular-text"></td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Cloudflare Zone ID', 'webreact-integration-for-spinupwp-cloudflare'); ?></th>
                            <td><input type="text" name="spinupwp_cf_zone_id" value="<?php echo esc_attr($settings->zone_id); ?>" class="regular-text"></td>
                        </tr>
                        <tr id="cf-api-key-row" style="display: <?php echo $settings->auth_type === 'key' ? 'table-row' : 'none'; ?>;">
                            <th scope="row"><?php esc_html_e('Cloudflare API Key', 'webreact-integration-for-spinupwp-cloudflare'); ?></th>
                            <td><input type="password" name="spinupwp_cf_api_key_legacy" value="<?php echo esc_attr($settings->api_key); ?>" class="regular-text"></td>
                        </tr>
                        <tr id="cf-api-token-row" style="display: <?php echo $settings->auth_type === 'token' ? 'table-row' : 'none'; ?>;">
                            <th scope="row"><?php esc_html_e('Cloudflare API Token', 'webreact-integration-for-spinupwp-cloudflare'); ?></th>
                            <td><input type="password" name="spinupwp_cf_api_key" value="<?php echo esc_attr($settings->api_token); ?>" class="regular-text"></td>
                        </tr>
                        <tr id="cf-account-id-row" style="display: <?php echo $settings->auth_type === 'token' ? 'table-row' : 'none'; ?>;">
                            <th scope="row"><?php esc_html_e('Cloudflare Account ID', 'webreact-integration-for-spinupwp-cloudflare'); ?></th>
                            <td>
                                <input type="text" name="spinupwp_cf_account_id" value="<?php echo esc_attr($settings->account_id); ?>" class="regular-text">
                                <p class="description">
                                    <?php esc_html_e('Required for account-owned API tokens (they start with "cfat_"). Leave empty for tokens created under your user profile.', 'webreact-integration-for-spinupwp-cloudflare'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Purge Cloudflare', 'webreact-integration-for-spinupwp-cloudflare'); ?></th>
                            <td><input type="checkbox" name="spinupwp_cf_purge_enabled" value="1" <?php checked($settings->purge_enabled); ?>></td>
                        </tr>
                    </table>
                    <?php submit_button(); ?>
                </form>
                <h2><?php esc_html_e('Status', 'webreact-integration-for-spinupwp-cloudflare'); ?></h2>
                <ul>
                    <?php foreach ($status as $msg): ?>
                        <li><?php echo esc_html($msg); ?></li>
                    <?php endforeach; ?>
                </ul>
                <p>
                    <a class="button" href="<?php echo esc_url(spinupwp_cf_action_url('spinupwp_cf_test_connection')); ?>">
                        <?php esc_html_e('Test connection', 'webreact-integration-for-spinupwp-cloudflare'); ?>
                    </a>
                    <span class="description">
                        <?php esc_html_e('Re-checks your credentials with Cloudflare instead of using the cached result.', 'webreact-integration-for-spinupwp-cloudflare'); ?>
                    </span>
                </p>
            </div>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const authTypeSelect = document.querySelector('select[name="spinupwp_cf_auth_type"]');
                    const emailRow = document.getElementById('cf-email-row');
                    const apiKeyRow = document.getElementById('cf-api-key-row');
                    const apiTokenRow = document.getElementById('cf-api-token-row');
                    const accountIdRow = document.getElementById('cf-account-id-row');

                    function toggleAuthFields() {
                        const isKeyAuth = authTypeSelect.value === 'key';
                        emailRow.style.display = isKeyAuth ? 'table-row' : 'none';
                        apiKeyRow.style.display = isKeyAuth ? 'table-row' : 'none';
                        apiTokenRow.style.display = isKeyAuth ? 'none' : 'table-row';
                        accountIdRow.style.display = isKeyAuth ? 'none' : 'table-row';
                    }

                    authTypeSelect.addEventListener('change', toggleAuthFields);
                });
            </script>
            <?php
        }
    );
});

/**
 * Force a fresh credential check against Cloudflare and report the outcome.
 *
 * @return void
 */
add_action('admin_post_spinupwp_cf_test_connection', function () {
    if (!current_user_can(spinupwp_cf_capability())) {
        wp_die(
            esc_html__('You do not have permission to manage these settings.', 'webreact-integration-for-spinupwp-cloudflare'),
            '',
            ['response' => 403]
        );
    }

    check_admin_referer('spinupwp_cf_test_connection');

    $service = new SpinupwpCf_Cloudflare_Service(SpinupwpCf_Settings_DTO::from_options());
    $result = $service->verify_credentials(true);

    spinupwp_cf_store_notice_detail('tested', $result);

    wp_safe_redirect(
        add_query_arg(
            [
                'page'                => SPINUPWP_CF_SETTINGS_SLUG,
                'spinupwp_cf_tested'  => is_wp_error($result) ? 'failed' : 'success',
            ],
            admin_url('options-general.php')
        )
    );
    exit;
});

/**
 * Stash the error message for a redirect-and-notice round trip.
 *
 * Only failures need storing; success needs no further detail.
 *
 * @param string         $context Short context key, e.g. 'tested' or 'purged'.
 * @param true|WP_Error  $result
 * @return void
 */
function spinupwp_cf_store_notice_detail(string $context, $result): void
{
    $key = 'spinupwp_cf_' . $context . '_error_' . get_current_user_id();

    if (is_wp_error($result)) {
        set_transient($key, $result->get_error_message(), MINUTE_IN_SECONDS);

        return;
    }

    delete_transient($key);
}

/**
 * Render the result of a manual purge or connection test.
 *
 * @return void
 */
add_action('admin_notices', function () {
    if (!current_user_can(spinupwp_cf_capability())) {
        return;
    }

    $notices = [
        'purged' => [
            'success' => __('Cloudflare cache purged.', 'webreact-integration-for-spinupwp-cloudflare'),
            /* translators: %s: error message returned by the Cloudflare API. */
            'failed'  => __('Could not purge the Cloudflare cache: %s', 'webreact-integration-for-spinupwp-cloudflare'),
        ],
        'tested' => [
            'success' => __('Cloudflare credentials verified.', 'webreact-integration-for-spinupwp-cloudflare'),
            /* translators: %s: error message returned by the Cloudflare API. */
            'failed'  => __('Cloudflare connection failed: %s', 'webreact-integration-for-spinupwp-cloudflare'),
        ],
    ];

    foreach ($notices as $context => $templates) {
        $arg = 'spinupwp_cf_' . $context;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag; the action itself was nonce checked.
        $outcome = isset($_GET[$arg]) ? sanitize_key(wp_unslash($_GET[$arg])) : '';

        if (!isset($templates[$outcome])) {
            continue;
        }

        $key = 'spinupwp_cf_' . $context . '_error_' . get_current_user_id();
        $detail = (string) get_transient($key);
        delete_transient($key);

        if ($outcome === 'success') {
            $message = $templates['success'];
        } else {
            $message = sprintf(
                $templates['failed'],
                $detail !== '' ? $detail : __('the request did not complete', 'webreact-integration-for-spinupwp-cloudflare')
            );
        }

        printf(
            '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
            esc_attr($outcome === 'success' ? 'success' : 'error'),
            esc_html($message)
        );
    }
});
