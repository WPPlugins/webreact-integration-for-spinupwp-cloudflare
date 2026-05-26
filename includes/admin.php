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
    register_setting('spinupwp_cf', 'spinupwp_cf_auth_type', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('spinupwp_cf', 'spinupwp_cf_purge_enabled', ['sanitize_callback' => 'rest_sanitize_boolean']);
});

/**
 * Add the SpinupWP Cloudflare settings page to the admin menu.
 *
 * @return void
 */
add_action('admin_menu', function () {
    add_options_page(
        'SpinupWP Cloudflare',
        'SpinupWP Cloudflare',
        'manage_options',
        'webreact-integration-for-spinupwp-cloudflare',
        /**
         * Render the SpinupWP Cloudflare settings page.
         *
         * @return void
         */
        function () {
            $settings = SpinupwpCf_Settings_DTO::from_options();
            $service = new SpinupwpCf_Cloudflare_Service($settings);

            $status = [];
            if (!is_plugin_active('spinupwp/spinupwp.php')) {
                $status[] = __('SpinupWP plugin not active', 'webreact-integration-for-spinupwp-cloudflare');
            } elseif (!$service->is_connected()) {
                $status[] = __('API credentials invalid', 'webreact-integration-for-spinupwp-cloudflare');
            } else {
                $status[] = __('API connection established', 'webreact-integration-for-spinupwp-cloudflare');
            }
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
            </div>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const authTypeSelect = document.querySelector('select[name="spinupwp_cf_auth_type"]');
                    const emailRow = document.getElementById('cf-email-row');
                    const apiKeyRow = document.getElementById('cf-api-key-row');
                    const apiTokenRow = document.getElementById('cf-api-token-row');

                    function toggleAuthFields() {
                        const isKeyAuth = authTypeSelect.value === 'key';
                        emailRow.style.display = isKeyAuth ? 'table-row' : 'none';
                        apiKeyRow.style.display = isKeyAuth ? 'table-row' : 'none';
                        apiTokenRow.style.display = isKeyAuth ? 'none' : 'table-row';
                    }

                    authTypeSelect.addEventListener('change', toggleAuthFields);
                });
            </script>
            <?php
        }
    );
});
