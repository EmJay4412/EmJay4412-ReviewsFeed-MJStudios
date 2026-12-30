<?php
/**
 * Plugin Name:       Google Reviews Feed by MJ Studios
 * Plugin URI:        https://mjstudios.tech/
 * Description:       Show your Google reviews in a clean, accessible carousel, grid or list. Automatic daily, weekly or monthly updates, star filters, a shortcode and an Elementor widget. Fonts follow your theme automatically.
 * Version:           1.3.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            MJ Studios
 * Author URI:        https://mjstudios.tech/
 * Update URI:        https://github.com/EmJay4412/EmJay4412-ReviewsFeed-MJStudios
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mjs-reviews-feed-for-google
 *
 * @package MJS_Reviews_Feed
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MJGR_VERSION', '1.3.1');
define('MJGR_FILE', __FILE__);
define('MJGR_DIR', plugin_dir_path(__FILE__));
define('MJGR_URL', plugin_dir_url(__FILE__));

require_once MJGR_DIR . 'includes/class-mjgr-plugin.php';
require_once MJGR_DIR . 'includes/elementor-widget.php';
require_once MJGR_DIR . 'includes/class-mjgr-updater.php';

MJGR_Updater::boot();

add_action('elementor/widgets/register', 'mjgr_register_elementor_widget');

// Stop the scheduled fetch when the plugin is deactivated (settings and reviews are kept).
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('mjgr_daily_fetch');
});

// "Settings" link on the Plugins screen.
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=mjgr-google-reviews')) . '">' . esc_html__('Settings', 'mjs-reviews-feed-for-google') . '</a>');
    return $links;
});
