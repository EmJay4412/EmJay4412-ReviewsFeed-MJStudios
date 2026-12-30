<?php
/**
 * Removes everything the plugin stored when it is deleted from the Plugins screen.
 *
 * @package MJS_Reviews_Feed
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

foreach (['mjgr_settings', 'mjgr_api_key', 'mjgr_serpapi_key', 'mjgr_reviews', 'mjgr_summary', 'mjgr_log'] as $mjgr_option) {
    delete_option($mjgr_option);
}
delete_transient('mjgr_fetch_lock');
wp_clear_scheduled_hook('mjgr_daily_fetch');
