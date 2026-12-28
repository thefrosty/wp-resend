<?php

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// No autoloader here: these are the values of Settings' SECTION, SETTING_API_KEY and SETTING_WEBHOOK_SECRET, and
// Quota's OPTION.
$delete_settings = static function (): void {
    if (function_exists('wp_delete_secret')) {
        wp_delete_secret('wp_resend_settings/api_key');
        wp_delete_secret('wp_resend_settings/webhook_secret');
    }
    delete_option('wp_resend_quota');
    delete_option('wp_resend_settings');
};

if (!is_multisite()) {
    $delete_settings();

    return;
}

foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site_id) {
    switch_to_blog($site_id);
    $delete_settings();
    restore_current_blog();
}
