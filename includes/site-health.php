<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register a Site Health test reporting the Cloudflare integration status.
 *
 * @param array<string, array<string, mixed>> $tests
 * @return array<string, array<string, mixed>>
 */
add_filter('site_status_tests', function ($tests) {
    if (!is_array($tests)) {
        return $tests;
    }

    $tests['direct']['spinupwp_cf_cloudflare'] = [
        'label' => __('Cloudflare cache purging', 'webreact-integration-for-spinupwp-cloudflare'),
        'test'  => 'spinupwp_cf_site_health_test',
    ];

    return $tests;
});

/**
 * Run the Cloudflare integration Site Health test.
 *
 * Uses the cached verification result, so this adds no API request of its own
 * beyond the usual refresh interval.
 *
 * @return array<string, mixed>
 */
function spinupwp_cf_site_health_test(): array
{
    $settings = SpinupwpCf_Settings_DTO::from_options();
    $service = new SpinupwpCf_Cloudflare_Service($settings);

    $result = [
        'label'       => __('Cloudflare cache purging is working', 'webreact-integration-for-spinupwp-cloudflare'),
        'status'      => 'good',
        'badge'       => [
            'label' => __('Performance', 'webreact-integration-for-spinupwp-cloudflare'),
            'color' => 'blue',
        ],
        'description' => '<p>' . esc_html__('WordPress can reach the Cloudflare API and automatic cache purging is enabled.', 'webreact-integration-for-spinupwp-cloudflare') . '</p>',
        'actions'     => sprintf(
            '<p><a href="%1$s">%2$s</a></p>',
            esc_url(admin_url('options-general.php?page=' . SPINUPWP_CF_SETTINGS_SLUG)),
            esc_html__('Review Cloudflare settings', 'webreact-integration-for-spinupwp-cloudflare')
        ),
        'test'        => 'spinupwp_cf_cloudflare',
    ];

    if (!$service->has_credentials()) {
        $result['status'] = 'recommended';
        $result['label'] = __('Cloudflare credentials are incomplete', 'webreact-integration-for-spinupwp-cloudflare');
        $result['description'] = '<p>' . esc_html__('Cache purging is inactive because the Cloudflare zone ID or credentials have not been filled in.', 'webreact-integration-for-spinupwp-cloudflare') . '</p>';

        return $result;
    }

    $verified = $service->verify_credentials();

    if (is_wp_error($verified)) {
        $result['status'] = 'recommended';
        $result['label'] = __('Cloudflare rejected the stored credentials', 'webreact-integration-for-spinupwp-cloudflare');
        $result['description'] = '<p>' . sprintf(
            /* translators: %s: error message returned by the Cloudflare API. */
            esc_html__('Cache purges will fail silently until this is resolved. Cloudflare reported: %s', 'webreact-integration-for-spinupwp-cloudflare'),
            '<em>' . esc_html($verified->get_error_message()) . '</em>'
        ) . '</p>';

        return $result;
    }

    if (!$settings->purge_enabled) {
        $result['status'] = 'recommended';
        $result['label'] = __('Automatic Cloudflare purging is disabled', 'webreact-integration-for-spinupwp-cloudflare');
        $result['description'] = '<p>' . esc_html__('The Cloudflare API connection works, but automatic purging is switched off, so SpinupWP purges will not reach Cloudflare.', 'webreact-integration-for-spinupwp-cloudflare') . '</p>';

        return $result;
    }

    return $result;
}
