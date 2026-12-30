<?php
/**
 * Elementor widget "Google Reviews". Loaded only when Elementor registers its widgets.
 *
 * @package MJS_Reviews_Feed
 */

if (!defined('ABSPATH')) {
    exit;
}

// Elementor widget "Google Reviews". Declared inside this hook so it only
// exists once Elementor itself has loaded.
function mjgr_register_elementor_widget($widgets_manager) {
    if (!class_exists('\\Elementor\\Widget_Base')) {
        return;
    }
    if (!class_exists('MJGR_Elementor_Widget')) {
        class MJGR_Elementor_Widget extends \Elementor\Widget_Base {
            public function get_name() { return 'mjgr_google_reviews'; }
            public function get_title() { return __('Google Reviews', 'mjs-reviews-feed-for-google'); }
            public function get_style_depends() { return ['mjgr-front']; }
            public function get_script_depends() { return ['mjgr-front']; }
            public function get_icon() { return 'eicon-rating'; }
            public function get_categories() { return ['general']; }
            public function get_keywords() { return ['google', 'reviews', 'testimonials', 'rating']; }
            protected function register_controls() {
                $this->start_controls_section('content', ['label' => 'Google Reviews']);
                $this->add_control('layout', ['label' => 'Layout', 'type' => \Elementor\Controls_Manager::SELECT, 'default' => '',
                    'options' => ['' => 'Use plugin setting', 'carousel' => 'Carousel', 'grid' => 'Grid', 'list' => 'List']]);
                $this->add_control('min_rating', ['label' => 'Show reviews', 'type' => \Elementor\Controls_Manager::SELECT, 'default' => '',
                    'options' => ['' => 'Use plugin setting', '5' => 'Only 5 stars', '4' => '4 stars and up', '3' => '3 stars and up', '2' => '2 stars and up', '1' => '1 star and up', '0' => 'All reviews']]);
                $this->add_control('limit', ['label' => 'Maximum reviews', 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 1, 'max' => 50, 'default' => '']);
                $this->add_control('summary_mode', ['label' => 'Rating summary', 'type' => \Elementor\Controls_Manager::SELECT, 'default' => '',
                    'options' => ['' => 'Use plugin setting', 'yes' => 'Show', 'no' => 'Hide']]);
                // The key is mjs_pick because sites set it with a code snippet before 1.3.0.
                $this->add_control('mjs_pick', ['label' => 'Show only these reviews', 'type' => \Elementor\Controls_Manager::SELECT2, 'multiple' => true, 'label_block' => true,
                    'options' => MJGR_Google_Reviews::choices(), 'default' => [], 'description' => 'Leave empty to show all reviews.']);
                $this->add_control('first', ['label' => 'Show this review first', 'type' => \Elementor\Controls_Manager::SELECT, 'label_block' => true, 'default' => '',
                    'options' => ['' => 'Newest review'] + MJGR_Google_Reviews::choices()]);
                $this->add_control('note', ['type' => \Elementor\Controls_Manager::RAW_HTML, 'raw' => 'Business, star filter and colours are managed in WP Admin &gt; Google Reviews.', 'content_classes' => 'elementor-descriptor']);
                $this->end_controls_section();
            }
            protected function render() {
                $s = $this->get_settings_for_display();
                $layout = in_array($s['layout'] ?? '', ['carousel', 'grid', 'list'], true) ? $s['layout'] : MJGR_Google_Reviews::settings()['layout'];
                $min = ($s['min_rating'] ?? '') === '' ? null : (int) $s['min_rating'];
                $limit = empty($s['limit']) ? null : max(1, min(50, (int) $s['limit']));
                $mode = (string) ($s['summary_mode'] ?? '');
                if ($mode === '') {
                    // Widgets saved before 1.2.1 used an on/off switch called "summary": keep what they chose.
                    $raw = $this->get_data('settings');
                    if (is_array($raw) && array_key_exists('summary', $raw)) {
                        $mode = $raw['summary'] === 'yes' ? 'yes' : 'no';
                    }
                }
                $summary = $mode === '' ? (bool) MJGR_Google_Reviews::settings()['show_summary'] : $mode === 'yes';
                echo wp_kses(MJGR_Google_Reviews::render($layout, $min, $limit, $summary, array_filter((array) ($s['mjs_pick'] ?? []), 'is_string'), (string) ($s['first'] ?? '')), MJGR_Google_Reviews::allowed_html());
            }
        }
    }
    $widgets_manager->register(new MJGR_Elementor_Widget());
}
