<?php
/**
 * Update check: shows new versions of this plugin on the normal Plugins and Updates screens.
 *
 * WordPress asks for updates about twice a day. For this plugin it calls the filter below
 * (because of the "Update URI" header), which reads one small public file on GitHub.
 * Nothing about the website is sent.
 *
 * @package MJS_Reviews_Feed
 */

if (!defined('ABSPATH')) {
    exit;
}

final class MJGR_Updater {

    const BASE  = 'https://raw.githubusercontent.com/EmJay4412/EmJay4412-ReviewsFeed-MJStudios/main/releases/';
    const HOME  = 'https://github.com/EmJay4412/EmJay4412-ReviewsFeed-MJStudios';
    const CACHE = 'mjgr_update_info';
    const SLUG  = 'mjs-reviews-feed-for-google';

    public static function boot() {
        add_filter('update_plugins_github.com', [__CLASS__, 'check'], 10, 3);
        add_filter('plugins_api', [__CLASS__, 'details'], 10, 3);
        add_action('upgrader_process_complete', [__CLASS__, 'forget']);
    }

    public static function forget() {
        delete_site_transient(self::CACHE);
    }

    /** The published version file, or an empty array. Failures are remembered for 15 minutes. */
    private static function info() {
        $info = get_site_transient(self::CACHE);
        // "Check again" on the Updates screen looks at once.
        if (is_array($info) && empty($_GET['force-check'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only skips a cache.
            return $info;
        }
        $res  = wp_remote_get(self::BASE . 'update.json', ['timeout' => 8]);
        $data = is_wp_error($res) || 200 !== wp_remote_retrieve_response_code($res) ? null : json_decode(wp_remote_retrieve_body($res), true);
        $info = [];
        if (is_array($data) && isset($data['version'], $data['package']) && is_string($data['version']) && is_string($data['package'])
            && preg_match('/^\d+\.\d+\.\d+$/', $data['version']) && 0 === strpos($data['package'], self::BASE)) {
            $info = $data;
        }
        set_site_transient(self::CACHE, $info, $info ? 6 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS);
        return $info;
    }

    public static function check($update, $plugin_data, $plugin_file) {
        if (plugin_basename(MJGR_FILE) !== $plugin_file) {
            return $update;
        }
        $info = self::info();
        if (!$info) {
            return $update;
        }
        return [
            'id'           => self::HOME,
            'slug'         => self::SLUG,
            'version'      => $info['version'],
            'url'          => self::HOME,
            'package'      => $info['package'],
            'tested'       => (string) ($info['tested'] ?? ''),
            'requires_php' => (string) ($info['requires_php'] ?? ''),
        ];
    }

    /** "View details" window. */
    public static function details($result, $action, $args) {
        if ('plugin_information' !== $action || empty($args->slug) || self::SLUG !== $args->slug) {
            return $result;
        }
        $info = self::info();
        if (!$info) {
            return $result;
        }
        return (object) [
            'name'          => 'Google Reviews Feed by MJ Studios',
            'slug'          => self::SLUG,
            'version'       => $info['version'],
            'author'        => '<a href="https://mjstudios.tech/">MJ Studios</a>',
            'homepage'      => 'https://mjstudios.tech/',
            'requires'      => (string) ($info['requires'] ?? ''),
            'tested'        => (string) ($info['tested'] ?? ''),
            'requires_php'  => (string) ($info['requires_php'] ?? ''),
            'last_updated'  => (string) ($info['date'] ?? ''),
            'download_link' => $info['package'],
            'sections'      => ['changelog' => wp_kses_post((string) ($info['changelog'] ?? ''))],
        ];
    }
}
