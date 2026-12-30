<?php
/**
 * Main plugin class: settings screen, scheduled fetching, storage and rendering.
 *
 * @package MJS_Reviews_Feed
 */

if (!defined('ABSPATH')) {
    exit;
}


if (!class_exists('MJGR_Google_Reviews')) {

final class MJGR_Google_Reviews {

    const SLUG      = 'mjgr-google-reviews';
    const CRON_HOOK = 'mjgr_daily_fetch';
    const OPT       = 'mjgr_settings';   // small settings array (autoloaded)
    const OPT_KEY   = 'mjgr_api_key';    // Google Places API key (not autoloaded)
    const OPT_SKEY  = 'mjgr_serpapi_key'; // SerpApi key (not autoloaded)
    const OPT_REV   = 'mjgr_reviews';    // stored reviews (not autoloaded)
    const OPT_SUM   = 'mjgr_summary';    // business rating summary (not autoloaded)
    const OPT_LOG   = 'mjgr_log';        // last fetch results (not autoloaded)
    const KEEP_DAYS = 30;                // Google caching limit
    const MAX_STORE = 300;

    private static $printed_assets = false;
    private static $instance_count = 0;

    /* ---------------------------------------------------------------- boot */

    public static function boot() {
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('admin_post_mjgr_save', [__CLASS__, 'handle_save']);
        add_action('admin_post_mjgr_fetch', [__CLASS__, 'handle_fetch']);
        add_action('admin_post_mjgr_toggle', [__CLASS__, 'handle_toggle']);
        add_action('admin_post_mjgr_import', [__CLASS__, 'handle_import']);
        add_action('admin_post_mjgr_clear', [__CLASS__, 'handle_clear']);
        add_action(self::CRON_HOOK, [__CLASS__, 'cron_fetch']);
        add_filter('cron_schedules', [__CLASS__, 'cron_schedules']);
        add_action('init', [__CLASS__, 'ensure_schedule']);
        add_action('template_redirect', [__CLASS__, 'maybe_preview'], 0);
        add_shortcode('mj_google_reviews', [__CLASS__, 'shortcode']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'register_assets'], 5);
        add_action('wp_enqueue_scripts', [__CLASS__, 'maybe_enqueue_early'], 20);
        add_action('admin_enqueue_scripts', [__CLASS__, 'admin_assets']);
    }

    /* ------------------------------------------------------------ settings */

    public static function defaults() {
        return [
            'place_input'   => '',
            'place_id'      => '',
            'place_name'    => '',
            'place_address' => '',
            'fetch_time'    => '06:00',
            'fetch_frequency' => 'daily', // daily, weekly or monthly
            'min_rating'    => 5,      // 5,4,3,2,1 = that and above, 0 = all
            'require_text'  => 1,
            'layout'        => 'carousel',
            'read_more'     => 'expand', // expand = open inside the card, modal = popup
            'limit'         => 12,
            'show_summary'  => 1,
            'show_button'   => 1,
            'accent'        => '',     // blank = use the site's primary colour
            'provider'      => 'serpapi',
            'backfilled'    => 0,
        ];
    }

    public static function settings() {
        $s = get_option(self::OPT, []);
        return wp_parse_args(is_array($s) ? $s : [], self::defaults());
    }

    private static function update_settings(array $new) {
        update_option(self::OPT, array_merge(self::settings(), $new), true);
    }

    private static function api_key() {
        return (string) get_option(self::OPT_KEY, '');
    }

    private static function serpapi_key() {
        return (string) get_option(self::OPT_SKEY, '');
    }

    /** Key for whichever review source is selected. */
    private static function active_key() {
        return self::settings()['provider'] === 'places' ? self::api_key() : self::serpapi_key();
    }

    /** Language for Google/SerpApi requests: follows the site language (first two letters), English as fallback. */
    private static function request_language() {
        $lang = strtolower(substr((string) get_locale(), 0, 2));
        return preg_match('/^[a-z]{2}$/', $lang) ? $lang : 'en';
    }

    private static function reviews() {
        $r = get_option(self::OPT_REV, []);
        return is_array($r) ? $r : [];
    }

    private static function save_reviews(array $reviews) {
        uasort($reviews, function ($a, $b) { return (int) $b['time'] <=> (int) $a['time']; });
        if (count($reviews) > self::MAX_STORE) {
            $reviews = array_slice($reviews, 0, self::MAX_STORE, true);
        }
        update_option(self::OPT_REV, $reviews, false);
    }

    private static function log($ok, $message) {
        $log = get_option(self::OPT_LOG, []);
        $log = is_array($log) ? $log : [];
        array_unshift($log, ['time' => time(), 'ok' => (bool) $ok, 'msg' => (string) $message]);
        update_option(self::OPT_LOG, array_slice($log, 0, 15), false);
    }

    /* -------------------------------------------------------------- google */

    /** Resolve whatever the user pasted (Place ID, Maps link, share link, name) to a Place ID. */
    public static function resolve_place($input, $key) {
        $input = trim((string) $input);
        if ($input === '') {
            return new WP_Error('mjgr_empty', 'Paste your Google Maps link or Place ID first.');
        }
        // 1. Already a Place ID
        if (preg_match('/^[A-Za-z0-9_-]{20,}$/', $input) && strpos($input, '.') === false) {
            return self::settings()['provider'] === 'places' ? self::place_details_basic($input, $key) : ['place_id' => $input, 'name' => '', 'address' => ''];
        }
        $query = $input;
        $lat = $lng = null;
        if (preg_match('#^https?://#i', $input)) {
            // 2. Place ID inside the URL
            if (preg_match('/(?:place_id[:=]|query_place_id=|placeid=)([A-Za-z0-9_-]{20,})/', $input, $m)) {
                return self::settings()['provider'] === 'places' ? self::place_details_basic($m[1], $key) : ['place_id' => $m[1], 'name' => '', 'address' => ''];
            }
            // 3. Follow Google short links (maps.app.goo.gl, g.page, share.google) to the full Maps URL
            $url = self::follow_google_redirects($input);
            if (is_wp_error($url)) {
                return $url;
            }
            if (preg_match('/(?:place_id[:=]|query_place_id=|placeid=)([A-Za-z0-9_-]{20,})/', $url, $m)) {
                return self::settings()['provider'] === 'places' ? self::place_details_basic($m[1], $key) : ['place_id' => $m[1], 'name' => '', 'address' => ''];
            }
            $query = '';
            if (preg_match('#/maps/place/([^/@?]+)#', $url, $m)) {
                $query = urldecode(str_replace('+', ' ', $m[1]));
            } elseif (preg_match('/[?&]q=([^&]+)/', $url, $m)) {
                $query = urldecode(str_replace('+', ' ', $m[1]));
            }
            if (preg_match('/@(-?\d+\.\d+),(-?\d+\.\d+)/', $url, $m)) {
                $lat = (float) $m[1];
                $lng = (float) $m[2];
            }
            if ($query === '') {
                return new WP_Error('mjgr_parse', 'Could not read a business name from that link. Open your business on Google Maps, click Share, and paste that link, or paste the business name and town.');
            }
        }
        // 4a. SerpApi: Google Maps search for the business name (and map position from the link)
        if (self::settings()['provider'] !== 'places') {
            return self::serpapi_find_place($query, $lat, $lng);
        }
        // 4b. Places API text search (business name, optionally biased to the link's map position)
        $body = ['textQuery' => $query, 'pageSize' => 1];
        if ($lat !== null) {
            $body['locationBias'] = ['circle' => ['center' => ['latitude' => $lat, 'longitude' => $lng], 'radius' => 3000.0]];
        }
        $res = self::google_request('POST', 'https://places.googleapis.com/v1/places:searchText', $key,
            'places.id,places.displayName,places.formattedAddress', $body);
        if (is_wp_error($res)) {
            return $res;
        }
        if (empty($res['places'][0]['id'])) {
            return new WP_Error('mjgr_notfound', 'Google could not find a business matching "' . $query . '". Try the business name plus town, or paste the Place ID.');
        }
        $p = $res['places'][0];
        return [
            'place_id' => sanitize_text_field($p['id']),
            'name'     => sanitize_text_field($p['displayName']['text'] ?? ''),
            'address'  => sanitize_text_field($p['formattedAddress'] ?? ''),
        ];
    }

    private static function place_details_basic($place_id, $key) {
        $res = self::google_request('GET', 'https://places.googleapis.com/v1/places/' . rawurlencode($place_id), $key, 'id,displayName,formattedAddress');
        if (is_wp_error($res)) {
            return $res;
        }
        return [
            'place_id' => sanitize_text_field($res['id'] ?? $place_id),
            'name'     => sanitize_text_field($res['displayName']['text'] ?? ''),
            'address'  => sanitize_text_field($res['formattedAddress'] ?? ''),
        ];
    }

    /** Follow up to 6 redirects, only between Google-owned hosts, HTTPS only. */
    private static function follow_google_redirects($url) {
        $allowed = '/(^|\.)(google\.[a-z.]+|goo\.gl|g\.page|share\.google)$/i';
        for ($i = 0; $i < 6; $i++) {
            $parts = wp_parse_url($url);
            if (empty($parts['host']) || !preg_match($allowed, $parts['host'])) {
                return new WP_Error('mjgr_host', 'Only Google Maps links are accepted.');
            }
            if (strtolower($parts['scheme'] ?? '') !== 'https') {
                $url = 'https://' . $parts['host'] . ($parts['path'] ?? '') . (isset($parts['query']) ? '?' . $parts['query'] : '');
            }
            if (preg_match('#/maps/place/|[?&](q|query_place_id|place_id)=#', $url)) {
                return $url;
            }
            $r = wp_safe_remote_get($url, ['redirection' => 0, 'timeout' => 15, 'limit_response_size' => 262144]);
            if (is_wp_error($r)) {
                return new WP_Error('mjgr_http', 'Could not open that link: ' . $r->get_error_message());
            }
            $loc = wp_remote_retrieve_header($r, 'location');
            if (!$loc) {
                return $url;
            }
            $url = is_array($loc) ? end($loc) : $loc;
        }
        return $url;
    }

    /** Single place to talk to Google. Returns decoded array or WP_Error with a plain-English message. */
    private static function google_request($method, $url, $key, $field_mask, $body = null) {
        if ($key === '') {
            return new WP_Error('mjgr_nokey', 'Add a Google Places API key first.');
        }
        $args = [
            'timeout'             => 20,
            'limit_response_size' => 2097152,
            'headers'             => [
                'X-Goog-Api-Key'   => $key,
                'X-Goog-FieldMask' => $field_mask,
                'Content-Type'     => 'application/json',
            ],
        ];
        if ($method === 'POST') {
            $args['body'] = wp_json_encode($body);
            $r = wp_safe_remote_post($url, $args);
        } else {
            $r = wp_safe_remote_get($url, $args);
        }
        if (is_wp_error($r)) {
            return new WP_Error('mjgr_http', 'Could not reach Google: ' . $r->get_error_message());
        }
        $code = (int) wp_remote_retrieve_response_code($r);
        $data = json_decode(wp_remote_retrieve_body($r), true);
        if ($code !== 200 || !is_array($data)) {
            $msg = is_array($data) && !empty($data['error']['message']) ? $data['error']['message'] : 'HTTP ' . $code;
            if ($code === 403) {
                $msg = 'Google refused the API key (' . $msg . '). Check that "Places API (New)" is enabled for this key and billing is active.';
            } elseif ($code === 400) {
                $msg = 'Google rejected the request (' . $msg . ').';
            }
            return new WP_Error('mjgr_google', $msg);
        }
        return $data;
    }

    /* --------------------------------------------------------------- serpapi */

    /** One SerpApi request. Returns decoded array or WP_Error with a plain-English message. */
    private static function serpapi_request(array $params) {
        $key = self::serpapi_key();
        if ($key === '') {
            return new WP_Error('mjgr_nokey', 'Add your SerpApi key first (Connection section).');
        }
        $params['api_key'] = $key;
        $r = wp_safe_remote_get('https://serpapi.com/search.json?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986), ['timeout' => 45, 'limit_response_size' => 4194304]);
        if (is_wp_error($r)) {
            return new WP_Error('mjgr_http', 'Could not reach SerpApi: ' . $r->get_error_message());
        }
        $code = (int) wp_remote_retrieve_response_code($r);
        $data = json_decode(wp_remote_retrieve_body($r), true);
        if (!is_array($data)) {
            return new WP_Error('mjgr_serpapi', 'SerpApi returned an unreadable response (HTTP ' . $code . ').');
        }
        if (!empty($data['error'])) {
            $msg = sanitize_text_field($data['error']);
            if ($code === 401) {
                $msg = 'SerpApi rejected the key. Check the key in your SerpApi dashboard.';
            } elseif ($code === 429) {
                $msg = 'SerpApi monthly search limit reached. Fetching resumes when your plan renews.';
            }
            return new WP_Error('mjgr_serpapi', $msg);
        }
        if ($code !== 200) {
            return new WP_Error('mjgr_serpapi', 'SerpApi request failed (HTTP ' . $code . ').');
        }
        return $data;
    }

    /** Find a business Place ID through SerpApi's Google Maps search. */
    private static function serpapi_find_place($query, $lat = null, $lng = null) {
        $params = ['engine' => 'google_maps', 'type' => 'search', 'q' => $query, 'hl' => self::request_language()];
        if ($lat !== null) {
            $params['ll'] = '@' . $lat . ',' . $lng . ',15z';
        }
        $res = self::serpapi_request($params);
        if (is_wp_error($res)) {
            return $res;
        }
        $p = !empty($res['place_results']['place_id']) ? $res['place_results'] : (!empty($res['local_results'][0]['place_id']) ? $res['local_results'][0] : null);
        if (!$p) {
            return new WP_Error('mjgr_notfound', 'No business found for "' . $query . '". Try the business name plus town, or paste the Place ID.');
        }
        return [
            'place_id' => sanitize_text_field($p['place_id']),
            'name'     => sanitize_text_field($p['title'] ?? ''),
            'address'  => sanitize_text_field($p['address'] ?? ''),
        ];
    }

    /**
     * Reviews via SerpApi, newest first. First run pages back through the full
     * history (a few searches); after that one search a day picks up new ones.
     */
    private static function fetch_serpapi($s) {
        $stored = self::reviews();
        $now = time();
        $added = 0;
        $returned = 0;
        $token = '';
        // After the first full load, page back far enough to cover the gap between updates.
        $catch_up = ['daily' => 3, 'weekly' => 5, 'monthly' => 10];
        $max_pages = empty($s['backfilled']) ? 12 : ($catch_up[$s['fetch_frequency']] ?? 3);
        $place = null;
        for ($page = 0; $page < $max_pages; $page++) {
            $params = ['engine' => 'google_maps_reviews', 'place_id' => $s['place_id'], 'hl' => self::request_language(), 'sort_by' => 'newestFirst'];
            if ($token !== '') {
                $params['next_page_token'] = $token;
                $params['num'] = 20;
            }
            $res = self::serpapi_request($params);
            if (is_wp_error($res)) {
                if ($page === 0) {
                    return $res;
                }
                break; // keep what earlier pages returned
            }
            if ($page === 0 && !empty($res['place_info'])) {
                $place = $res['place_info'];
            }
            $seen_known = false;
            foreach ((array) ($res['reviews'] ?? []) as $rv) {
                if (!empty($rv['source']) && strcasecmp($rv['source'], 'Google') !== 0) {
                    continue; // only Google reviews
                }
                $rid = sanitize_text_field($rv['review_id'] ?? '');
                $author = sanitize_text_field($rv['user']['name'] ?? '');
                $time = !empty($rv['iso_date']) ? strtotime($rv['iso_date']) : 0;
                $id = 's_' . md5($rid !== '' ? $rid : ($author . '|' . $time));
                $returned++;
                if (isset($stored[$id])) {
                    $seen_known = true;
                } else {
                    $added++;
                }
                $prev = $stored[$id] ?? [];
                $stored[$id] = [
                    'id'         => $id,
                    'author'     => $author,
                    'author_url' => esc_url_raw($rv['user']['link'] ?? ''),
                    'photo'      => esc_url_raw($rv['user']['thumbnail'] ?? ''),
                    'rating'     => max(0, min(5, (int) round((float) ($rv['rating'] ?? 0)))),
                    'text'       => sanitize_textarea_field($rv['extracted_snippet']['original'] ?? ($rv['snippet'] ?? '')),
                    'time'       => $time ?: $now,
                    'source'     => 'serpapi',
                    'last_seen'  => $now,
                    'hidden'     => !empty($prev['hidden']),
                ];
                // Same person already imported from Trustindex: keep one copy
                foreach ($stored as $oid => $o) {
                    if (($o['source'] ?? '') === 'imported' && $o['author'] === $author && abs((int) $o['time'] - (int) $stored[$id]['time']) < 3 * DAY_IN_SECONDS) {
                        $stored[$id]['hidden'] = !empty($o['hidden']);
                        unset($stored[$oid]);
                    }
                }
            }
            $token = (string) ($res['serpapi_pagination']['next_page_token'] ?? '');
            if ($token === '' || (!empty($s['backfilled']) && $seen_known)) {
                break; // reached the end, or caught up with reviews we already have
            }
        }
        if ($place) {
            update_option(self::OPT_SUM, [
                'name'       => sanitize_text_field($place['title'] ?? $s['place_name']),
                'rating'     => isset($place['rating']) ? round((float) $place['rating'], 1) : 0,
                'total'      => absint($place['reviews'] ?? 0),
                'maps_uri'   => '',
                'review_uri' => 'https://search.google.com/local/writereview?placeid=' . rawurlencode($s['place_id']),
                'all_uri'    => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($place['title'] ?? $s['place_name']) . '&query_place_id=' . rawurlencode($s['place_id']),
                'updated'    => $now,
            ], false);
        }
        self::save_reviews($stored);
        if (empty($s['backfilled'])) {
            self::update_settings(['backfilled' => 1]);
        }
        return ['added' => $added, 'returned' => $returned];
    }

    /** Fetch reviews + rating summary, merge into local storage. */
    public static function fetch_now() {
        $s = self::settings();
        $key = self::api_key();
        if ($s['place_id'] === '') {
            return new WP_Error('mjgr_noplace', 'Connect a business first (Connection section).');
        }
        if ($s['provider'] !== 'places') {
            return self::fetch_serpapi($s);
        }
        $url = 'https://places.googleapis.com/v1/places/' . rawurlencode($s['place_id']) . '?languageCode=' . rawurlencode(self::request_language());
        $res = self::google_request('GET', $url, $key, 'id,displayName,formattedAddress,rating,userRatingCount,googleMapsUri,googleMapsLinks,reviews');
        if (is_wp_error($res)) {
            return $res;
        }
        update_option(self::OPT_SUM, [
            'name'       => sanitize_text_field($res['displayName']['text'] ?? $s['place_name']),
            'rating'     => isset($res['rating']) ? round((float) $res['rating'], 1) : 0,
            'total'      => absint($res['userRatingCount'] ?? 0),
            'maps_uri'   => esc_url_raw($res['googleMapsUri'] ?? ''),
            'review_uri' => esc_url_raw($res['googleMapsLinks']['writeAReviewUri'] ?? ('https://search.google.com/local/writereview?placeid=' . rawurlencode($s['place_id']))),
            'all_uri'    => esc_url_raw($res['googleMapsLinks']['reviewsUri'] ?? ($res['googleMapsUri'] ?? '')),
            'updated'    => time(),
        ], false);

        $stored = self::reviews();
        $now = time();
        $added = 0;
        foreach ((array) ($res['reviews'] ?? []) as $rv) {
            $author = sanitize_text_field($rv['authorAttribution']['displayName'] ?? '');
            $time = !empty($rv['publishTime']) ? strtotime($rv['publishTime']) : 0;
            $id = 'g_' . md5(($rv['name'] ?? '') . '|' . $author . '|' . $time);
            if (!isset($stored[$id])) {
                $added++;
            }
            $prev = $stored[$id] ?? [];
            $stored[$id] = [
                'id'         => $id,
                'author'     => $author,
                'author_url' => esc_url_raw($rv['authorAttribution']['uri'] ?? ''),
                'photo'      => esc_url_raw($rv['authorAttribution']['photoUri'] ?? ''),
                'rating'     => max(0, min(5, (int) ($rv['rating'] ?? 0))),
                'text'       => sanitize_textarea_field($rv['originalText']['text'] ?? ($rv['text']['text'] ?? '')),
                'time'       => $time ?: $now,
                'source'     => 'google',
                'last_seen'  => $now,
                'hidden'     => !empty($prev['hidden']),
            ];
        }
        // Google caching rule: drop Google reviews not returned for 30 days (imported reviews are kept)
        foreach ($stored as $id => $rv) {
            if (($rv['source'] ?? '') === 'google' && ($now - (int) ($rv['last_seen'] ?? 0)) > self::KEEP_DAYS * DAY_IN_SECONDS) {
                unset($stored[$id]);
            }
        }
        self::save_reviews($stored);
        return ['added' => $added, 'returned' => count((array) ($res['reviews'] ?? []))];
    }

    public static function cron_fetch() {
        $r = self::fetch_now();
        self::log(!is_wp_error($r), is_wp_error($r) ? $r->get_error_message() : sprintf('Automatic fetch: %d returned, %d new.', $r['returned'], $r['added']));
    }

    /* ------------------------------------------------------------ schedule */

    private static function next_run_timestamp($hhmm) {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m)) {
            $m = [0, '06', '00'];
        }
        $tz = wp_timezone();
        $next = new DateTime('today ' . $m[1] . ':' . $m[2], $tz);
        if ($next->getTimestamp() <= time()) {
            $next->modify('+1 day');
        }
        return $next->getTimestamp();
    }

    /** Update frequencies offered on the settings screen, mapped to WP-Cron recurrences. */
    public static function frequencies() {
        return [
            'daily'   => ['label' => 'Daily', 'recurrence' => 'daily'],
            'weekly'  => ['label' => 'Weekly', 'recurrence' => 'weekly'],
            'monthly' => ['label' => 'Monthly', 'recurrence' => 'mjgr_monthly'],
        ];
    }

    /** Adds a monthly interval (WordPress only ships hourly, twice daily, daily and weekly). */
    public static function cron_schedules($schedules) {
        if (!isset($schedules['weekly'])) {
            $schedules['weekly'] = ['interval' => WEEK_IN_SECONDS, 'display' => __('Once Weekly', 'mjs-reviews-feed-for-google')];
        }
        if (!isset($schedules['mjgr_monthly'])) {
            $schedules['mjgr_monthly'] = ['interval' => MONTH_IN_SECONDS, 'display' => __('Once a month (Google Reviews)', 'mjs-reviews-feed-for-google')];
        }
        return $schedules;
    }

    private static function recurrence() {
        $f = self::frequencies();
        $key = self::settings()['fetch_frequency'];
        return isset($f[$key]) ? $f[$key]['recurrence'] : 'daily';
    }

    public static function reschedule() {
        wp_clear_scheduled_hook(self::CRON_HOOK);
        $s = self::settings();
        if ($s['place_id'] !== '' && self::active_key() !== '') {
            wp_schedule_event(self::next_run_timestamp($s['fetch_time']), self::recurrence(), self::CRON_HOOK);
        }
    }

    /** Self-heal: if the event went missing (e.g. after a migration) or runs on the wrong frequency, put it right. */
    public static function ensure_schedule() {
        $s = self::settings();
        if ($s['place_id'] === '' || self::active_key() === '') {
            return;
        }
        $current = wp_get_schedule(self::CRON_HOOK);
        if (!$current) {
            wp_schedule_event(self::next_run_timestamp($s['fetch_time']), self::recurrence(), self::CRON_HOOK);
        } elseif ($current !== self::recurrence()) {
            self::reschedule();
        }
    }

    /* -------------------------------------------------------- admin handlers */

    private static function guard($action) {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'mjs-reviews-feed-for-google'), 403);
        }
        check_admin_referer($action);
    }

    private static function back($notice, $type = 'success') {
        set_transient('mjgr_notice_' . get_current_user_id(), ['msg' => $notice, 'type' => $type], 60);
        wp_safe_redirect(admin_url('admin.php?page=' . self::SLUG));
        exit;
    }

    public static function handle_save() {
        self::guard('mjgr_save');
        $s = self::settings();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified in guard(); every field is sanitized individually below.
        $in = wp_unslash($_POST);

        // Keys: blank = keep existing
        $new_key = isset($in['api_key']) ? trim(sanitize_text_field($in['api_key'])) : '';
        if ($new_key !== '') {
            update_option(self::OPT_KEY, $new_key, false);
        }
        $new_skey = isset($in['serpapi_key']) ? trim(sanitize_text_field($in['serpapi_key'])) : '';
        if ($new_skey !== '') {
            update_option(self::OPT_SKEY, $new_skey, false);
        }
        $provider = (isset($in['provider']) && $in['provider'] === 'places') ? 'places' : 'serpapi';
        if ($provider !== $s['provider']) {
            self::update_settings(['provider' => $provider, 'backfilled' => 0]);
            $s = self::settings();
        }

        $time = isset($in['fetch_time']) ? sanitize_text_field($in['fetch_time']) : $s['fetch_time'];
        $accent_in = trim((string) ($in['accent'] ?? ''));
        $accent = $accent_in === '' ? '' : (sanitize_hex_color($accent_in) ?: $s['accent']);
        $min = isset($in['min_rating']) ? (int) $in['min_rating'] : $s['min_rating'];
        $layout = in_array(($in['layout'] ?? ''), ['carousel', 'grid', 'list'], true) ? $in['layout'] : $s['layout'];

        $new = [
            'fetch_time'   => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : '06:00',
            'fetch_frequency' => (isset($in['fetch_frequency']) && array_key_exists($in['fetch_frequency'], self::frequencies())) ? $in['fetch_frequency'] : $s['fetch_frequency'],
            'min_rating'   => in_array($min, [0, 1, 2, 3, 4, 5], true) ? $min : 5,
            'require_text' => empty($in['require_text']) ? 0 : 1,
            'layout'       => $layout,
            'read_more'    => in_array(($in['read_more'] ?? ''), ['expand', 'modal'], true) ? $in['read_more'] : $s['read_more'],
            'limit'        => max(1, min(50, absint($in['limit'] ?? 12))),
            'show_summary' => empty($in['show_summary']) ? 0 : 1,
            'show_button'  => empty($in['show_button']) ? 0 : 1,
            'accent'       => $accent,
        ];

        $place_input = isset($in['place_input']) ? trim(sanitize_text_field($in['place_input'])) : '';
        $notice = 'Settings saved.';
        $type = 'success';
        if ($place_input !== '' && ($place_input !== $s['place_input'] || $s['place_id'] === '')) {
            $found = self::resolve_place($place_input, self::api_key());
            if (!is_wp_error($found) && $found['name'] === '' && $s['place_name'] !== '' && $found['place_id'] === $s['place_id']) {
                $found['name'] = $s['place_name'];
                $found['address'] = $s['place_address'];
            }
            if (is_wp_error($found)) {
                $notice = 'Settings saved, but the business could not be connected: ' . $found->get_error_message();
                $type = 'error';
                $new['place_input'] = $place_input;
            } else {
                $new = array_merge($new, [
                    'place_input'   => $place_input,
                    'place_id'      => $found['place_id'],
                    'place_name'    => $found['name'],
                    'place_address' => $found['address'],
                ]);
                $notice = 'Connected to ' . $found['name'] . ($found['address'] ? ' (' . $found['address'] . ')' : '') . '. Click "Fetch reviews now" to load reviews.';
            }
        } elseif ($place_input === '') {
            $new = array_merge($new, ['place_input' => '', 'place_id' => '', 'place_name' => '', 'place_address' => '']);
        }
        self::update_settings($new);
        self::reschedule();
        self::back($notice, $type);
    }

    public static function handle_fetch() {
        self::guard('mjgr_fetch');
        if (get_transient('mjgr_fetch_lock')) {
            self::back('Please wait a minute before fetching again.', 'warning');
        }
        set_transient('mjgr_fetch_lock', 1, 60);
        $r = self::fetch_now();
        if (is_wp_error($r)) {
            self::log(false, $r->get_error_message());
            self::back($r->get_error_message(), 'error');
        }
        self::log(true, sprintf('Manual fetch: %d returned, %d new.', $r['returned'], $r['added']));
        self::back(sprintf('Reviews updated. Google returned %d reviews, %d new.', $r['returned'], $r['added']));
    }

    public static function handle_toggle() {
        self::guard('mjgr_toggle');
        $id = isset($_POST['review_id']) ? sanitize_key(wp_unslash($_POST['review_id'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in guard().
        $all = self::reviews();
        if ($id && isset($all[$id])) {
            $all[$id]['hidden'] = empty($all[$id]['hidden']);
            self::save_reviews($all);
            self::back($all[$id]['hidden'] ? 'Review hidden from the website.' : 'Review is visible on the website again.');
        }
        self::back('Review not found.', 'error');
    }

    /** One-time import of reviews already stored by the Trustindex plugin (if its table exists). */
    public static function handle_import() {
        self::guard('mjgr_import');
        global $wpdb;
        $table = $wpdb->prefix . 'trustindex_google_reviews';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- checks whether the old plugin's table exists.
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            self::back('No Trustindex reviews were found on this site.', 'warning');
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time import from another plugin's table.
        $rows = $wpdb->get_results($wpdb->prepare('SELECT user, user_photo, text, rating, date FROM %i', $table), ARRAY_A);
        $all = self::reviews();
        $n = 0;
        foreach ((array) $rows as $row) {
            $id = 'ti_' . md5($row['user'] . '|' . $row['date']);
            if (isset($all[$id])) {
                continue;
            }
            $all[$id] = [
                'id'         => $id,
                'author'     => sanitize_text_field($row['user']),
                'author_url' => '',
                'photo'      => esc_url_raw($row['user_photo']),
                'rating'     => max(0, min(5, (int) round((float) $row['rating']))),
                'text'       => sanitize_textarea_field($row['text']),
                'time'       => strtotime($row['date']) ?: time(),
                'source'     => 'imported',
                'last_seen'  => time(),
                'hidden'     => false,
            ];
            $n++;
        }
        self::save_reviews($all);
        self::back(sprintf('Imported %d reviews from Trustindex.', $n));
    }

    public static function handle_clear() {
        self::guard('mjgr_clear');
        update_option(self::OPT_REV, [], false);
        self::back('All stored reviews were removed. Fetch again to reload them from Google.');
    }

    /* ------------------------------------------------------------ filtering */

    /** Stored reviews as id => "Name (5 stars)", for the "Show only these reviews" list. */
    public static function choices() {
        $out = [];
        foreach (self::reviews() as $id => $rv) {
            if (empty($rv['hidden'])) {
                /* translators: 1: reviewer name, 2: star rating */
                $out[$id] = sprintf(__('%1$s (%2$d stars)', 'mjs-reviews-feed-for-google'), $rv['author'], (int) $rv['rating']);
            }
        }
        return $out;
    }

    /** $ids: show only these reviews (they still have to pass the star filter and not be hidden). */
    public static function visible_reviews($min_rating = null, $limit = null, $ids = [], $first = '') {
        $s = self::settings();
        $min = $min_rating === null ? (int) $s['min_rating'] : (int) $min_rating;
        $limit = $limit === null ? (int) $s['limit'] : (int) $limit;
        $out = [];
        foreach (self::reviews() as $id => $rv) {
            if (!empty($rv['hidden']) || ($ids && !in_array($id, $ids, true))) {
                continue;
            }
            if ($min > 0 && (int) $rv['rating'] < $min) {
                continue;
            }
            if (!empty($s['require_text']) && trim((string) $rv['text']) === '') {
                continue;
            }
            $out[$id] = $rv;
        }
        uasort($out, function ($a, $b) { return (int) $b['time'] <=> (int) $a['time']; });
        if ($first !== '' && isset($out[$first])) {
            $out = [$first => $out[$first]] + $out;
        }
        return array_slice(array_values($out), 0, max(1, $limit));
    }

    /* --------------------------------------------------------------- render */

    private static function safe_photo($url) {
        $host = wp_parse_url((string) $url, PHP_URL_HOST);
        return ($host && preg_match('/(^|\.)(googleusercontent\.com|gstatic\.com|ggpht\.com)$/i', $host)) ? $url : '';
    }

    /** Star row. Rounded to the nearest half star; sizes come from CSS. */
    private static function stars($rating) {
        $rating = max(0, min(5, (float) $rating));
        $rounded = round($rating * 2) / 2;
        /* translators: %s: star rating, e.g. 4.8 */
        $html = '<span class="mjgr__stars" role="img" aria-label="' . esc_attr(sprintf(__('Rated %s out of 5', 'mjs-reviews-feed-for-google'), $rating)) . '">';
        for ($i = 1; $i <= 5; $i++) {
            $state = $rounded >= $i ? 'full' : ($rounded >= $i - 0.5 ? 'half' : 'empty');
            $html .= '<span class="mjgr__star mjgr__star--' . $state . '" aria-hidden="true"></span>';
        }
        return $html . '</span>';
    }

    /** Tags and attributes the widget markup is allowed to contain (used for late escaping with wp_kses). */
    public static function allowed_html() {
        $common = ['class' => true, 'id' => true, 'role' => true, 'aria-label' => true, 'aria-hidden' => true, 'aria-controls' => true, 'aria-expanded' => true, 'hidden' => true, 'tabindex' => true, 'data-accent' => true, 'data-readmore' => true];
        $allowed = wp_kses_allowed_html('post');
        foreach (['section', 'div', 'span', 'p', 'article', 'header', 'button', 'time', 'a', 'img', 'br', 'strong', 'em'] as $tag) {
            $allowed[$tag] = array_merge(isset($allowed[$tag]) ? $allowed[$tag] : [], $common);
        }
        $allowed['button']['type'] = true;
        $allowed['time']['datetime'] = true;
        $allowed['a'] = array_merge($allowed['a'], ['href' => true, 'target' => true, 'rel' => true]);
        $allowed['img'] = array_merge($allowed['img'], ['src' => true, 'alt' => true, 'width' => true, 'height' => true, 'loading' => true, 'decoding' => true, 'referrerpolicy' => true]);
        $allowed['svg'] = ['class' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true, 'xmlns' => true, 'role' => true];
        $allowed['path'] = ['d' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true];
        return $allowed;
    }

    private static function google_logo($size = 20) {
        return '<svg class="mjgr__g" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.2-.1-2.3-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.2-.1-2.3-.4-3.5z"/></svg>';
    }

    public static function shortcode($atts = []) {
        $s = self::settings();
        $a = shortcode_atts([
            'layout'     => $s['layout'],
            'min_rating' => '',
            'limit'      => '',
            'summary'    => $s['show_summary'] ? 'yes' : 'no',
            'reviews'    => '',
            'first'      => '',
        ], $atts, 'mj_google_reviews');
        $layout = in_array($a['layout'], ['carousel', 'grid', 'list'], true) ? $a['layout'] : 'carousel';
        $min = $a['min_rating'] === '' ? null : max(0, min(5, (int) $a['min_rating']));
        $limit = $a['limit'] === '' ? null : max(1, min(50, (int) $a['limit']));
        $ids = preg_split('/[\s,]+/', (string) $a['reviews'], -1, PREG_SPLIT_NO_EMPTY);
        return self::render($layout, $min, $limit, $a['summary'] !== 'no', $ids, trim((string) $a['first']));
    }

    /** With $ids the widget shows just those reviews, a "View on Google" link on each card and no "Write a review" button. */
    public static function render($layout = 'carousel', $min = null, $limit = null, $summary = true, $ids = [], $first = '') {
        $s = self::settings();
        $sum = get_option(self::OPT_SUM, []);
        $reviews = self::visible_reviews($min, $limit, $ids, $first);
        self::$instance_count++;
        $uid = 'mjgr-' . self::$instance_count;
        $name = $sum['name'] ?? $s['place_name'];
        $review_uri = $sum['review_uri'] ?? ($s['place_id'] ? 'https://search.google.com/local/writereview?placeid=' . rawurlencode($s['place_id']) : '');
        $all_uri = $sum['all_uri'] ?? '';

        if (!$reviews) {
            if (current_user_can('manage_options')) {
                return '<p class="mjgr-empty">Google Reviews: no reviews match the current settings yet. <a href="' . esc_url(admin_url('admin.php?page=' . self::SLUG)) . '">Open settings</a> (only admins see this message).</p>';
            }
            return '';
        }

        ob_start();
        self::print_assets();
        $rating = isset($sum['rating']) ? (float) $sum['rating'] : 0;
        ?>
        <section id="<?php echo esc_attr($uid); ?>" class="mjgr mjgr--<?php echo esc_attr($layout); ?>" data-accent="<?php echo esc_attr($s['accent'] !== '' ? 'custom' : 'auto'); ?>" data-readmore="<?php echo esc_attr($s['read_more'] === 'modal' ? 'modal' : 'expand'); ?>" aria-label="<?php echo esc_attr__('Google reviews', 'mjs-reviews-feed-for-google'); ?>">
            <?php if ($summary && $rating > 0) : ?>
            <div class="mjgr__summary">
                <div class="mjgr__summary-main">
                    <?php echo wp_kses(self::google_logo(40), self::allowed_html()); ?>
                    <div class="mjgr__summary-text">
                        <div class="mjgr__score">
                            <span class="mjgr__score-num"><?php echo esc_html(number_format_i18n($rating, 1)); ?></span>
                            <?php echo wp_kses(self::stars($rating), self::allowed_html()); ?>
                        </div>
                        <p class="mjgr__count"><?php
                            /* translators: %s: number of Google reviews */
                            $count_text = !empty($sum['total']) ? sprintf(__('Based on %s reviews on Google', 'mjs-reviews-feed-for-google'), number_format_i18n((int) $sum['total'])) : __('Rating on Google', 'mjs-reviews-feed-for-google');
                            echo $all_uri ? '<a href="' . esc_url($all_uri) . '" target="_blank" rel="noopener nofollow">' . esc_html($count_text) . '</a>' : esc_html($count_text);
                        ?></p>
                    </div>
                </div>
                <?php if (!$ids && !empty($s['show_button']) && $review_uri) : ?>
                    <a class="mjgr__write" href="<?php echo esc_url($review_uri); ?>" target="_blank" rel="noopener nofollow"><?php echo wp_kses(self::google_logo(18), self::allowed_html()); ?><span><?php esc_html_e('Write a review', 'mjs-reviews-feed-for-google'); ?></span></a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="mjgr__body">
                <div class="mjgr__viewport">
                    <div class="mjgr__track" role="list" tabindex="0" aria-label="<?php echo esc_attr(sprintf('%d reviews', count($reviews))); ?>">
                    <?php foreach ($reviews as $i => $rv) :
                        $photo = self::safe_photo($rv['photo'] ?? '');
                        $initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr((string) $rv['author'], 0, 1)) : strtoupper(substr((string) $rv['author'], 0, 1));
                        $text_id = $uid . '-t' . $i;
                        $ago = sprintf(/* translators: %s: time since the review, e.g. 2 days */ __('%s ago', 'mjs-reviews-feed-for-google'), human_time_diff((int) $rv['time'], time()));
                        ?>
                        <article class="mjgr__card" role="listitem">
                            <header class="mjgr__head">
                                <?php if ($photo) : ?>
                                    <img class="mjgr__avatar" src="<?php echo esc_url($photo); ?>" alt="" width="46" height="46" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                <?php else : ?>
                                    <span class="mjgr__avatar mjgr__avatar--initial" aria-hidden="true"><?php echo esc_html($initial); ?></span>
                                <?php endif; ?>
                                <div class="mjgr__who">
                                    <?php if (!empty($rv['author_url'])) : ?>
                                        <a class="mjgr__name" href="<?php echo esc_url($rv['author_url']); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html($rv['author']); ?></a>
                                    <?php else : ?>
                                        <span class="mjgr__name"><?php echo esc_html($rv['author']); ?></span>
                                    <?php endif; ?>
                                    <time class="mjgr__date" datetime="<?php echo esc_attr(gmdate('c', (int) $rv['time'])); ?>"><?php echo esc_html($ago); ?></time>
                                </div>
                                <?php echo wp_kses(self::google_logo(22), self::allowed_html()); ?>
                            </header>
                            <?php echo wp_kses(self::stars($rv['rating']), self::allowed_html()); ?>
                            <?php if (trim((string) $rv['text']) !== '') : ?>
                                <div class="mjgr__text" id="<?php echo esc_attr($text_id); ?>"><?php echo nl2br(esc_html($rv['text'])); ?></div>
                                <button type="button" class="mjgr__more" aria-expanded="false" aria-controls="<?php echo esc_attr($text_id); ?>" hidden><?php esc_html_e('Read more', 'mjs-reviews-feed-for-google'); ?></button>
                            <?php endif; ?>
                            <?php if ($ids && $all_uri) : ?>
                                <a class="mjgr__verify" href="<?php echo esc_url($all_uri); ?>" target="_blank" rel="noopener nofollow"><?php esc_html_e('View on Google', 'mjs-reviews-feed-for-google'); ?></a>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                    </div>
                </div>
                <?php if ($layout === 'carousel' && count($reviews) > 1) : ?>
                <button type="button" class="mjgr__arrow mjgr__prev" aria-label="<?php esc_attr_e('Previous reviews', 'mjs-reviews-feed-for-google'); ?>"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                <button type="button" class="mjgr__arrow mjgr__next" aria-label="<?php esc_attr_e('Next reviews', 'mjs-reviews-feed-for-google'); ?>"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                <div class="mjgr__dots" role="group" aria-label="<?php esc_attr_e('Choose reviews to show', 'mjs-reviews-feed-for-google'); ?>"></div>
                <?php endif; ?>
            </div>
            <p class="mjgr__attr"><?php esc_html_e('Reviews from Google', 'mjs-reviews-feed-for-google'); ?></p>
        </section>
        <?php
        return ob_get_clean();
    }

    /** Front-end CSS + JS (registered in register_assets, enqueued only where reviews are shown). */
    private static function print_assets() {
        if (self::$printed_assets) {
            return;
        }
        self::$printed_assets = true;
        if (!wp_style_is('mjgr-front', 'registered')) {
            self::register_assets();
        }
        wp_enqueue_style('mjgr-front');
        wp_enqueue_script('mjgr-front');
    }

    public static function register_assets() {
        if (wp_style_is('mjgr-front', 'registered')) {
            return;
        }
        wp_register_style('mjgr-front', MJGR_URL . 'assets/css/front.css', [], MJGR_VERSION);
        $accent = sanitize_hex_color(self::settings()['accent']);
        if ($accent) {
            wp_add_inline_style('mjgr-front', '.mjgr{--mjgr-accent:' . $accent . '}');
        }
        wp_register_script('mjgr-front', MJGR_URL . 'assets/js/front.js', [], MJGR_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
        wp_localize_script('mjgr-front', 'mjgrL10n', [
            'readMore'   => __('Read more', 'mjs-reviews-feed-for-google'),
            'showLess'   => __('Show less', 'mjs-reviews-feed-for-google'),
            'close'      => __('Close review', 'mjs-reviews-feed-for-google'),
            /* translators: %d: review position in the carousel */
            'showReview' => __('Show review %d', 'mjs-reviews-feed-for-google'),
        ]);
    }

    /** Load the assets in <head> on pages that already contain the shortcode or the Elementor widget. */
    public static function maybe_enqueue_early() {
        if (!is_singular()) {
            return;
        }
        $post = get_post();
        if (!$post) {
            return;
        }
        $uses = has_shortcode($post->post_content, 'mj_google_reviews')
            || strpos((string) get_post_meta($post->ID, '_elementor_data', true), 'mjgr_google_reviews') !== false;
        if ($uses) {
            self::print_assets();
        }
    }

    public static function admin_assets($hook) {
        if ($hook !== 'toplevel_page_' . self::SLUG) {
            return;
        }
        wp_enqueue_style('mjgr-admin', MJGR_URL . 'assets/css/admin.css', [], MJGR_VERSION);
        wp_enqueue_script('mjgr-admin', MJGR_URL . 'assets/js/admin.js', [], MJGR_VERSION, true);
        wp_localize_script('mjgr-admin', 'mjgrAdmin', ['confirmClear' => __('Remove all stored reviews? You can fetch them again.', 'mjs-reviews-feed-for-google')]);
    }

    /* -------------------------------------------------------------- elementor */

    /**
     * Front-end preview used by the settings page iframe. Admins only, nonce-checked,
     * not cached, not indexed. Renders the widget with the theme's real CSS.
     */
    public static function maybe_preview() {
        if (empty($_GET['mjgr_preview'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only a flag; the nonce is verified below.
            return;
        }
        $nonce = isset($_GET['_mjgr']) ? sanitize_text_field(wp_unslash($_GET['_mjgr'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce.
        if (!current_user_can('manage_options') || !wp_verify_nonce($nonce, 'mjgr_preview')) {
            wp_die(esc_html__('Preview link expired. Reload the Google Reviews settings page.', 'mjs-reviews-feed-for-google'), 403);
        }
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by caching plugins.
        }
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow', true);
        add_filter('show_admin_bar', '__return_false');
        // Load the same Elementor site styles (global fonts, colours, kit CSS) the real pages use, so the preview matches the front end.
        $kit = (int) get_option('elementor_active_kit');
        if ($kit) {
            add_filter('body_class', function ($classes) use ($kit) { $classes[] = 'elementor-kit-' . $kit; return $classes; });
        }
        add_action('wp_enqueue_scripts', function () use ($kit) {
            if (!did_action('elementor/loaded') || !class_exists('\\Elementor\\Plugin')) { return; }
            $frontend = \Elementor\Plugin::$instance->frontend;
            if (method_exists($frontend, 'enqueue_styles')) { $frontend->enqueue_styles(); }
            if ($kit && class_exists('\\Elementor\\Core\\Files\\CSS\\Post')) { \Elementor\Core\Files\CSS\Post::create($kit)->enqueue(); }
            // Load the site's own Elementor global fonts (whatever they are), so the preview matches the front end.
            if ($kit && method_exists($frontend, 'enqueue_font')) {
                $ks = get_post_meta($kit, '_elementor_page_settings', true);
                $sets = is_array($ks) ? array_merge((array) ($ks['system_typography'] ?? []), (array) ($ks['custom_typography'] ?? [])) : [];
                foreach ($sets as $t) {
                    if (!empty($t['typography_font_family']) && is_string($t['typography_font_family'])) {
                        $frontend->enqueue_font($t['typography_font_family']);
                    }
                }
            }
        }, 20);
        $s = self::settings();
        self::register_assets();
        self::print_assets();
        ?><!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><?php wp_head(); ?></head>
<body <?php body_class('mjgr-preview-page'); ?>><div class="mjgr-preview-wrap"><?php echo wp_kses(self::render($s['layout'], null, null, (bool) $s['show_summary']), self::allowed_html()); ?></div><?php wp_footer(); ?></body>
</html><?php
        exit;
    }

    /* ------------------------------------------------------------ admin page */

    public static function admin_menu() {
        add_menu_page(__('Google Reviews', 'mjs-reviews-feed-for-google'), __('Google Reviews', 'mjs-reviews-feed-for-google'), 'manage_options', self::SLUG, [__CLASS__, 'admin_page'], 'dashicons-star-filled', 58);
    }

    public static function admin_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $s = self::settings();
        $key = self::api_key();
        $sum = get_option(self::OPT_SUM, []);
        $all = self::reviews();
        $log = get_option(self::OPT_LOG, []);
        $notice = get_transient('mjgr_notice_' . get_current_user_id());
        delete_transient('mjgr_notice_' . get_current_user_id());
        $next = wp_next_scheduled(self::CRON_HOOK);
        $visible = count(self::visible_reviews(null, 999));
        global $wpdb;
        $ti_table = $wpdb->prefix . 'trustindex_google_reviews';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- checks whether the old plugin's table exists.
        $has_ti = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ti_table)) === $ti_table;
        $post = admin_url('admin-post.php');
        $filters = [5 => 'Only 5-star reviews', 4 => '4 stars and up', 3 => '3 stars and up', 2 => '2 stars and up', 1 => '1 star and up', 0 => 'All reviews'];
        ?>
        <div class="wrap mjgr-admin">

            <h1><span class="dashicons dashicons-star-filled" style="color:#F5B301;font-size:26px;width:26px;height:26px"></span> Google Reviews</h1>

            <?php if ($notice && is_array($notice)) : ?>
                <div class="notice notice-<?php echo esc_attr(in_array($notice['type'], ['success', 'error', 'warning'], true) ? $notice['type'] : 'info'); ?> is-dismissible"><p><?php echo esc_html($notice['msg']); ?></p></div>
            <?php endif; ?>

            <div class="mjgr-card">
                <div class="mjgr-status">
                    <div class="mjgr-stat"><b><?php echo esc_html($s['place_name'] ?: 'Not connected'); ?></b><span><?php echo esc_html($s['place_address'] ?: 'Add your business link below'); ?></span></div>
                    <div class="mjgr-stat"><b><?php echo !empty($sum['rating']) ? esc_html(number_format_i18n((float) $sum['rating'], 1)) . ' &#9733;' : '&ndash;'; ?></b><span><?php echo !empty($sum['total']) ? esc_html(sprintf('%s reviews on Google', number_format_i18n((int) $sum['total']))) : 'Google rating'; ?></span></div>
                    <div class="mjgr-stat"><b><?php echo esc_html($visible . ' of ' . count($all)); ?></b><span>Reviews shown on the site</span></div>
                    <div class="mjgr-stat"><b><?php echo !empty($sum['updated']) ? esc_html(sprintf('%s ago', human_time_diff((int) $sum['updated'], time()))) : 'Never'; ?></b><span><?php echo $next ? esc_html((self::frequencies()[$s['fetch_frequency']]['label'] ?? 'Daily') . ' updates, next ' . wp_date('M j, g:i a', $next)) : 'Automatic updates off'; ?></span></div>
                    <form method="post" action="<?php echo esc_url($post); ?>" style="margin-left:auto">
                        <input type="hidden" name="action" value="mjgr_fetch"><?php wp_nonce_field('mjgr_fetch'); ?>
                        <button class="button button-primary button-hero" <?php disabled($s['place_id'] === '' || self::active_key() === ''); ?>>Fetch reviews now</button>
                    </form>
                </div>
            </div>

            <div class="mjgr-grid">
                <div>
                    <form method="post" action="<?php echo esc_url($post); ?>">
                        <input type="hidden" name="action" value="mjgr_save"><?php wp_nonce_field('mjgr_save'); ?>

                        <div class="mjgr-card">
                            <h2>Connection</h2>
                            <p class="desc">Which business to show reviews for, and the Google key used to read them.</p>
                            <div class="mjgr-field">
                                <label for="mjgr-place">Google Maps or Business Profile link</label>
                                <input type="text" id="mjgr-place" name="place_input" value="<?php echo esc_attr($s['place_input']); ?>" placeholder="https://maps.app.goo.gl/... or a Place ID">
                                <p class="mjgr-help">On Google Maps, open your business, click <strong>Share</strong> and paste the link. A Place ID or "Business name, Town" also works.</p>
                            </div>
                            <div class="mjgr-field">
                                <label for="mjgr-provider">Review source</label>
                                <select id="mjgr-provider" name="provider">
                                    <option value="serpapi" <?php selected($s['provider'], 'serpapi'); ?>>SerpApi: all reviews, newest first (recommended)</option>
                                    <option value="places" <?php selected($s['provider'], 'places'); ?>>Google Places API: official, 5 reviews picked by Google</option>
                                </select>
                                <p class="mjgr-help">SerpApi reads your public Google reviews newest first, so new reviews show up at the next update. Google's own Places API only ever returns 5 reviews chosen by Google.</p>
                            </div>
                            <div class="mjgr-field" data-mjgr-source="serpapi" <?php echo $s['provider'] === 'serpapi' ? '' : 'hidden'; ?>>
                                <label for="mjgr-skey">SerpApi key</label>
                                <span class="mjgr-secret"><input type="password" id="mjgr-skey" name="serpapi_key" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr(self::serpapi_key() ? 'Saved, ending ' . substr(self::serpapi_key(), -4) . '. Leave blank to keep it.' : 'Paste your SerpApi key'); ?>"><button type="button" class="mjgr-eye" data-mjgr-eye="mjgr-skey" aria-controls="mjgr-skey" aria-pressed="false" aria-label="Show key"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button></span>
                                <p class="mjgr-help">Sign up at serpapi.com (a free plan is available), then copy the key from your SerpApi dashboard. The first fetch loads your full review history in a few searches; after that it's usually one search per update. For security, a saved key is never shown again; the eye only reveals what you type.</p>
                            </div>
                            <div class="mjgr-field" data-mjgr-source="places" <?php echo $s['provider'] === 'places' ? '' : 'hidden'; ?>>
                                <label for="mjgr-key">Google Places API key</label>
                                <span class="mjgr-secret"><input type="password" id="mjgr-key" name="api_key" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr($key ? 'Saved, ending ' . substr($key, -4) . '. Leave blank to keep it.' : 'Paste your API key'); ?>"><button type="button" class="mjgr-eye" data-mjgr-eye="mjgr-key" aria-controls="mjgr-key" aria-pressed="false" aria-label="Show key"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button></span>
                                <p class="mjgr-help">Google Cloud Console: enable <strong>Places API (New)</strong> with billing on, create an API key under Credentials, restrict it to Places API (New).</p>
                            </div>
                        </div>

                        <div class="mjgr-card">
                            <h2>Display</h2>
                            <p class="desc">Applies everywhere the reviews appear. Fonts always follow your website automatically. Leave the accent colour blank to use your site's main colour.</p>
                            <div class="mjgr-field">
                                <label for="mjgr-min">Which reviews to show</label>
                                <select id="mjgr-min" name="min_rating">
                                    <?php foreach ($filters as $v => $label) : ?>
                                        <option value="<?php echo (int) $v; ?>" <?php selected((int) $s['min_rating'], $v); ?>><?php echo esc_html($label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mjgr-field">
                                <label class="mjgr-check"><input type="checkbox" name="require_text" value="1" <?php checked((int) $s['require_text'], 1); ?>> Hide star-only reviews that have no written text</label>
                            </div>
                            <div class="mjgr-field mjgr-row">
                                <div><label for="mjgr-layout">Layout</label>
                                    <select id="mjgr-layout" name="layout">
                                        <?php foreach (['carousel' => 'Carousel', 'grid' => 'Grid', 'list' => 'List'] as $v => $label) : ?>
                                            <option value="<?php echo esc_attr($v); ?>" <?php selected($s['layout'], $v); ?>><?php echo esc_html($label); ?></option>
                                        <?php endforeach; ?>
                                    </select></div>
                                <div><label for="mjgr-limit">Maximum reviews</label><input type="number" id="mjgr-limit" name="limit" min="1" max="50" value="<?php echo (int) $s['limit']; ?>" style="width:90px"></div>
                                <div><label for="mjgr-accent">Accent colour</label><input type="text" id="mjgr-accent" name="accent" value="<?php echo esc_attr($s['accent']); ?>" pattern="(#[0-9A-Fa-f]{6})?" placeholder="Automatic" style="width:120px"></div>
                            </div>
                            <div class="mjgr-field">
                                <label for="mjgr-readmore">When a visitor clicks "Read more"</label>
                                <select id="mjgr-readmore" name="read_more">
                                    <option value="expand" <?php selected($s['read_more'], 'expand'); ?>>Expand the review inside its card</option>
                                    <option value="modal" <?php selected($s['read_more'], 'modal'); ?>>Open the full review in a popup</option>
                                </select>
                                <p class="mjgr-help">The popup keeps every card the same height, so the carousel never stretches.</p>
                            </div>
                            <div class="mjgr-field">
                                <label class="mjgr-check"><input type="checkbox" name="show_summary" value="1" <?php checked((int) $s['show_summary'], 1); ?>> Show the rating summary (score and review count)</label>
                                <label class="mjgr-check"><input type="checkbox" name="show_button" value="1" <?php checked((int) $s['show_button'], 1); ?>> Show the "Write a review" button</label>
                            </div>
                        </div>

                        <div class="mjgr-card">
                            <h2>Automatic updates</h2>
                            <p class="desc">How often new reviews are fetched from Google, and at what time (site time zone: <?php echo esc_html(wp_timezone_string()); ?>).</p>
                            <div class="mjgr-field mjgr-row">
                                <div><label for="mjgr-freq">Fetch frequency</label>
                                    <select id="mjgr-freq" name="fetch_frequency">
                                        <?php foreach (self::frequencies() as $v => $f) : ?>
                                            <option value="<?php echo esc_attr($v); ?>" <?php selected($s['fetch_frequency'], $v); ?>><?php echo esc_html($f['label']); ?></option>
                                        <?php endforeach; ?>
                                    </select></div>
                                <div><label for="mjgr-time">Fetch time</label>
                                    <input type="time" id="mjgr-time" name="fetch_time" value="<?php echo esc_attr($s['fetch_time']); ?>"></div>
                            </div>
                            <p class="mjgr-help">Weekly and monthly updates use fewer API searches; new reviews then take up to a week or a month to appear. The first update runs at the next fetch time and repeats from there. WordPress runs scheduled tasks when the site gets a visit, so each fetch happens at the first visit after the scheduled time.</p>
                        </div>

                        <p><button class="button button-primary button-large">Save settings</button></p>
                    </form>
                </div>

                <div>
                    <div class="mjgr-card">
                        <h2>Add reviews to a page</h2>
                        <p class="desc">In Elementor, search the widget panel for <strong>Google Reviews</strong>. Anywhere else, use a shortcode:</p>
                        <code class="mjgr-code">[mj_google_reviews]</code>
                        <code class="mjgr-code">[mj_google_reviews layout="grid" min_rating="4" limit="6"]</code>
                        <p class="mjgr-help">layout: carousel, grid or list. min_rating: 5, 4, 3, 2, 1, or 0 for all. summary="no" hides the rating block.</p>
                    </div>
                    <div class="mjgr-card">
                        <h2>Recent activity</h2>
                        <?php if (!$log) : ?>
                            <p class="desc">Nothing fetched yet.</p>
                        <?php else : ?>
                            <table class="mjgr-table"><tbody>
                            <?php foreach (array_slice($log, 0, 6) as $l) : ?>
                                <tr><td style="white-space:nowrap"><?php echo esc_html(wp_date('M j, g:i a', (int) $l['time'])); ?></td>
                                    <td><span class="mjgr-pill <?php echo !empty($l['ok']) ? 'ok' : 'bad'; ?>"><?php echo !empty($l['ok']) ? 'OK' : 'Error'; ?></span></td>
                                    <td><?php echo esc_html($l['msg']); ?></td></tr>
                            <?php endforeach; ?>
                            </tbody></table>
                        <?php endif; ?>
                    </div>
                    <div class="mjgr-card">
                        <h2>Tools</h2>
                        <?php if ($has_ti && $s['provider'] === 'places') : ?>
                        <form method="post" action="<?php echo esc_url($post); ?>" class="mjgr-field">
                            <input type="hidden" name="action" value="mjgr_import"><?php wp_nonce_field('mjgr_import'); ?>
                            <button class="button">Import reviews from Trustindex</button>
                            <p class="mjgr-help">Copies the reviews the old Trustindex plugin downloaded, so they're kept after it's removed. Only useful with the Places API source, which is limited to 5 reviews; SerpApi already loads your full history.</p>
                        </form>
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url($post); ?>" data-mjgr-confirm="clear">
                            <input type="hidden" name="action" value="mjgr_clear"><?php wp_nonce_field('mjgr_clear'); ?>
                            <button class="button button-link-delete">Remove all stored reviews</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="mjgr-card">
                <h2>Preview</h2>
                <p class="desc">This is the real front end, loaded with your theme's fonts and styles, so it matches what visitors see. Save settings to refresh it.</p>
                <iframe class="mjgr-preview-frame" title="Front-end preview of the reviews widget" loading="lazy" src="<?php echo esc_url(add_query_arg(['mjgr_preview' => 1, '_mjgr' => wp_create_nonce('mjgr_preview')], home_url('/'))); ?>"></iframe>
            </div>

            <div class="mjgr-card">
                <h2>All stored reviews (<?php echo (int) count($all); ?>)</h2>
                <p class="desc">Hidden reviews never appear on the site, whatever the star filter. Reviews from the Places API source are removed 30 days after Google stops returning them, as Google's terms require.</p>
                <?php if (!$all) : ?>
                    <p>No reviews stored yet. Connect your business and click "Fetch reviews now".</p>
                <?php else : ?>
                <table class="mjgr-table">
                    <thead><tr><th>Rating</th><th>Reviewer</th><th>Date</th><th>Review</th><th>Source</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($all as $rv) : $r = max(0, min(5, (int) $rv['rating'])); ?>
                        <tr class="<?php echo !empty($rv['hidden']) ? 'is-hidden' : ''; ?>">
                            <td class="mjgr-stars-cell" aria-label="<?php echo esc_attr($r . ' / 5'); ?>"><?php echo esc_html(str_repeat("\u{2605}", $r) . str_repeat("\u{2606}", 5 - $r)); ?></td>
                            <td><?php echo esc_html($rv['author']); ?></td>
                            <td style="white-space:nowrap"><?php echo esc_html(wp_date('M j, Y', (int) $rv['time'])); ?></td>
                            <td class="mjgr-snip"><?php echo trim((string) $rv['text']) !== '' ? esc_html(wp_trim_words($rv['text'], 28)) : '<em>Rating only</em>'; ?></td>
                            <td><span class="mjgr-pill muted"><?php echo esc_html(($rv['source'] ?? '') === 'imported' ? 'Imported' : (($rv['source'] ?? '') === 'serpapi' ? 'Google (SerpApi)' : 'Google (Places API)')); ?></span></td>
                            <td><form method="post" action="<?php echo esc_url($post); ?>">
                                <input type="hidden" name="action" value="mjgr_toggle"><input type="hidden" name="review_id" value="<?php echo esc_attr($rv['id']); ?>"><?php wp_nonce_field('mjgr_toggle'); ?>
                                <button class="button button-small"><?php echo !empty($rv['hidden']) ? 'Show' : 'Hide'; ?></button>
                            </form></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}


MJGR_Google_Reviews::boot();
}
